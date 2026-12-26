<?php

declare(strict_types=1);

use Infocyph\ArrayKit\Collection\LazyCollection;

it('consumes an explicit single-pass factory once and releases its generator on early exit', function () {
    $started = 0;
    $closed = false;
    $source = LazyCollection::fromSinglePass(static function () use (&$started, &$closed): Generator {
        $started++;

        try {
            yield 'a' => null;

            throw new RuntimeException('The source advanced beyond the requested item.');
        } finally {
            $closed = true;
        }
    });

    expect($source->take(0)->all())->toBe([])
        ->and($started)->toBe(0)
        ->and($source->take(1)->all())->toBe(['a' => null])
        ->and($closed)->toBeTrue()
        ->and(fn() => $source->all())->toThrow(LogicException::class, 'only be traversed once');
});

it('replays bounded prefixes and reports overflow at the same position on each traversal', function () {
    $closed = false;
    $source = LazyCollection::fromReplayable((static function () use (&$closed): Generator {
        try {
            yield 'repeated' => 'first';
            yield 'repeated' => 'second';
            yield 'overflow';
        } finally {
            $closed = true;
        }
    })(), 2);

    expect($source->take(2)->allBounded(2, preserveKeys: false))->toBe(['first', 'second'])
        ->and($closed)->toBeFalse()
        ->and(fn() => $source->all())->toThrow(LengthException::class, 'replay exceeds')
        ->and($closed)->toBeTrue()
        ->and($source->take(2)->allBounded(2, preserveKeys: false))->toBe(['first', 'second'])
        ->and(fn() => $source->all())->toThrow(LengthException::class, 'replay exceeds')
        ->and(LazyCollection::fromReplayable(['a' => 1], 1)->all())->toBe(['a' => 1])
        ->and(LazyCollection::fromReplayable([], 0)->all())->toBe([]);
});

it('rejects a concurrent pull without poisoning replay or leaking the source', function () {
    $collection = LazyCollection::from((static function (): Generator {
        Fiber::suspend('source awaiting');
        yield 'resumed';
    })());

    $fiber = new Fiber(static fn(): array => $collection->all());
    expect($fiber->start())->toBe('source awaiting')
        ->and(fn() => $collection->all())->toThrow(LogicException::class, 'another cursor');

    $fiber->resume();
    expect($fiber->getReturn())->toBe(['resumed'])->and($collection->all())->toBe(['resumed']);
});

it('counts duplicate yields toward bounded materialization and can reject chunk collisions', function () {
    $source = LazyCollection::fromFactory(static function (): Generator {
        yield 'key' => null;
        yield 'key' => 2;
        yield 'next' => 3;
    });

    expect($source->chunkLazy(2, preserveKeys: true)->all())->toBe([['key' => 2, 'next' => 3]])
        ->and(fn() => $source->chunkLazy(2, preserveKeys: true, rejectDuplicateKeys: true)->all())
        ->toThrow(LogicException::class, 'Duplicate lazy chunk key')
        ->and(fn() => $source->allBounded(2))->toThrow(LengthException::class, 'materialization exceeds')
        ->and($source->allBounded(3, preserveKeys: false))->toBe([null, 2, 3]);
});

it('supports mapLazy/filterLazy/take/takeUntil/chunkLazy/cursor', function () {
    $lazy = LazyCollection::from([1, 2, 3, 4, 5, 6]);

    $mapped = $lazy
        ->mapLazy(fn(int $value): int => $value * 2)
        ->filterLazy(fn(int $value): bool => $value > 4)
        ->take(3)
        ->all();

    expect($mapped)->toBe([2 => 6, 3 => 8, 4 => 10]);

    $chunks = $lazy->chunkLazy(2)->all();
    expect($chunks)->toBe([[1, 2], [3, 4], [5, 6]]);

    $until = $lazy->takeUntil(fn(int $value): bool => $value === 4)->all();
    expect($until)->toBe([1, 2, 3]);

    $cursor = iterator_to_array($lazy->cursor(), true);
    expect($cursor)->toBe([1, 2, 3, 4, 5, 6]);
});

it('does not advance the source when take(0) is requested', function () {
    $visited = 0;

    $lazy = LazyCollection::from((function () use (&$visited) {
        $visited++;
        yield 1;
        $visited++;
        yield 2;
    })());

    expect($lazy->take(0)->all())->toBe([])
        ->and($visited)->toBe(0);
});

it('keeps traversable input lazy when constructed through make', function () {
    $visited = 0;

    $lazy = LazyCollection::make((function () use (&$visited) {
        $visited++;
        yield 1;
    })());

    expect($visited)->toBe(0)
        ->and($lazy->all())->toBe([1])
        ->and($lazy->all())->toBe([1])
        ->and($visited)->toBe(1);
});

it('can traverse a generator-backed collection more than once', function () {
    $visited = 0;

    $lazy = LazyCollection::from((function () use (&$visited) {
        $visited++;
        yield 'first' => 1;
        $visited++;
        yield 'second' => 2;
    })());

    expect($lazy->take(1)->all())->toBe(['first' => 1])
        ->and($visited)->toBe(1)
        ->and($lazy->all())->toBe(['first' => 1, 'second' => 2])
        ->and($lazy->all())->toBe(['first' => 1, 'second' => 2])
        ->and($visited)->toBe(2);
});

it('creates a new source for every factory-backed traversal', function () {
    $created = 0;

    $lazy = LazyCollection::fromFactory(function () use (&$created): Generator {
        $created++;
        yield 1;
        yield 2;
    });

    expect($lazy->all())->toBe([1, 2])
        ->and($lazy->all())->toBe([1, 2])
        ->and($created)->toBe(2);
});

it('shares source progress and the same terminal failure between interleaved replay cursors', function () {
    $visits = 0;
    $failure = new RuntimeException('interleaved source failure');
    $lazy = LazyCollection::from((function () use (&$visits, $failure): Generator {
        $visits++;
        yield 'first' => 1;
        $visits++;
        yield 'second' => 2;
        $visits++;

        throw $failure;
    })());
    $left = $lazy->cursor();
    $right = $lazy->cursor();
    expect($left->current())->toBe(1)->and($right->current())->toBe(1)->and($visits)->toBe(1);
    $left->next();
    expect($left->current())->toBe(2)->and($visits)->toBe(2);
    $right->next();
    expect($right->current())->toBe(2)->and($visits)->toBe(2);

    foreach ([$left, $right] as $cursor) {
        try {
            $cursor->next();
            \PHPUnit\Framework\Assert::fail('The source failure was lost.');
        } catch (RuntimeException $error) {
            expect($error)->toBe($failure);
        }
    }
    expect($visits)->toBe(3)
        ->and($lazy->take(2)->all())->toBe(['first' => 1, 'second' => 2]);
});
