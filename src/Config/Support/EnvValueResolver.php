<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Config\Support;

use Stringable;
use UnexpectedValueException;

/**
 * @internal
 */
final class EnvValueResolver
{
    public const string LITERAL_DOLLAR = "\0";

    private const int MAX_DEPTH = 64;

    private const int MAX_EXPANDED_BYTES = 8 * 1024 * 1024;

    private const int MAX_VALUE_BYTES = 1024 * 1024;

    private const string REFERENCE = '/(?<!\\\\)(?P<slashes>\\\\*)\$(?:\{(?P<brace>[A-Za-z_][A-Za-z0-9_]*)(?:(?P<operator>:-|:=)(?P<default>[^}]*))?\}|(?P<plain>[A-Za-z_][A-Za-z0-9_]*))/';

    private int $remainingBytes = self::MAX_EXPANDED_BYTES;

    /** @var array<string, string|null> */
    private array $resolved = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /** @param array<string, string|null> $items */
    private function __construct(private readonly array $items) {}

    public static function protectEscapedDollars(string $value): string
    {
        return preg_replace_callback('/\\\\+\$/', static function (array $matches): string {
            $backslashes = substr($matches[0], 0, -1);
            if (strlen($backslashes) % 2 === 1) {
                return substr($backslashes, 0, -1) . self::LITERAL_DOLLAR;
            }

            return $matches[0];
        }, $value) ?? $value;
    }

    /**
     * @param array<string, string|null> $items
     * @return array<string, string|null>
     * @throws \UnexpectedValueException
     */
    public static function resolve(array $items): array
    {
        $resolver = new self($items);
        foreach ($items as $name => $_) {
            $resolver->resolveName($name, 1);
        }

        return array_intersect_key($resolver->resolved, $items);
    }

    /**
     * @param array<string, string|null> $items
     * @return array<string, string|null>
     */
    public static function restoreLiteralDollars(array $items): array
    {
        foreach ($items as $name => $value) {
            if ($value !== null) {
                $items[$name] = str_replace(self::LITERAL_DOLLAR, '$', $value);
            }
        }

        return $items;
    }

    /**
     * @throws \UnexpectedValueException
     */
    private static function assertClosedVariableExpansions(string $value): void
    {
        $lastBrace = strrpos($value, '}');
        $offset = $lastBrace === false ? 0 : $lastBrace + 1;
        while (($index = strpos($value, '${', $offset)) !== false) {
            if (!self::isEscapedAt($value, $index)) {
                throw new UnexpectedValueException('Unclosed braces on environment variable expansion.');
            }

            $offset = $index + 2;
        }
    }

    private static function externalValueToString(mixed $value): ?string
    {
        if (is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return null;
    }

    private static function isEscapedAt(string $value, int $index): bool
    {
        $backslashes = 0;
        for ($cursor = $index - 1; $cursor >= 0 && $value[$cursor] === '\\'; $cursor--) {
            $backslashes++;
        }

        return $backslashes % 2 === 1;
    }

    private static function lookupExternalVariable(string $name): ?string
    {
        if (array_key_exists($name, $_ENV)) {
            return self::externalValueToString($_ENV[$name]);
        }

        if (array_key_exists($name, $_SERVER) && !str_starts_with($name, 'HTTP_')) {
            return self::externalValueToString($_SERVER[$name]);
        }

        $value = getenv($name);

        return $value === false ? null : $value;
    }

    /** @throws \UnexpectedValueException */
    private function append(string &$result, string $part): void
    {
        $this->consumeBytes(strlen($result), strlen($part));
        $result .= $part;
    }

    /**
     * @param array<array-key, array{string, int}> $matches
     * @throws \UnexpectedValueException
     */
    private function appendMatch(string &$result, array $matches, int $depth): void
    {
        $slashes = $matches['slashes'][0] ?? '';
        if (strlen($slashes) % 2 === 1) {
            $this->append($result, substr($matches[0][0] ?? '', 1));

            return;
        }

        $name = ($matches['brace'][0] ?? '') ?: ($matches['plain'][0] ?? '');
        $defaultOperator = $matches['operator'][0] ?? '';
        $value = $this->lookupVariable($name, $depth + 1);

        if (($value === null || $value === '') && $defaultOperator !== '') {
            $value = $this->resolveVariables($matches['default'][0] ?? '', $depth + 1);
            if ($defaultOperator === ':=') {
                $this->resolved[$name] = $value;
            }
        }

        $this->append($result, $slashes);
        $this->append($result, $value ?? '');
    }

    /** @throws \UnexpectedValueException */
    private function consumeBytes(int $currentBytes, int $additionalBytes): void
    {
        if ($additionalBytes > self::MAX_VALUE_BYTES - $currentBytes) {
            throw new UnexpectedValueException('Environment expansion exceeds 1 MiB for a single value.');
        }

        if ($additionalBytes > $this->remainingBytes) {
            throw new UnexpectedValueException('Environment expansion exceeds 8 MiB of aggregate output.');
        }

        $this->remainingBytes -= $additionalBytes;
    }

    /** @throws \UnexpectedValueException */
    private function lookupVariable(string $name, int $depth): ?string
    {
        if (array_key_exists($name, $this->items)) {
            return $this->resolveName($name, $depth);
        }

        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }

        return self::lookupExternalVariable($name);
    }

    /** @throws \UnexpectedValueException */
    private function resolveName(string $name, int $depth): ?string
    {
        if (isset($this->resolving[$name])) {
            throw new UnexpectedValueException("Circular environment variable reference detected for [{$name}].");
        }

        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }

        $value = $this->items[$name];
        if ($value === null) {
            return $this->resolved[$name] = null;
        }

        $this->resolving[$name] = true;
        $resolved = $this->resolveVariables($value, $depth);
        unset($this->resolving[$name]);

        return $this->resolved[$name] = $resolved;
    }

    /** @throws \UnexpectedValueException */
    private function resolveVariables(string $value, int $depth): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new UnexpectedValueException('Environment expansion exceeds 64 nested values.');
        }

        if (!str_contains($value, '$')) {
            $this->consumeBytes(0, strlen($value));

            return str_replace(self::LITERAL_DOLLAR, '$', $value);
        }

        self::assertClosedVariableExpansions($value);
        $result = '';
        $offset = 0;
        while (($matched = preg_match(self::REFERENCE, $value, $matches, PREG_OFFSET_CAPTURE, $offset)) === 1) {
            [$reference, $start] = $matches[0];
            $this->append($result, substr($value, $offset, $start - $offset));
            $this->appendMatch($result, $matches, $depth);
            $offset = $start + strlen($reference);
        }

        if ($matched === false) {
            throw new UnexpectedValueException('Environment variable expansion failed.');
        }

        $this->append($result, substr($value, $offset));

        return str_replace(self::LITERAL_DOLLAR, '$', $result);
    }
}
