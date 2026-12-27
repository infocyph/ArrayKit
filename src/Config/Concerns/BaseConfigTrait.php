<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Config\Concerns;

use Infocyph\ArrayKit\Array\DotNotation;
use Infocyph\ArrayKit\Config\EnvParser;
use Infocyph\ArrayKit\Config\Support\ConfigSnapshot;
use Infocyph\ArrayKit\Config\Support\EnvReference;
use InvalidArgumentException;
use OutOfBoundsException;
use RuntimeException;
use UnexpectedValueException;

/** @internal */
trait BaseConfigTrait
{
    private const int MAX_CACHE_BYTES = 16 * 1024 * 1024;

    private const int MAX_READ_CACHE_ENTRIES = 1024;

    /**
     * @var array<array-key, mixed> Internal storage for config items
     */
    protected array $items = [];

    protected bool $readCacheEnabled = true;

    protected bool $readOnly = false;

    /**
     * @var array<string, mixed>
     */
    protected array $resolvedValueCache = [];

    /**
     * @var array<string, array<array-key, mixed>>
     */
    protected array $snapshots = [];

    /**
     * Retrieve all configuration items.
     *
     * @return array<array-key, mixed> The entire configuration array
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * Append a value to a configuration array at the specified key.
     *
     * @param string $key The dot-notation key referencing an array
     * @param mixed $value The value to append
     * @return bool True on success
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function append(string $key, mixed $value): bool
    {
        $this->assertWritable();

        $array = $this->arrayValueForMutation($key);
        $array[] = $value;

        return $this->set($key, $array);
    }

    /**
     * Detect whether config changed compared to a named snapshot.
     * @phpstan-impure
     */
    public function changed(string $snapshot = 'default'): bool
    {
        if (!isset($this->snapshots[$snapshot])) {
            return true;
        }

        return $this->snapshots[$snapshot] !== $this->items;
    }

    /**
     * @throws \UnexpectedValueException
     */
    public function exportCache(string $path): bool
    {
        $directory = dirname($path);
        if ($directory !== '' && $directory !== '.' && !is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return false;
        }

        $export = var_export($this->materializeCacheValue($this->items), true);

        return $this->writeCacheFile($path, "<?php\n\nreturn {$export};\n");
    }

    /**
     * "Fill" config data where it's missing, i.e. DotNotation's fill logic.
     *
     * @param string|array<array-key, mixed> $key Dot-notation key or multiple [key => value]
     * @param mixed|null $value The value to set if missing
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function fill(string|array $key, mixed $value = null): bool
    {
        $this->assertWritable();

        $this->flushReadCache();
        DotNotation::fill($this->items, $key, $value);

        return true;
    }

    public function flushReadCache(): static
    {
        $this->resolvedValueCache = [];

        return $this;
    }

    /**
     * Remove/unset a key (or keys) from configuration using dot notation + wildcard expansions.
     */
    /**
     * @param string|int|array<int, string|int> $key
     * @throws \RuntimeException
     */
    public function forget(string|int|array $key): bool
    {
        $this->assertWritable();

        $this->flushReadCache();
        DotNotation::forget($this->items, $key);

        return true;
    }

    public function forgetSnapshot(string $name = 'default'): bool
    {
        if (!isset($this->snapshots[$name])) {
            return false;
        }

        unset($this->snapshots[$name]);

        return true;
    }

    /**
     * Get one or multiple items from the configuration.
     * Includes wildcard support (e.g. '*'), {first}, {last}, etc.
     *
     * @param string|int|array<int, string|int>|null $key Dot-notation key(s) or null for entire config
     * @param mixed|null $default Default value if key not found
     * @return mixed The value(s) found or default
     */
    public function get(string|int|array|null $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->items;
        }

        if (is_array($key)) {
            $results = [];
            foreach ($key as $path) {
                $results[(string) $path] = $this->getResolvedValue($path, $default);
            }

            return $results;
        }

