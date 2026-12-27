<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Collection;

use Generator;
use LengthException;
use LogicException;
use Throwable;

/**
 * @internal
 * @template TKey of array-key
 * @template TValue
 */
final class LazyReplay
{
    /** @var list<array{TKey, TValue}> */
    private array $cache = [];

    private bool $exhausted = false;

    private ?Throwable $failure = null;

    private bool $reading = false;

    /** @var iterable<TKey, TValue>|null */
    private ?iterable $source;

    /** @var Generator<TKey, TValue>|null */
    private ?Generator $sourceCursor = null;

    /** @param iterable<TKey, TValue> $source */
    public function __construct(iterable $source, private readonly ?int $maxItems)
    {
        $this->source = $source;
    }

    /**
     * @return Generator<TKey, TValue>
     * @throws \Throwable
     */
    public function cursor(): Generator
    {
        for ($position = 0; ; $position++) {
            $entry = $this->cache[$position] ?? $this->pull();
            if ($entry === null) {
                return;
            }

            yield $entry[0] => $entry[1];
        }
    }

    /**
     * @template TSourceKey of array-key
     * @template TSourceValue
     * @param iterable<TSourceKey, TSourceValue> $source
     * @return Generator<TSourceKey, TSourceValue>
     */
    private static function iterate(iterable $source): Generator
    {
        yield from $source;
    }

    /**
     * @return array{TKey, TValue}|null
     * @throws \Throwable
     */
    private function pull(): ?array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($this->exhausted) {
            return null;
        }

        if ($this->reading) {
            throw new LogicException('Cannot advance a lazy replay source while another cursor is advancing it.');
        }

        $this->reading = true;

        try {
            return $this->readNext();
        } catch (Throwable $failure) {
            $this->failure = $failure;
            $this->sourceCursor = null;

            throw $failure;
        } finally {
            $this->reading = false;
        }
    }

    /**
     * @return array{TKey, TValue}|null
     * @throws \LengthException
     */
    private function readNext(): ?array
    {
        $cursor = $this->sourceCursor;
        if ($cursor === null) {
            $cursor = $this->sourceCursor = self::iterate($this->source ?? []);
            $this->source = null;
        } else {
            $cursor->next();
        }

        if (!$cursor->valid()) {
            $this->exhausted = true;
            $this->sourceCursor = null;

            return null;
        }

        if ($this->maxItems !== null && count($this->cache) >= $this->maxItems) {
            throw new LengthException('Lazy replay exceeds its item limit.');
        }

        /** @var TValue $value */
        $value = $cursor->current();

        return $this->cache[] = [$cursor->key(), $value];
    }
}
