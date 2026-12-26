<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Collection;

use Generator;
use Infocyph\Runwire\Coroutine\CoroutineScope;
use Infocyph\Runwire\RequestContext;
use Infocyph\Runwire\RuntimeContext;
use InvalidArgumentException;
use IteratorAggregate;
use LengthException;
use LogicException;
use Traversable;

/**
 * @template TKey of array-key
 * @template TValue
 *
 * @implements IteratorAggregate<TKey, TValue>
 */
final readonly class LazyCollection implements IteratorAggregate
{
    /**
     * @param \Closure(?RunwireLazyBinding): iterable<TKey, TValue> $factory
     */
    private function __construct(
        private \Closure $factory,
        private ?RunwireLazyBinding $runwire = null,
        private bool $factoryChecksRunwire = false,
    ) {}

    /**
     * @template TFromKey of array-key
     * @template TFromValue
     *
     * @param iterable<TFromKey, TFromValue> $source
     * @return self<TFromKey, TFromValue>
     */
    public static function from(iterable $source): self
    {
        if (is_array($source) && !self::hasReferencedEntries($source)) {
            return new self(static function (?RunwireLazyBinding $binding) use ($source): array {
                unset($binding);

                return $source;
            });
        }

        return self::fromReplay($source, null);
    }

    /**
     * Create a lazy collection from a factory that returns a fresh iterable for
     * every traversal.
     *
     * @template TFactoryKey of array-key
     * @template TFactoryValue
     *
     * @param \Closure(): iterable<TFactoryKey, TFactoryValue> $factory
     * @return self<TFactoryKey, TFactoryValue>
     */
    public static function fromFactory(\Closure $factory): self
    {
        return new self(
            static function (?RunwireLazyBinding $binding) use ($factory): iterable {
                unset($binding);

                return $factory();
            },
        );
    }

    /**
     * Replay a consumed prefix of at most $maxItems entries, including duplicate keys.
     *
     * @template TSourceKey of array-key
     * @template TSourceValue
     * @param iterable<TSourceKey, TSourceValue> $source
     * @return self<TSourceKey, TSourceValue>
     * @throws \InvalidArgumentException
     */
    public static function fromReplayable(iterable $source, int $maxItems): self
    {
        self::assertItemLimit($maxItems);

        return self::fromReplay($source, $maxItems);
    }

    /**
     * Consume the iterable or factory once. Derived collections share the same traversal.
     *
     * @template TSourceKey of array-key
     * @template TSourceValue
     * @param iterable<TSourceKey, TSourceValue>|(\Closure(): iterable<TSourceKey, TSourceValue>) $source
     * @return self<TSourceKey, TSourceValue>
     */
    public static function fromSinglePass(iterable|\Closure $source): self
    {
        return self::fromFactory(
            /** @return iterable<TSourceKey, TSourceValue> */
            static function () use (&$source): iterable {
                /** @phpstan-var iterable<TSourceKey, TSourceValue>|(\Closure(): iterable<TSourceKey, TSourceValue>)|null $remaining */
                $remaining = $source;
                if ($remaining === null) {
                    throw new LogicException('A single-pass lazy collection can only be traversed once.');
                }

                $source = null;

                return $remaining instanceof \Closure ? $remaining() : $remaining;
            },
        );
    }

    /**
     * @return self<array-key, mixed>
     */
    public static function make(mixed $data = []): self
    {
        if (is_array($data)) {
            return self::from($data);
        }

        if ($data instanceof Traversable) {
            return self::fromTraversable($data);
        }

        if ($data === null) {
            return self::from([]);
        }

        return self::from([$data]);
    }

    /**
     * @return array<TKey, TValue>
     * @throws \LogicException
     * @throws \Infocyph\Runwire\Exception\CancelledException
     * @throws \Throwable
     */
    public function all(): array
    {
        return iterator_to_array($this->cursor(), true);
    }

    /**
     * Count yielded items toward the limit before storing them in an array.
     *
     * @return array<TKey|int, TValue>
     * @throws \Throwable
     */
    public function allBounded(int $maxItems, bool $preserveKeys = true): array
    {
        self::assertItemLimit($maxItems);

        return iterator_to_array($this->boundedCursor($maxItems), $preserveKeys);
    }

    /**
     * @return self<int, array<int|string, TValue>>
     * @throws \InvalidArgumentException
     */
    public function chunkLazy(int $size, bool $preserveKeys = false, bool $rejectDuplicateKeys = false): self
    {
        if ($size < 1) {
            throw new \InvalidArgumentException('Chunk size must be at least 1.');
        }

        return new self(
            fn(?RunwireLazyBinding $binding): Generator => $this->chunkedCursor($binding, $size, $preserveKeys, $rejectDuplicateKeys),
            $this->runwire,
            true,
        );
    }

    /**
     * @return Generator<TKey, TValue>
     * @throws \LogicException
     * @throws \Infocyph\Runwire\Exception\CancelledException
     * @throws \Throwable
     */
    public function cursor(): Generator
    {
        yield from $this->cursorWithBinding($this->runwire);
    }

    /**
     * @param callable(TValue, TKey): bool $callback
     * @return self<TKey, TValue>
     */
    public function filterLazy(callable $callback): self
    {
        return new self(
            function (?RunwireLazyBinding $binding) use ($callback): Generator {
                foreach ($this->cursorWithBinding($binding) as $key => $value) {
                    if ($callback($value, $key)) {
                        yield $key => $value;
                    }
                }
            },
            $this->runwire,
            true,
        );
    }

    /**
     * @return Traversable<TKey, TValue>
     * @throws \LogicException
     * @throws \Infocyph\Runwire\Exception\CancelledException
     * @throws \Throwable
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->cursor();
    }

    /**
     * @template TMapped
     *
     * @param callable(TValue, TKey): TMapped $callback
     * @return self<TKey, TMapped>
     */
    public function mapLazy(callable $callback): self
    {
        return new self(
            function (?RunwireLazyBinding $binding) use ($callback): Generator {
                foreach ($this->cursorWithBinding($binding) as $key => $value) {
                    yield $key => $callback($value, $key);
                }
            },
            $this->runwire,
            true,
        );
    }

    /**
     * @return self<TKey, TValue>
     * @throws \InvalidArgumentException
     */
    public function take(int $limit): self
    {
        if ($limit < 0) {
            throw new \InvalidArgumentException('Take limit must be zero or greater.');
        }

        if ($limit === 0) {
            return new self(
                static function (?RunwireLazyBinding $binding): array {
                    unset($binding);

                    return [];
                },
                $this->runwire,
                true,
            );
        }

        return new self(
            function (?RunwireLazyBinding $binding) use ($limit): Generator {
                $count = 0;
                foreach ($this->cursorWithBinding($binding) as $key => $value) {
                    yield $key => $value;
                    $count++;

                    if ($count >= $limit) {
                        return;
                    }
                }
            },
            $this->runwire,
            true,
        );
    }

    /**
     * @param callable(TValue, TKey): bool $callback
     * @return self<TKey, TValue>
     */
    public function takeUntil(callable $callback): self
    {
        return new self(
            function (?RunwireLazyBinding $binding) use ($callback): Generator {
                foreach ($this->cursorWithBinding($binding) as $key => $value) {
                    if ($callback($value, $key)) {
                        break;
                    }

                    yield $key => $value;
                }
            },
            $this->runwire,
            true,
        );
    }

    /**
     * Bind explicit Runwire runtime/request/scope instances to this collection.
     *
     * @return self<TKey, TValue>
     * @throws \InvalidArgumentException
     * @throws \LogicException
     */
    public function withRunwire(
        RuntimeContext $runtime,
        ?RequestContext $request = null,
        ?CoroutineScope $scope = null,
        int $checkpointEvery = 256,
    ): self {
        return new self(
            $this->factory,
            new RunwireLazyBinding($runtime, $request, $scope, $checkpointEvery),
            $this->factoryChecksRunwire,
        );
    }

    /** @throws \InvalidArgumentException */
    private static function assertItemLimit(int $maxItems): void
    {
        if ($maxItems < 0) {
            throw new InvalidArgumentException('Lazy item limit must be zero or greater.');
        }
    }

    /**
     * Adapt any iterable into a repeatable lazy source without eagerly
     * materializing it. Values already consumed from a one-shot iterator are
     * memoized, while later values are fetched only when a cursor needs them.
     *
     * @template TSourceKey of array-key
     * @template TSourceValue
     *
     * @param iterable<TSourceKey, TSourceValue> $source
     * @return self<TSourceKey, TSourceValue>
     */
    private static function fromReplay(iterable $source, ?int $maxItems): self
    {
        $replay = new LazyReplay($source, $maxItems);

        return self::fromFactory(
            /** @return Generator<TSourceKey, TSourceValue> */
            static fn(): Generator => $replay->cursor(),
        );
    }

    /**
     * Normalize traversable input without forcing eager materialization.
     *
     * @param Traversable<array-key, mixed> $source
     * @return self<array-key, mixed>
     */
    private static function fromTraversable(Traversable $source): self
    {
        return self::fromReplay($source, null);
    }

    /** @param array<array-key, mixed> $source */
    private static function hasReferencedEntries(array $source): bool
    {
        return array_any(array_keys($source), fn($key) => \ReflectionReference::fromArrayElement($source, $key) !== null);
    }

    /**
     * @return Generator<TKey, TValue>
     * @throws \Throwable
     */
    private function boundedCursor(int $remaining): Generator
    {
        foreach ($this->cursor() as $key => $value) {
            if ($remaining-- === 0) {
                throw new LengthException('Lazy materialization exceeds its item limit.');
            }

            yield $key => $value;
        }
    }

    /**
     * @return Generator<int, array<int|string, TValue>>
     * @throws \Throwable
     */
    private function chunkedCursor(?RunwireLazyBinding $binding, int $size, bool $preserveKeys, bool $rejectDuplicateKeys): Generator
    {
        $chunk = [];
        foreach ($this->cursorWithBinding($binding) as $key => $value) {
            $index = $preserveKeys ? $key : count($chunk);
            if ($rejectDuplicateKeys && array_key_exists($index, $chunk)) {
                throw new LogicException('Duplicate lazy chunk key.');
            }

            $chunk[$index] = $value;
            if (count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    /**
     * @return Generator<TKey, TValue>
     * @throws \LogicException
     * @throws \Infocyph\Runwire\Exception\CancelledException
     * @throws \Throwable
     */
    private function cursorWithBinding(?RunwireLazyBinding $binding): Generator
    {
        if ($this->factoryChecksRunwire) {
            $factory = $this->factory;
            yield from $factory($binding);

            return;
        }

        yield from $this->sourceCursorWithBinding($binding);
    }

    /**
     * @return Generator<TKey, TValue>
     * @throws \LogicException
     * @throws \Infocyph\Runwire\Exception\CancelledException
     * @throws \Throwable
     */
    private function sourceCursorWithBinding(?RunwireLazyBinding $binding): Generator
    {
        $binding?->checkpoint();

        $factory = $this->factory;
        $processed = 0;
        foreach ($factory($binding) as $key => $value) {
            yield $key => $value;
            $processed++;

            if (
                $binding !== null
                && ($processed % $binding->checkpointEvery) === 0
            ) {
                $binding->checkpoint();
            }
        }
    }
}