        return $this->getResolvedValue($key, $default);
    }

    /**
     * Get an array value or fallback default when type does not match.
     *
     * @param array<array-key, mixed>|null $default
     * @return array<array-key, mixed>|null
     */
    public function getArray(string|int $key, ?array $default = null): ?array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }

    /**
     * Get a bool value or fallback default when type does not match.
     */
    public function getBool(string|int $key, ?bool $default = null): ?bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : $default;
    }

    /**
     * Get an enum instance from a scalar stored config value.
     *
     * @param class-string<\UnitEnum> $enumClass
     * @throws \InvalidArgumentException
     */
    public function getEnum(string|int $key, string $enumClass, ?\UnitEnum $default = null): ?\UnitEnum
    {
        if (!enum_exists($enumClass)) {
            throw new InvalidArgumentException("Enum class [{$enumClass}] does not exist.");
        }

        $value = $this->get($key, null);
        if ($value === null) {
            return $default;
        }

        if (is_subclass_of($enumClass, \BackedEnum::class)) {
            return self::resolveBackedEnum($enumClass, $value) ?? $default;
        }

        if (!is_string($value)) {
            return $default;
        }

        foreach ($enumClass::cases() as $case) {
            if ($case->name === $value) {
                return $case;
            }
        }

        return $default;
    }

    /**
     * Get a float value or fallback default when type does not match.
     */
    public function getFloat(string|int $key, ?float $default = null): ?float
    {
        $value = $this->get($key, $default);

        return is_float($value) ? $value : $default;
    }

    /**
     * Get an int value or fallback default when type does not match.
     */
    public function getInt(string|int $key, ?int $default = null): ?int
    {
        $value = $this->get($key, $default);

        return is_int($value) ? $value : $default;
    }

    /**
     * Get a list array value or fallback default when type does not match.
     *
     * @param array<int, mixed>|null $default
     * @return array<int, mixed>|null
     */
    public function getList(string|int $key, ?array $default = null): ?array
    {
        $value = $this->get($key, $default);
        if (!is_array($value) || !array_is_list($value)) {
            return $default;
        }

        return $value;
    }

    /**
     * Get a required configuration value or throw when missing.
     *
     * @param string|int|array<int, int|string> $key
     * @throws \OutOfBoundsException
     */
    public function getOrFail(string|int|array $key): mixed
    {
        $missing = new \stdClass();
        if (is_array($key)) {
            $values = [];
            foreach ($key as $path) {
                $value = $this->get($path, $missing);
                if ($value === $missing) {
                    throw new OutOfBoundsException("Required config key [{$path}] is missing.");
                }

                $values[(string) $path] = $value;
            }

            return $values;
        }

        $value = $this->get($key, $missing);
        if ($value === $missing) {
            throw new OutOfBoundsException("Required config key [{$key}] is missing.");
        }

        return $value;
    }

    /**
     * Get a string value or fallback default when type does not match.
     */
    public function getString(string|int $key, ?string $default = null): ?string
    {
        $value = $this->get($key, $default);

        return is_string($value) ? $value : $default;
    }

    /**
     * Check if one or multiple keys exist in the configuration (no wildcard).
     *
     * @param string|array<int, string> $keys Dot-notation key(s)
     * @return bool True if the key(s) exist
     */
    public function has(string|array $keys): bool
    {
        return array_all((array) $keys, fn($key) => $this->hasResolvedValue($key));
    }

    /**
     * Check if *any* of the given keys exist (no wildcard).
     *
     * @param string|array<int, string> $keys Dot-notation key(s)
     * @return bool True if at least one key exists
     */
    public function hasAny(string|array $keys): bool
    {
        return array_any((array) $keys, fn($key) => $this->hasResolvedValue($key));
    }

    public function isReadonly(): bool
    {
        return $this->readOnly;
    }

    /**
     * Load configuration directly from an array resource.
     *
     * @param array<array-key, mixed> $resource The array containing config items
     * @return bool True if loaded successfully, false if already loaded
     * @throws \RuntimeException
     */
    public function loadArray(array $resource): bool
    {
        $this->assertWritable();

        if (count($this->items) === 0) {
            $this->items = $resource;
            $this->flushReadCache();

            return true;
        }

        return false;
    }

    /**
     * @throws \UnexpectedValueException
     * @throws \RuntimeException
     */
    public function loadCache(string $path): bool
    {
        return $this->loadFile($path);
    }

    /**
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function loadEnvFile(string $path): bool
    {
        $this->assertWritable();

        if (count($this->items) !== 0) {
            return false;
        }

        return $this->loadArray(EnvParser::parseFile($path));
    }

    /**
     * Load configuration from a specified file path (PHP returning array).
     *
     * @param string $path The file path to load
     * @return bool True if loaded successfully, false if already loaded or file missing
     * @throws \UnexpectedValueException
     * @throws \RuntimeException
     */
    public function loadFile(string $path): bool
    {
        $this->assertWritable();

        if (count($this->items) === 0 && is_file($path) && is_readable($path)) {
            $loaded = include $path;
            if (!is_array($loaded)) {
                throw new UnexpectedValueException("Config file [{$path}] must return an array.");
            }

            $this->items = $loaded;
            $this->flushReadCache();

            return true;
        }

        return false;
    }

    /**
     * Merge a config array into current items.
     *
     * @param array<array-key, mixed> $items
     * @throws \RuntimeException
     */
    public function merge(array $items): bool
    {
        $this->assertWritable();
        $this->flushReadCache();
        $this->items = array_replace_recursive($this->items, $items);

        return true;
    }

    /**
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function mergeEnvFile(string $path): bool
    {
        return $this->merge(EnvParser::parseFile($path));
    }

    /**
     * Overlay another config array on top of current items.
     *
     * @param array<array-key, mixed> $overlay
     * @throws \RuntimeException
     */
    public function overlay(array $overlay): bool
    {
        return $this->merge($overlay);
    }

    /**
     * Prepend a value to a configuration array at the specified key.
     * (No direct wildcard usage, though underlying DotNotation can handle it if needed.)
     *
     * @param string $key The dot-notation key referencing an array
     * @param mixed $value The value to prepend
     * @return bool True on success
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function prepend(string $key, mixed $value): bool
    {
        $this->assertWritable();

        $array = $this->arrayValueForMutation($key);
        array_unshift($array, $value);

        return $this->set($key, $array);
    }

    public function readCache(bool $enabled = true): static
    {
        $this->readCacheEnabled = $enabled;

        if (!$enabled) {
            $this->flushReadCache();
        }

        return $this;
    }

    public function readCacheEnabled(): bool
    {
        return $this->readCacheEnabled;
    }

    /**
     * Enable/disable read-only mode.
     */
    public function readonly(bool $enabled = true): static
    {
        $this->readOnly = $enabled;

        return $this;
    }

    /**
     * Reload configuration from an array or file path, replacing existing data.
     *
     * @param array<array-key, mixed>|string $source
     * @throws \UnexpectedValueException
     * @throws \RuntimeException
     */
    public function reload(array|string $source): bool
    {
        $this->assertWritable();

        if (is_array($source)) {
            return $this->replace($source);
        }

        if (!is_file($source) || !is_readable($source)) {
            return false;
        }

        $loaded = include $source;
        if (!is_array($loaded)) {
            throw new UnexpectedValueException("Config file [{$source}] must return an array.");
        }

        return $this->replace($loaded);
    }

    /**
     * Replace the entire configuration storage with a new array.
     *
     * @param array<array-key, mixed> $items
     * @throws \RuntimeException
     */
    public function replace(array $items): bool
    {
        $this->assertWritable();

        $this->flushReadCache();
        $this->items = $items;

        return true;
    }

    /**
     * Restore configuration from a named snapshot.
     * @throws \RuntimeException
     */
    public function restore(string $name = 'default'): bool
    {
        $this->assertWritable();
        if (!isset($this->snapshots[$name])) {
            return false;
        }

        $this->flushReadCache();
        // Saved arrays have no reference cells; PHP copy-on-write isolates
        // later mutations without expanding shared array storage again.
        $this->items = $this->snapshots[$name];

        return true;
    }

    /**
     * Set a configuration value by dot-notation key (wildcard support),
     * optionally controlling overwrite vs. fill-like behavior.
     *
     * If no key is provided, replaces the entire config array with $value.
     *
     * @param string|array<array-key, mixed>|null $key Dot-notation key or [key => value] array
     * @param mixed|null $value The value to set
     * @param bool $overwrite Overwrite existing? Default true.
     * @return bool True on success
     * @throws \RuntimeException
     * @throws \InvalidArgumentException
     */
    public function set(string|array|null $key = null, mixed $value = null, bool $overwrite = true): bool
    {
        $this->assertWritable();

        $this->flushReadCache();

        return DotNotation::set($this->items, $key, $value, $overwrite);
    }

    /**
     * Save a named snapshot of current configuration.
     * @throws \UnexpectedValueException
     */
    public function snapshot(string $name = 'default'): bool
    {
        $copy = ConfigSnapshot::detach($this->items);
        $this->snapshots[$name] = $copy;

        return true;
    }

    /** @throws \InvalidArgumentException|\UnexpectedValueException */
    public function snapshotBounded(string $name, int $maxSnapshots): bool
    {
        if ($maxSnapshots < 1) {
            throw new InvalidArgumentException('The snapshot limit must be positive.');
        }

        return (isset($this->snapshots[$name]) || count($this->snapshots) < $maxSnapshots) && $this->snapshot($name);
    }

    /**
     * @throws \RuntimeException
     */
    protected function assertWritable(): void
    {
        if ($this->readOnly) {
            throw new RuntimeException('Configuration is read-only.');
        }
    }

    protected function cacheResolvedValue(string $cacheKey, mixed $value): mixed
    {
        if (count($this->resolvedValueCache) >= self::MAX_READ_CACHE_ENTRIES) {
            $this->resolvedValueCache = [];
        }

        return $this->resolvedValueCache[$cacheKey] = $value;
    }

    protected function getResolvedValue(int|string $key, mixed $default = null): mixed
    {
        $resolved = $this->resolveRawValue($key);

        return $resolved === $this->missingValueMarker() ? $this->resolveDefault($default) : $resolved;
    }

    protected function hasResolvedValue(int|string $key): bool
    {
        return $this->resolveRawValue($key) !== $this->missingValueMarker();
    }

    protected function isReadCacheSafePath(string $path): bool
    {
        if (
            !str_contains($path, '.')
            || str_contains($path, '\\')
            || str_contains($path, '*')
            || str_contains($path, '{')
        ) {
            return false;
        }

        $cursor = $this->items;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor)) {
                return false;
            }

            if (!array_key_exists($segment, $cursor)) {
                return true;
            }

            // Array keys like "0" and "-1" are stored as integers by PHP.
            // ReflectionReference requires the actual key type, unlike array_key_exists().
            $arrayKey = (string) (int) $segment === $segment ? (int) $segment : $segment;
            if (\ReflectionReference::fromArrayElement($cursor, $arrayKey) !== null) {
                return false;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor === null || is_scalar($cursor);
    }

    /**
     * @throws \UnexpectedValueException
     */
    protected function materializeCacheValue(#[\SensitiveParameter] mixed $value): mixed
    {
        $activeReferences = [];
        $activeObjects = [];
        $remaining = ['nodes' => 100000, 'bytes' => self::MAX_CACHE_BYTES];

        return $this->materializeCacheValueRecursive($value, $activeReferences, $activeObjects, $remaining, 256);
    }

    protected function missingValueMarker(): object
    {
        static $missing;

        if (!is_object($missing)) {
            $missing = new \stdClass();
        }

        return $missing;
    }

    protected function resolveDefault(mixed $default): mixed
    {
        return $default instanceof \Closure ? $default() : $default;
    }

    protected function resolveRawValue(int|string $key): mixed
    {
        if (
            is_int($key)
            || (!str_contains($key, '.') && !str_contains($key, '\\'))
        ) {
            return array_key_exists($key, $this->items)
                ? $this->items[$key]
                : $this->missingValueMarker();
        }

        if (!$this->readCacheEnabled || !$this->isReadCacheSafePath($key)) {
            return DotNotation::get($this->items, $key, $this->missingValueMarker());
        }

        $cacheKey = $this->valueCacheKey($key);
        if (array_key_exists($cacheKey, $this->resolvedValueCache)) {
            return $this->resolvedValueCache[$cacheKey];
        }

        return $this->cacheResolvedValue(
            $cacheKey,
            DotNotation::get($this->items, $key, $this->missingValueMarker()),
        );
    }

    protected function valueCacheKey(int|string $key): string
    {
        return is_int($key) ? 'i:' . $key : 's:' . $key;
    }

    /**
     * @throws \UnexpectedValueException
     */
    protected function writeCacheFile(string $path, #[\SensitiveParameter] string $contents): bool
    {
        if (strlen($contents) > self::MAX_CACHE_BYTES) {
            throw new UnexpectedValueException('Generated configuration cache exceeds the output byte limit.');
        }

        try {
            if (token_get_all($contents, TOKEN_PARSE) === []) {
                throw new UnexpectedValueException('Generated configuration cache is empty.');
            }
        } catch (\ParseError $error) {
            throw new UnexpectedValueException('Generated configuration cache contains invalid PHP syntax.', 0, $error);
        }

        $directory = dirname($path);
        $temporaryPath = tempnam($directory, '.arraykit-');
        if ($temporaryPath === false) {
            return false;
        }

        $written = file_put_contents($temporaryPath, $contents, LOCK_EX);
        if ($written !== strlen($contents)) {
            unlink($temporaryPath);

            return false;
        }

        if (rename($temporaryPath, $path)) {
            return true;
        }

        unlink($temporaryPath);

        return false;
    }

    /** @throws \UnexpectedValueException */
    private static function chargeCacheString(#[\SensitiveParameter] mixed $value, int &$remaining): void
    {
        if (is_string($value) && ($remaining -= strlen($value)) < 0) {
            throw new UnexpectedValueException('Compiled configuration exceeds the string byte limit.');
        }
    }

    /** @param class-string<\BackedEnum> $enumClass */
    private static function resolveBackedEnum(string $enumClass, mixed $value): ?\BackedEnum
    {
        $backingType = new \ReflectionEnum($enumClass)->getBackingType();
        if (!$backingType instanceof \ReflectionNamedType) {
            return null;
        }

        return match ($backingType->getName()) {
            'int' => is_int($value) ? $enumClass::tryFrom($value) : null,
            'string' => is_string($value) ? $enumClass::tryFrom($value) : null,
            default => null,
        };
    }

    /**
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     */
    private function arrayValueForMutation(string $key): array
    {
        $missing = $this->missingValueMarker();
        $array = $this->get($key, $missing);
        if ($array === $missing) {
            return [];
        }

        if (!is_array($array)) {
            throw new InvalidArgumentException("Config value [{$key}] must be an array.");
        }

        return $array;
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, true> $activeReferences
     * @param array<int, true> $activeObjects
     * @param array{nodes: int, bytes: int} $remaining
     * @return array<array-key, mixed>
     * @throws \UnexpectedValueException
     */
    private function materializeCacheArray(
        #[\SensitiveParameter]
        array $value,
        array &$activeReferences,
        array &$activeObjects,
        array &$remaining,
        int $depth,
    ): array {
        $materialized = [];
        foreach ($value as $key => $entry) {
            self::chargeCacheString($key, $remaining['bytes']);

            $reference = \ReflectionReference::fromArrayElement($value, $key);
            $referenceId = $reference === null ? null : bin2hex($reference->getId());
            if ($referenceId !== null) {
                if (isset($activeReferences[$referenceId])) {
                    throw new UnexpectedValueException('Compiled configuration contains a cyclic array reference.');
                }

                $activeReferences[$referenceId] = true;
            }

            try {
                $materialized[$key] = $this->materializeCacheValueRecursive(
                    $entry,
                    $activeReferences,
                    $activeObjects,
                    $remaining,
                    $depth - 1,
                );
            } finally {
                if ($referenceId !== null) {
                    unset($activeReferences[$referenceId]);
                }
            }
        }

        return $materialized;
    }

    /**
     * @param array<string, true> $activeReferences
     * @param array<int, true> $activeObjects
     * @param array{nodes: int, bytes: int} $remaining
     * @throws \UnexpectedValueException
     */
    private function materializeCacheValueRecursive(
        #[\SensitiveParameter]
        mixed $value,
        array &$activeReferences,
        array &$activeObjects,
        array &$remaining,
        int $depth,
    ): mixed {
        if ($depth < 1 || --$remaining['nodes'] < 0) {
            throw new UnexpectedValueException('Compiled configuration exceeds the traversal limits.');
        }

        self::chargeCacheString($value, $remaining['bytes']);

        if ($value instanceof EnvReference || $value instanceof \Closure) {
            $objectId = spl_object_id($value);
            if (isset($activeObjects[$objectId])) {
                throw new UnexpectedValueException('Compiled configuration contains a cyclic deferred value.');
            }

            $activeObjects[$objectId] = true;

            try {
                $resolved = $value instanceof EnvReference ? $value->resolve() : $value();

                return $this->materializeCacheValueRecursive($resolved, $activeReferences, $activeObjects, $remaining, $depth - 1);
            } finally {
                unset($activeObjects[$objectId]);
            }
        }

        if ($value instanceof \UnitEnum || $value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            return $this->materializeCacheArray($value, $activeReferences, $activeObjects, $remaining, $depth);
        }

        throw new UnexpectedValueException(
            'Compiled configuration contains unsupported value type [' . get_debug_type($value) . '].',
        );
    }
}
