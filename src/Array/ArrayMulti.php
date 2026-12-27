<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Array;

use Infocyph\ArrayKit\Array\Concerns\ArrayMultiQuerySortTrait;
use InvalidArgumentException;

/** @api */
class ArrayMulti
{
    use ArrayMultiQuerySortTrait;

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function chunk(array $array, int $size, bool $preserveKeys = false): array
    {
        if ($size <= 0) {
            throw new InvalidArgumentException('Chunk size must be greater than 0.');
        }

        return array_chunk($array, $size, $preserveKeys);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function collapse(array $array): array
    {
        $results = [];
        foreach ($array as $values) {
            if (is_array($values)) {
                array_push($results, ...$values);
            }
        }

        return $results;
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function contains(array $array, mixed $valueOrCallback, bool $strict = false): bool
    {
        if (!is_string($valueOrCallback) && is_callable($valueOrCallback)) {
            return static::some($array, $valueOrCallback);
        }

        return in_array($valueOrCallback, $array, $strict);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function depth(array $array): int
    {
        if (empty($array)) {
            return 0;
        }

        return self::measureDepth($array);
    }

    /**
     * Safe depth calculation with recursion/node guards.
     *
     * @param array<array-key, mixed> $array
     * @throws \RuntimeException
     */
    public static function depthGuarded(
        array $array,
        int $maxDepth = 256,
        int $maxNodes = 100000,
        bool $throwOnTooDeep = false,
    ): int {
        if (empty($array)) {
            return 0;
        }

        $visitedNodes = 0;

        return self::measureDepthGuarded($array, 1, $visitedNodes, $maxDepth, $maxNodes, $throwOnTooDeep);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function each(array $array, callable $callback): array
    {
        return ArraySharedOps::each($array, $callback);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function every(array $array, callable $callback): bool
    {
        return ArraySharedOps::every($array, $callback);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function first(array $array, ?callable $callback = null, mixed $default = null): mixed
    {
        if ($array === []) {
            return $default;
        }

        if ($callback === null) {
            return reset($array);
        }

        foreach ($array as $key => $value) {
            if ($callback($value, $key)) {
                return $value;
            }
        }

        return $default;
    }

    /**
     * @param array<array-key, mixed> $array
     *                                       Depth semantics: 0 = unchanged top-level values, 1 = flatten one level, INF = fully flatten.
     * @return array<array-key, mixed>
     */
    public static function flatten(array $array, float|int $depth = \INF): array
    {
        if ($depth <= 0) {
            return array_values($array);
        }

        $result = [];
        foreach ($array as $item) {
            if (!is_array($item)) {
                $result[] = $item;

                continue;
            }

            foreach (self::flattenValues($item, $depth) as $value) {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function flattenByKey(array $array): array
    {
        $results = [];
        self::flattenByKeyInto($array, $results);

        return $results;
    }

    /**
     * Safe flatten with recursion/node guards.
     *
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     * @throws \RuntimeException
     */
    public static function flattenGuarded(
        array $array,
        float|int $depth = \INF,
        int $maxDepth = 256,
        int $maxNodes = 100000,
        bool $throwOnTooDeep = false,
    ): array {
        if ($depth <= 0) {
            return array_values($array);
        }

        $visitedNodes = 0;

        return self::flattenIntoGuarded($array, $depth, 1, $visitedNodes, $maxDepth, $maxNodes, $throwOnTooDeep);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function map(array $array, callable $callback): array
    {
        $results = [];
        foreach ($array as $key => $row) {
            $results[$key] = $callback($row, $key);
        }

        return $results;
    }

    /**
     * Recursively merge arrays without converting scalar collisions into arrays.
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $overrides
     * @return array<array-key, mixed>
     */
    public static function mergeRecursiveDistinct(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (
                array_key_exists($key, $base)
                && is_array($base[$key])
                && is_array($value)
            ) {
                $base[$key] = self::mergeRecursiveDistinct($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|string $keys
     * @return array<array-key, mixed>
     */
    public static function only(array $array, array|string $keys): array
    {
        $result = [];
        $pickKeys = (array) $keys;
        $pick = array_flip($pickKeys);

        foreach ($array as $item) {
            if (is_array($item)) {
                $result[] = array_intersect_key($item, $pick);
            }
        }

        return $result;
    }

    /**
     * Overlay one array on top of another (distinct recursive merge).
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $overlay
     * @return array<array-key, mixed>
     */
    public static function overlay(array $base, array $overlay): array
    {
        return self::mergeRecursiveDistinct($base, $overlay);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array{array<array-key, mixed>, array<array-key, mixed>}
     */
    public static function partition(array $array, callable $callback): array
    {
        return ArraySharedOps::partition($array, $callback);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function reduce(array $array, callable $callback, mixed $initial = null): mixed
    {
        $accumulator = $initial;
        foreach ($array as $key => $row) {
            $accumulator = $callback($accumulator, $row, $key);
        }

        return $accumulator;
    }

    /**
     * Rename top-level keys using a map or callback.
     *
     * @param array<array-key, mixed> $array
     * @param array<int|string, int|string>|callable $mapper
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function rekey(array $array, array|callable $mapper): array
    {
        return ArraySingle::rekey($array, $mapper);
    }

    /**
     * Recursively replace values (wrapper for array_replace_recursive).
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $replacements
     * @return array<array-key, mixed>
     */
    public static function replaceRecursive(array $base, array $replacements): array
    {
        return array_replace_recursive($base, $replacements);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function skip(array $array, int $count): array
    {
        return ArraySharedOps::skip($array, $count);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function skipUntil(array $array, callable $callback): array
    {
        return ArraySharedOps::skipUntil($array, $callback);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function skipWhile(array $array, callable $callback): array
    {
        return ArraySharedOps::skipWhile($array, $callback);
    }

    /**
     * @param array<array-key, mixed> $matrix
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function transpose(array $matrix): array
    {
        if (empty($matrix)) {
            return [];
        }
        $firstRow = current($matrix);
        if (!is_array($firstRow)) {
            throw new InvalidArgumentException('Matrix rows must be arrays for transpose.');
        }

        $keys = array_keys($firstRow);
        $results = array_fill_keys($keys, []);

        foreach ($matrix as $row) {
            $row = self::validatedMatrixRow($row, $keys);

            foreach ($row as $col => $value) {
                $results[$col][] = $value;
            }
        }

        return $results;
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function unique(array $array, bool $strict = false): array
    {
        return ArrayValueSetOps::unique($array, $strict);
    }

    /**
     * Reindex the top-level array numerically from zero.
     *
     * @param array<array-key, mixed> $array
     * @return array<int, mixed>
     */
    public static function values(array $array): array
    {
        return array_values($array);
    }

    /**
     * @phpstan-impure
     * @throws \RuntimeException
     */
    private static function consumeTraversalNode(
        int &$visitedNodes,
        int $maxNodes,
        bool $throwOnTooDeep,
    ): bool {
        $visitedNodes++;
        if ($maxNodes <= 0 || $visitedNodes <= $maxNodes) {
            return true;
        }

        self::handleTraversalLimit($throwOnTooDeep, 'Array traversal exceeded max node count.');

        return false;
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, mixed> $results
     */
    private static function flattenByKeyInto(array $array, array &$results): void
    {
        foreach ($array as $value) {
            if (is_array($value)) {
                self::flattenByKeyInto($value, $results);

                continue;
            }

            $results[] = $value;
        }
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     * @throws \RuntimeException
     */
    private static function flattenIntoGuarded(
        array $array,
        float|int $depth,
        int $currentDepth,
        int &$visitedNodes,
        int $maxDepth,
        int $maxNodes,
        bool $throwOnTooDeep,
    ): array {
        if (!self::traversalDepthAllowed($currentDepth, $maxDepth, $throwOnTooDeep)) {
            return [];
        }

        $result = [];
        foreach ($array as $item) {
            if (!self::consumeTraversalNode($visitedNodes, $maxNodes, $throwOnTooDeep)) {
                break;
            }

            if (is_array($item)) {
                self::flattenNestedGuarded(
                    $item,
                    $depth,
                    $currentDepth,
                    $visitedNodes,
                    $maxDepth,
                    $maxNodes,
                    $throwOnTooDeep,
                    $result,
                );
            } else {
                $result[] = $item;
            }

            if (!$throwOnTooDeep && self::traversalBudgetExhausted($visitedNodes, $maxNodes)) {
                break;
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $item
     * @param array<int, mixed> $result
     * @throws \RuntimeException
     */
    private static function flattenNestedGuarded(
        array $item,
        float|int $depth,
        int $currentDepth,
        int &$visitedNodes,
        int $maxDepth,
        int $maxNodes,
        bool $throwOnTooDeep,
        array &$result,
    ): void {
        if ($depth === 1) {
            self::flattenOneLevelGuarded(
                $item,
                $currentDepth + 1,
                $visitedNodes,
                $maxDepth,
                $maxNodes,
                $throwOnTooDeep,
                $result,
            );

            return;
        }

        foreach (self::flattenIntoGuarded(
            $item,
            ArraySharedOps::decrementDepth($depth),
            $currentDepth + 1,
            $visitedNodes,
            $maxDepth,
            $maxNodes,
            $throwOnTooDeep,
        ) as $value) {
            $result[] = $value;
        }
    }

    /**
     * @param array<array-key, mixed> $item
     * @param array<int, mixed> $result
     * @throws \RuntimeException
     */
    private static function flattenOneLevelGuarded(
        array $item,
        int $currentDepth,
        int &$visitedNodes,
        int $maxDepth,
        int $maxNodes,
        bool $throwOnTooDeep,
        array &$result,
    ): void {
        if (!self::traversalDepthAllowed($currentDepth, $maxDepth, $throwOnTooDeep)) {
            return;
        }

        foreach ($item as $value) {
            if (!self::consumeTraversalNode($visitedNodes, $maxNodes, $throwOnTooDeep)) {
                return;
            }

            $result[] = $value;

            if (!$throwOnTooDeep && self::traversalBudgetExhausted($visitedNodes, $maxNodes)) {
                return;
            }
        }
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    private static function flattenValues(array $array, float|int $depth): array
    {
        return $depth === 1 ? array_values($array) : static::flatten($array, ArraySharedOps::decrementDepth($depth));
    }

    /**
     * @throws \RuntimeException
     */
    private static function handleTraversalLimit(bool $throwOnTooDeep, string $message): void
    {
        if ($throwOnTooDeep) {
            throw new \RuntimeException($message);
        }
    }

    /**
     * @param array<array-key, mixed> $array
     */
    private static function measureDepth(array $array): int
    {
        $maxDepth = 1;

        foreach ($array as $value) {
            if (is_array($value) && $value !== []) {
                $maxDepth = max($maxDepth, self::measureDepth($value) + 1);
            }
        }

        return $maxDepth;
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \RuntimeException
     */
    private static function measureDepthGuarded(
        array $array,
        int $currentDepth,
        int &$visitedNodes,
        int $maxDepth,
        int $maxNodes,
        bool $throwOnTooDeep,
    ): int {
        if (!self::traversalDepthAllowed($currentDepth, $maxDepth, $throwOnTooDeep)) {
            return 0;
        }

        $resolvedMaxDepth = 1;
        foreach ($array as $value) {
            if (!self::consumeTraversalNode($visitedNodes, $maxNodes, $throwOnTooDeep)) {
                break;
            }

            if (is_array($value) && $value !== []) {
                $resolvedMaxDepth = max(
                    $resolvedMaxDepth,
                    self::measureDepthGuarded(
                        $value,
                        $currentDepth + 1,
                        $visitedNodes,
                        $maxDepth,
                        $maxNodes,
                        $throwOnTooDeep,
                    ) + 1,
                );
            }

            if (!$throwOnTooDeep && self::traversalBudgetExhausted($visitedNodes, $maxNodes)) {
                break;
            }
        }

        return $resolvedMaxDepth;
    }

    private static function traversalBudgetExhausted(int $visitedNodes, int $maxNodes): bool
    {
        return $maxNodes > 0 && $visitedNodes >= $maxNodes;
    }

    /**
     * @throws \RuntimeException
     */
    private static function traversalDepthAllowed(
        int $currentDepth,
        int $maxDepth,
        bool $throwOnTooDeep,
    ): bool {
        if ($maxDepth <= 0 || $currentDepth <= $maxDepth) {
            return true;
        }

        self::handleTraversalLimit($throwOnTooDeep, 'Array traversal exceeded max depth.');

        return false;
    }

    /**
     * @param list<array-key> $keys
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    private static function validatedMatrixRow(mixed $row, array $keys): array
    {
        if (!is_array($row) || array_keys($row) !== $keys) {
            throw new InvalidArgumentException('Matrix rows must have identical keys for transpose.');
        }

        return $row;
    }
}
