<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\DTO\Concerns;

use Infocyph\ArrayKit\DTO\DTOGraphGuard;
use InvalidArgumentException;
use ReflectionNamedType;
use ReflectionObject;
use ReflectionProperty;

/**
 * Provides DTO hydration and array export helpers.
 */
trait DTOTrait
{
    /**
     * Create a new instance of the using class and populate
     * its public properties from the given array.
     *
     * Unknown keys are ignored. Matching public properties are assigned.
     *
     * @param array<array-key, mixed> $values Key-value pairs matching property names
     */
    public static function create(array $values): static
    {
        return new static()->fromArray($values);
    }

    /**
     * Populate the current object from an array of values.
     *
     * Unknown keys are ignored.
     *
     * @param array<array-key, mixed> $values Key-value pairs matching property names
     */
    public function fromArray(array $values): static
    {
        return $this->hydrate($values);
    }

    /**
     * Populate DTO with optional key mapping and coercion.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string> $mapping
     */
    public function hydrate(array $values, array $mapping = [], bool $coerce = false): static
    {
        foreach ($values as $key => $value) {
            $property = is_string($key) && isset($mapping[$key]) ? $mapping[$key] : $key;
            if (!is_string($property) || !$this->isHydratableProperty($property)) {
                continue;
            }

            $this->assignProperty($property, $value, $coerce);
        }

        return $this;
    }

    /**
     * Hydrate DTO using nested DTO constructors when property type is DTO-like.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string> $mapping
     */
    public function hydrateNested(array $values, array $mapping = [], bool $coerce = false): static
    {
        foreach ($values as $key => $value) {
            $property = is_string($key) && isset($mapping[$key]) ? $mapping[$key] : $key;
            if (!is_string($property) || !$this->isHydratableProperty($property)) {
                continue;
            }

            $value = $this->resolveNestedValue($property, $value);
            $this->assignProperty($property, $value, $coerce);
        }

        return $this;
    }

    /**
     * Hydrate nested DTO data only after the complete input graph passes the
     * configured cycle, depth and node limits.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string> $mapping
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function hydrateNestedGuarded(
        array $values,
        array $mapping = [],
        bool $coerce = false,
        int $maxDepth = 64,
        int $maxNodes = 100000,
    ): static {
        DTOGraphGuard::assertWithinLimits($values, $maxDepth, $maxNodes);

        return $this->hydrateNested($values, $mapping, $coerce);
    }

    /**
     * Hydrate declared public writable properties and accept exact decimal strings for integer fields.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string> $mapping
     * @throws \InvalidArgumentException
     * @throws \TypeError
     */
    public function hydrateStrict(array $values, array $mapping = []): static
    {
        foreach (array_keys($values) as $key) {
            $name = is_string($key) ? ($mapping[$key] ?? $key) : '';
            $property = property_exists($this, $name) ? new ReflectionProperty($this, $name) : null;
            if (
                $property === null || !$property->isPublic() || $property->isStatic()
                || !$property->isDefault() || $property->isReadOnly() || $property->hasHooks()
                || $property->isPrivateSet() || $property->isProtectedSet()
            ) {
                throw new InvalidArgumentException('Strict hydration requires a declared public writable property without hooks.');
            }

            $type = $property->getType();
            $this->assignProperty(
                $name,
                $type instanceof ReflectionNamedType && $type->getName() === 'int'
                    ? self::exactInteger($values[$key], $type->allowsNull())
                    : $values[$key],
                false,
            );
        }

        return $this;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param array<string, string> $mapping
     */
    public function replaceFromArray(array $values, array $mapping = [], bool $coerce = false): static
    {
        return $this->hydrate($values, $mapping, $coerce);
    }

    /**
     * Convert the current object's public properties into an array.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        $result = [];
        foreach (new ReflectionObject($this)->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && $property->isInitialized($this)) {
                $result[$property->getName()] = $property->getValue($this);
            }
        }

        return $result;
    }

    /**
     * Export DTO recursively (nested DTO/array values are converted to arrays).
     *
     * @return array<array-key, mixed>
     */
    public function toArrayDeep(): array
    {
        $result = [];
        foreach ($this->toArray() as $key => $value) {
            $result[$key] = $this->exportValue($value);
        }

        return $result;
    }

    /**
     * Export recursively after the complete public DTO/array graph passes the
     * configured cycle, depth and node limits.
     *
     * @return array<array-key, mixed>
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function toArrayDeepGuarded(int $maxDepth = 64, int $maxNodes = 100000): array
    {
        return DTOGraphGuard::export($this, $maxDepth, $maxNodes);
    }

    /** @throws \InvalidArgumentException */
    private static function exactInteger(mixed $value, bool $nullable): ?int
    {
        if (is_int($value) || ($nullable && $value === null)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[+-]?(?:0|[1-9][0-9]*)$/D', $value) === 1) {
            $integer = filter_var($value, FILTER_VALIDATE_INT);
            if (is_int($integer)) {
                return $integer;
            }
        }

        throw new InvalidArgumentException('Strict integer hydration requires an in-range decimal integer.');
    }

    private function assignProperty(string $property, mixed $value, bool $coerce): void
    {
        if (!$coerce) {
            $this->{$property} = $value;

            return;
        }

        $reflection = new ReflectionProperty($this, $property);
        $type = $reflection->getType();
        if ($value === null && $type?->allowsNull()) {
            $this->{$property} = null;

            return;
        }

        if (!$type instanceof ReflectionNamedType || $type->isBuiltin() === false) {
            $this->{$property} = $value;

            return;
        }

        $this->{$property} = $this->coerceBuiltinValue($value, $type->getName());
    }

    private function coerceBuiltinValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'int' => is_numeric($value) ? (int) $value : $value,
            'float' => is_numeric($value) ? (float) $value : $value,
            'string' => is_scalar($value) || $value === null ? (string) $value : $value,
            'bool' => is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            'array' => is_array($value) ? $value : [$value],
            default => $value,
        };

    }

    private function exportValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                $result[$key] = $this->exportValue($item);
            }

            return $result;
        }

        if (is_object($value) && is_callable([$value, 'toArrayDeep'])) {
            return $value->toArrayDeep();
        }

        if (is_object($value) && is_callable([$value, 'toArray'])) {
            return $value->toArray();
        }

        return $value;
    }

    private function isHydratableProperty(string $property): bool
    {
        if (!property_exists($this, $property)) {
            return false;
        }

        $reflection = new ReflectionProperty($this, $property);

        return $reflection->isPublic() && !$reflection->isStatic();
    }

    private function resolveNestedValue(string $property, mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $reflection = new ReflectionProperty($this, $property);
        $type = $reflection->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return $value;
        }

        $className = $type->getName();
        if (class_exists($className) && is_callable([$className, 'create'])) {
            return $className::create($value);
        }

        if (!class_exists($className)) {
            return $value;
        }

        $reflection = new \ReflectionClass($className);
        if (!$reflection->isInstantiable()) {
            return $value;
        }

        $instance = new $className();
        if (is_callable([$instance, 'fromArray'])) {
            return $instance->fromArray($value);
        }

        return $value;
    }
}
