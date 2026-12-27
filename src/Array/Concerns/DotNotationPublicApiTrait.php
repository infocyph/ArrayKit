<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Array\Concerns;

use Infocyph\ArrayKit\Array\ArraySingle;
use Infocyph\ArrayKit\Array\DotNotationPathOps;
use InvalidArgumentException;

/** @internal */
trait DotNotationPublicApiTrait
{
    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function all(array $array): array
    {
        return $array;
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function arrayValue(array $array, string $key, mixed $default = null): array
    {
        $value = self::get($array, $key, $default);
        if (!is_array($value)) {
            throw new InvalidArgumentException('Expected array, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     */
    public static function boolean(array $array, string $key, mixed $default = null): bool
    {
        $value = self::get($array, $key, $default);
        if (!is_bool($value)) {
            throw new InvalidArgumentException('Expected bool, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * Compile an array-only getter with an explicit traversal budget.
     *
     * @return \Closure(array<array-key, mixed>, mixed=): mixed
     * @throws \InvalidArgumentException
     */
    public static function compile(string $path, int $maxDepth = 32, int $maxNodes = 10000): \Closure
    {
        $segments = self::boundedPath($path, $maxDepth, $maxNodes);

        /** @param array<array-key, mixed> $array */
        return static function (array $array, mixed $default = null) use ($segments, $maxNodes): mixed {
            $missing = self::missing();
            $result = DotNotationPathOps::traverseGet(
                $array,
                $segments,
                $default,
                $missing,
                self::value(...),
                maxNodes: $maxNodes,
                throwOnTooDeep: true,
                allowObjects: false,
            );

            return $result === $missing ? self::value($default) : $result;
        };
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    public static function expand(array $array): array
    {
        $results = [];
        foreach ($array as $key => $value) {
            self::set($results, $key, $value);
        }

        return $results;
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<array-key, mixed>|string $keys
     * @throws \InvalidArgumentException
     */
    public static function fill(array &$array, array|string $keys, mixed $value = null): void
    {
        self::set($array, $keys, $value, false);
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function flatten(array $array, string $prepend = ''): array
    {
        $results = [];
        self::flattenInto($array, $prepend, $results);

        return $results;
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     */
    public static function float(array $array, string $key, mixed $default = null): float
    {
        $value = self::get($array, $key, $default);
        if (!is_float($value)) {
            throw new InvalidArgumentException('Expected float, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $target
     * @param array<int, int|string>|string|int|null $keys
     */
    public static function forget(array &$target, array|string|int|null $keys): void
    {
        if ($keys === null || $keys === []) {
            return;
        }

        if (is_array($keys)) {
            foreach ($keys as $path) {
                self::forget($target, $path);
            }

            return;
        }

        self::forgetBySegments($target, DotNotationPathOps::splitPath((string) $keys));
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|int|string|null $keys
     */
    public static function get(array $array, array|int|string|null $keys = null, mixed $default = null): mixed
    {
        if ($keys === null) {
            return $array;
        }

        if (is_array($keys)) {
            $results = [];
            foreach ($keys as $k) {
                $resolvedKey = (string) $k;
                $results[$resolvedKey] = self::getValue($array, $resolvedKey, $default);
            }

            return $results;
        }

        return self::getValue($array, $keys, $default);
    }

    /**
     * Safe get variant with traversal limits for deep or user-controlled data.
     *
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|int|string|null $keys
     * @throws \RuntimeException
     */
    public static function getSafe(
        array $array,
        array|int|string|null $keys = null,
        mixed $default = null,
        int $maxDepth = 256,
        int $maxNodes = 100000,
        bool $throwOnTooDeep = false,
        bool $allowObjects = true,
    ): mixed {
        if ($keys === null) {
            return $array;
        }

        if ($keys === []) {
            return [];
        }

        $visitedNodes = 0;

        if (is_array($keys)) {
            $results = [];
            foreach ($keys as $k) {
                if (!self::canResolveSafeKey($visitedNodes, $maxNodes, $throwOnTooDeep)) {
                    break;
                }

                $resolvedKey = (string) $k;
                $results[$resolvedKey] = self::getValueSafe(
                    $array,
                    $resolvedKey,
                    $default,
                    $maxDepth,
                    $maxNodes,
                    $throwOnTooDeep,
                    $visitedNodes,
                    $allowObjects,
                );
            }

            return $results;
        }

        return self::getValueSafe(
            $array,
            $keys,
            $default,
            $maxDepth,
            $maxNodes,
            $throwOnTooDeep,
            $visitedNodes,
            $allowObjects,
        );
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|string $keys
     */
    public static function has(array $array, array|string $keys): bool
    {
        if ($array === [] || $keys === '' || $keys === []) {
            return false;
        }

        if (is_string($keys) && self::isDirectKey($keys) && ArraySingle::exists($array, $keys)) {
            return true;
        }

        $keys = (array) $keys;
        $missing = self::missing();
        foreach ($keys as $key) {
            $resolvedKey = (string) $key;
            if (self::isDirectKey($resolvedKey) && ArraySingle::exists($array, $resolvedKey)) {
                continue;
            }
            if (DotNotationPathOps::segmentExact($array, $resolvedKey, $missing) === $missing) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|string $keys
     */
    public static function hasAny(array $array, array|string $keys): bool
    {
        if ($array === [] || $keys === '' || $keys === []) {
            return false;
        }

        $keys = (array) $keys;

        return array_any($keys, static fn(int|string $key): bool => self::has($array, (string) $key));
    }

    /**
     * Determine whether a path includes wildcard/special selector segments.
     */
    public static function hasWildcard(string $path): bool
    {
        return array_any(
            DotNotationPathOps::splitPath($path),
            static fn(string $segment): bool => $segment === '*' || $segment === '{first}' || $segment === '{last}',
        );
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     */
    public static function integer(array $array, string $key, mixed $default = null): int
    {
        $value = self::get($array, $key, $default);
        if (!is_int($value)) {
            throw new InvalidArgumentException('Expected int, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * Determine whether a path resolves to at least one existing value.
     *
     * For wildcard paths, returns true if any matched result is present.
     *
     * @param array<array-key, mixed> $array
     */
    public static function matches(array $array, string $path): bool
    {
        if (!self::hasWildcard($path)) {
            return self::has($array, $path);
        }

        return DotNotationPathOps::matchesPath($array, DotNotationPathOps::splitPath($path));
    }

    /**
     * Move a dot path from one key to another.
     *
     * @param array<array-key, mixed> $array
     * @throws \Throwable
     * @throws \InvalidArgumentException
     */
    public static function move(array &$array, string $from, string $to, bool $overwrite = true): bool
    {
        return self::rename($array, $from, $to, $overwrite);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function offsetExists(array $array, string $key): bool
    {
        return self::has($array, $key);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function offsetGet(array $array, string $key): mixed
    {
        return self::get($array, $key);
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     */
    public static function offsetSet(array &$array, string $key, mixed $value): void
    {
        self::set($array, $key, $value);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public static function offsetUnset(array &$array, string $key): void
    {
        self::forget($array, $key);
    }

    /**
     * Return all leaf paths from the array.
     *
     * @param array<array-key, mixed> $array
     * @return array<int, string>
     */
    public static function paths(array $array): array
    {
        return array_keys(self::flatten($array));
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<int, int|string>|string $keys
     * @return array<array-key, mixed>
     */
    public static function pluck(array $array, array|string $keys, mixed $default = null): array
    {
        $keys = (array) $keys;
        $results = [];

        foreach ($keys as $key) {
            $results[$key] = self::get($array, $key, $default);
        }

        return $results;
    }

    /**
     * Rename a dot path from one key to another.
     *
     * @param array<array-key, mixed> $array
     * @throws \Throwable
     * @throws \InvalidArgumentException
     */
    public static function rename(array &$array, string $from, string $to, bool $overwrite = true): bool
    {
        if (!self::has($array, $from)) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        if (!$overwrite && self::has($array, $to)) {
            return false;
        }

        $value = self::get($array, $from);
        // Stage array mutations so a rejected destination cannot remove the
        // source. Remove first to preserve parent/child path semantics.
        // User-defined object setters remain caller-owned side effects.
        $staged = $array;
        [$references, $originals] = DotNotationPathOps::mutationReferences($array, [$from, $to]);

        try {
            self::forget($staged, $from);
            self::set($staged, $to, $value, $overwrite);
        } catch (\Throwable $error) {
            DotNotationPathOps::restoreMutationReferences($references, $originals);

            throw $error;
        }
        $array = $staged;

        return true;
    }

    /**
     * @param array<array-key, mixed> $array
     * @param array<array-key, mixed>|string|null $keys
     * @throws \InvalidArgumentException
     */
    public static function set(array &$array, array|string|null $keys = null, mixed $value = null, bool $overwrite = true): bool
    {
        if ($keys === null) {
            $array = (array) $value;

            return true;
        }

        if (is_array($keys)) {
            foreach ($keys as $k => $val) {
                self::setValue($array, (string) $k, $val, $overwrite);
            }
        } else {
            self::setValue($array, $keys, $value, $overwrite);
        }

        return true;
    }

    /**
     * Set a bounded path after checking every affected branch for references and object traversal.
     *
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public static function setSafe(
        array &$array,
        string $path,
        mixed $value,
        bool $overwrite = true,
        int $maxDepth = 32,
        int $maxNodes = 10000,
    ): void {
        $segments = self::boundedPath($path, $maxDepth, $maxNodes);
        self::assertSafeSet($array, $segments, 0, $maxNodes);
        self::setValue($array, $path, $value, $overwrite, $segments);
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \InvalidArgumentException
     */
    public static function string(array $array, string $key, mixed $default = null): string
    {
        $value = self::get($array, $key, $default);
        if (!is_string($value)) {
            throw new InvalidArgumentException('Expected string, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    public static function tap(array $array, callable $callback): array
    {
        $callback($array);

        return $array;
    }

    /**
     * @param array<int, string> $segments
     * @throws \RuntimeException
     */
    private static function assertSafeSet(mixed $target, array $segments, int $position, int &$remaining): void
    {
        if ($position === count($segments)) {
            return;
        }

        if (is_object($target)) {
            throw new \RuntimeException('Guarded dot writes require array branches.');
        }

        $array = is_array($target) ? $target : [];
        $segment = $segments[$position];
        if ($segment === '*') {
            foreach ($array as $key => $value) {
                self::checkSafeSetSlot($array, $key, $remaining);
                self::assertSafeSet($value, $segments, $position + 1, $remaining);
            }

            return;
        }

        $key = DotNotationPathOps::unescapeSegment($segment);
        self::checkSafeSetSlot($array, $key, $remaining);
        self::assertSafeSet($array[$key] ?? null, $segments, $position + 1, $remaining);
    }

    /**
     * @return array<int, string>
     * @throws \InvalidArgumentException
     */
    private static function boundedPath(string $path, int $maxDepth, int $maxNodes): array
    {
        if ($maxDepth < 1 || $maxDepth > 256 || $maxNodes < 1 || strlen($path) > 4096) {
            throw new \InvalidArgumentException('Expected a dot path of at most 4096 bytes, depth in 1..256 and a positive node limit.');
        }

        $segments = DotNotationPathOps::splitPath($path);
        if (count($segments) > $maxDepth) {
            throw new \InvalidArgumentException('Dot path exceeds the configured depth.');
        }

        return $segments;
    }

    /**
     * @param array<array-key, mixed> $array
     * @throws \RuntimeException
     */
    private static function checkSafeSetSlot(array $array, int|string $key, int &$remaining): void
    {
        if (--$remaining < 0) {
            throw new \RuntimeException('Guarded dot write exceeded max node count.');
        }

        if (array_key_exists($key, $array) && \ReflectionReference::fromArrayElement($array, $key) !== null) {
            throw new \RuntimeException('Guarded dot writes cannot target referenced slots.');
        }
    }
}
