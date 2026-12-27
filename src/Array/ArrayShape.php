<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Array;

use Closure;
use InvalidArgumentException;

final class ArrayShape
{
    private const int MAX_NODES = 100000;

    private int $remainingNodes = self::MAX_NODES;

    /**
     * Compile application-owned field rules once for repeated validation.
     *
     * @param array<array-key, string|array<array-key, mixed>> $shape
     * @param array<array-key, mixed> $defaults
     * @return Closure(array<array-key, mixed>): array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function compile(array $shape, array $defaults = [], bool $allowUnknown = true): Closure
    {
        $remainingFields = 4096;
        $fields = self::compileFields($shape, $allowUnknown, 32, $remainingFields);
        $budget = new self();
        foreach ($defaults as $key => $_) {
            if (!isset($fields[$key])) {
                throw new InvalidArgumentException('Shape defaults must refer to declared fields.');
            }

            self::checkField($key, $defaults[$key], $fields[$key][1], $budget);
        }

        /** @param array<array-key, mixed> $row */
        return static function (array $row) use ($fields, $defaults, $allowUnknown): array {
            if (count($row) > self::MAX_NODES) {
                throw new InvalidArgumentException('Input exceeds the shape validation node budget.');
            }

            $row += $defaults;
            $budget = new self();
            self::checkFields($row, $fields, $allowUnknown, $budget);

            return $row;
        };
    }

    /**
     * Validate a row against a simple shape definition.
     *
     * @param array<array-key, mixed> $row
     * @param array<string, string> $shape
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function require(array $row, array $shape): array
    {
        foreach ($shape as $key => $type) {
            $optional = str_ends_with($key, '?');
            $resolvedKey = $optional ? substr($key, 0, -1) : $key;
            if ($resolvedKey === '') {
                throw new InvalidArgumentException('Shape keys must not be empty.');
            }

            if (!array_key_exists($resolvedKey, $row)) {
                if ($optional) {
                    continue;
                }

                throw new InvalidArgumentException("Missing required key [{$resolvedKey}].");
            }

            $value = $row[$resolvedKey];
            if (!self::matchesType($value, $type)) {
                $actual = get_debug_type($value);

                throw new InvalidArgumentException("Key [{$resolvedKey}] expected type [{$type}], got [{$actual}].");
            }
        }

        return $row;
    }

    /**
     * @param Closure(mixed, self $budget): bool $check
     * @throws \InvalidArgumentException
     */
    private static function checkField(int|string $key, mixed $value, Closure $check, self $budget): void
    {
        $budget->visit();
        if (!$check($value, $budget)) {
            throw new InvalidArgumentException("Key [{$key}] does not match its shape type.");
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<array-key, array{bool, Closure(mixed, self $budget): bool}> $fields
     * @throws \InvalidArgumentException
     */
    private static function checkFields(array $row, array $fields, bool $allowUnknown, self $budget): void
    {
        if (!$allowUnknown) {
            foreach ($row as $key => $_) {
                if (!isset($fields[$key])) {
                    throw new InvalidArgumentException('Input contains an undeclared shape field.');
                }
            }
        }

        foreach ($fields as $key => [$optional, $check]) {
            if (array_key_exists($key, $row)) {
                self::checkField($key, $row[$key], $check, $budget);
            } elseif (!$optional) {
                throw new InvalidArgumentException("Missing required key [{$key}].");
            }
        }
    }

    /**
     * @param array<array-key, mixed> $shape
     * @return array<array-key, array{bool, Closure(mixed, self $budget): bool}>
     * @throws \InvalidArgumentException
     */
    private static function compileFields(array $shape, bool $allowUnknown, int $depth, int &$remaining): array
    {
        if ($depth < 1 || count($shape) > $remaining) {
            throw new InvalidArgumentException('Shape definition exceeds its depth or field budget.');
        }

        $remaining -= count($shape);
        $fields = [];
        foreach ($shape as $key => $_) {
            $optional = is_string($key) && str_ends_with($key, '?');
            $name = $optional ? substr($key, 0, -1) : $key;
            if ($name === '' || isset($fields[$name])) {
                throw new InvalidArgumentException('Shape field names must be nonempty and unique.');
            }

            $fields[$name] = [$optional, self::compileRule($shape[$key], $allowUnknown, $depth, $remaining)];
        }

        return $fields;
    }

    /**
     * @param Closure(mixed, self $budget): bool $check
     * @return Closure(mixed, self $budget): bool
     */
    private static function compileList(Closure $check): Closure
    {
        return static function (mixed $value, self $budget) use ($check): bool {
            if (!is_array($value) || !array_is_list($value)) {
                return false;
            }

            foreach ($value as $index => $_) {
                $budget->visit();
                if (!$check($value[$index], $budget)) {
                    return false;
                }
            }

            return true;
        };
    }

    /**
     * @return Closure(mixed, self $budget): bool
     * @throws \InvalidArgumentException
     */
    private static function compileRule(mixed $rule, bool $allowUnknown, int $depth, int &$remaining): Closure
    {
        if (is_string($rule)) {
            return self::compileType($rule, 32);
        }

        if (!is_array($rule)) {
            throw new InvalidArgumentException('Expected a type or nested shape definition.');
        }

        $fields = self::compileFields($rule, $allowUnknown, $depth - 1, $remaining);

        return static function (mixed $value, self $budget) use ($fields, $allowUnknown): bool {
            if (!is_array($value)) {
                return false;
            }

            self::checkFields($value, $fields, $allowUnknown, $budget);

            return true;
        };
    }

    /**
     * @return Closure(mixed, self $budget): bool
     * @throws \InvalidArgumentException
     */
    private static function compileSingleType(string $type, int $depth): Closure
    {
        if (str_starts_with($type, '?')) {
            $check = self::compileType(substr($type, 1), $depth - 1);

            return static fn(mixed $value, self $budget): bool => $value === null || $check($value, $budget);
        }

        $normalized = strtolower($type);
        if (str_starts_with($normalized, 'list<') && str_ends_with($type, '>')) {
            return self::compileList(self::compileType(substr($type, 5, -1), $depth - 1));
        }

        if (in_array($normalized, ['mixed', 'int', 'integer', 'string', 'float', 'double', 'bool', 'boolean', 'array', 'list', 'numeric', 'scalar', 'null'], true)) {
            return static fn(mixed $value): bool => self::matchesAtomic($value, $normalized);
        }

        if (class_exists($type) || interface_exists($type)) {
            return static fn(mixed $value): bool => $value instanceof $type;
        }

        throw new InvalidArgumentException('Unknown shape type.');
    }

    /**
     * @return Closure(mixed, self $budget): bool
     * @throws \InvalidArgumentException
     */
    private static function compileType(string $type, int $depth): Closure
    {
        $type = trim($type);
        if ($depth < 1 || $type === '' || strlen($type) > 512) {
            throw new InvalidArgumentException('Shape type exceeds its depth or length budget, or is empty.');
        }

        $members = self::splitUnion($type);
        if (count($members) > 1) {
            $checks = array_map(static fn(string $member): Closure => self::compileType($member, $depth - 1), $members);

            return static fn(mixed $value, self $budget): bool => array_any(
                $checks,
                static fn(Closure $check): bool => $check($value, $budget),
            );
        }

        return self::compileSingleType($type, $depth);
    }

    private static function matchesAtomic(mixed $value, string $type): bool
    {
        return match ($type) {
            'mixed' => true,
            'int', 'integer' => is_int($value),
            'string' => is_string($value),
            'float', 'double' => is_float($value),
            'bool', 'boolean' => is_bool($value),
            'array' => is_array($value),
            'list' => is_array($value) && array_is_list($value),
            'numeric' => is_numeric($value),
            'scalar' => is_scalar($value),
            'null' => $value === null,
            default => false,
        };
    }

    private static function matchesType(mixed $value, string $type): bool
    {
        $normalized = strtolower(trim($type));
        if (str_starts_with($normalized, 'list<') && str_ends_with($normalized, '>')) {
            if (!is_array($value) || !array_is_list($value)) {
                return false;
            }

            $inner = substr($normalized, 5, -1);

            return array_all($value, fn($item) => self::matchesType($item, $inner));
        }

        return self::matchesAtomic($value, $normalized);
    }

    /**
     * @return list<string>
     * @throws \InvalidArgumentException
     */
    private static function splitUnion(string $type): array
    {
        $depth = $start = 0;
        $members = [];
        $length = strlen($type);
        for ($index = 0; $index < $length; $index++) {
            $depth += match ($type[$index]) {
                '<' => 1,
                '>' => -1,
                default => 0,
            };
            if ($depth < 0) {
                throw new InvalidArgumentException('Unbalanced list brackets in shape type.');
            }

            if ($depth === 0 && $type[$index] === '|') {
                $members[] = substr($type, $start, $index - $start);
                $start = $index + 1;
            }
        }

        if ($depth !== 0) {
            throw new InvalidArgumentException('Unbalanced list brackets in shape type.');
        }

        $members[] = substr($type, $start);

        return $members;
    }

    /** @throws \InvalidArgumentException */
    private function visit(): void
    {
        if (--$this->remainingNodes < 0) {
            throw new InvalidArgumentException('Input exceeds the shape validation node budget.');
        }
    }
}
