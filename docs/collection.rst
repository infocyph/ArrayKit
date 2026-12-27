Collections
===========

ArrayKit collections provide an object-oriented array wrapper with:

- dot-notation read/write
- full ``ArrayAccess`` + ``IteratorAggregate`` + ``Countable`` behavior
- a chainable pipeline of transformation methods
- optional get/set hooks via ``HookedCollection``

Available classes:

- ``Infocyph\ArrayKit\Collection\Collection``
- ``Infocyph\ArrayKit\Collection\HookedCollection``
- ``Infocyph\ArrayKit\Collection\Pipeline``
- ``Infocyph\ArrayKit\Collection\LazyCollection``

Choose the lowest-cost surface that fits the job: direct ``ArraySingle`` /
``ArrayMulti`` static calls for hot loops, ``Collection`` or ``Pipeline`` for a
convenient mutable chain, and ``LazyCollection`` for streaming or very large
iterables where intermediate materialization should be avoided.

Creating Collections
--------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;
    use function Infocyph\ArrayKit\collect;

    // Constructor
    $c1 = new Collection(['a' => 1, 'b' => 2]);

    // Static factories (accept array-able values)
    $c2 = Collection::make(['x' => 10]);
    $c3 = Collection::from(['y' => 20]);

    // Namespaced helper (autoloaded by default)
    $c4 = collect(['z' => 30]);

Reading and Writing
-------------------

``Collection`` supports direct array access, dot notation, and helper methods.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $c = new Collection([
        'user' => ['name' => 'Alice'],
        'active' => true,
    ]);

    // Dot notation get/set
    $name = $c->get('user.name');             // Alice
    $c->set('user.email', 'alice@example.com');

    // ArrayAccess with dot notation
    $email = $c['user.email'];                // alice@example.com
    $c['user.role'] = 'admin';

    // Multi-key fetch
    $subset = $c->get(['user.name', 'user.role']);

    // Existence checks
    $hasName = $c->has('user.name');          // true
    $hasAny = $c->hasAny(['x', 'user.role']); // true

    // Append with null offset
    $c[] = 'tail-value';

    // Remove key
    unset($c['user.role']);

Collection Utility Methods
--------------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $c = new Collection(['a' => 1, 'b' => 2]);

    $all = $c->all();            // full array
    $items = $c->items();        // alias of all()
    $keys = $c->keys();          // ['a', 'b']
    $array = $c->toArray();      // array output
    $json = $c->toJson();        // JSON string
    $count = $c->count();        // 2
    $empty = $c->isEmpty();      // false

    $c->merge(['c' => 3]);       // now a,b,c
    $c->clear();                 // now empty

    // Immutable-style snapshots
    $copy = $c->copy();
    $immutable = $c->immutable();

Iteration and Interfaces
------------------------

``Collection`` is directly iterable.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $c = new Collection(['a' => 1, 'b' => 2]);

    foreach ($c as $key => $value) {
        // $key, $value
    }

    // Supports json_encode() through JsonSerializable
    $json = json_encode($c);

HookedCollection
----------------

``HookedCollection`` extends ``Collection`` and adds per-key hooks.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\HookedCollection;

    $c = new HookedCollection(['name' => 'alice', 'user' => ['city' => 'dhaka']]);

    // Run callback(s) when reading key
    $c->onGet('name', fn ($v) => strtoupper((string) $v));

    // Run callback(s) when setting key
    $c->onSet('role', fn ($v) => "Role: $v");

    // Dot-notation hooks are supported
    $c->onGet('user.city', fn ($v) => ucfirst((string) $v));

    // Copies keep registered hooks but have isolated data and pipeline state
    $copy = $c->copy();

    echo $c['name'];      // ALICE
    $c['role'] = 'admin';
    echo $c['role'];      // Role: admin
    echo $c['user.city']; // Dhaka

Pipeline Basics
---------------

Every transformation method is exposed through ``Pipeline``.
You can start it either with ``process()`` or directly by calling pipeline methods on collection (via ``__call``).
Pipeline methods mutate the current collection instance and return that same instance for chaining.
Use ``copy()`` or ``immutable()`` before chaining when you need functional-style non-mutating behavior.
You can also force immutable-style pipeline entry using ``immutableProcess()`` / ``pipeImmutable()``.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $c = Collection::make([1, 2, 3, 4, 5]);

    // Dynamic passthrough to pipeline:
    $result = $c->filter(fn ($v) => $v > 2)
        ->map(fn ($v) => $v * 10)
        ->all();

    // Explicit pipeline:
    $sum = $c->process()->sum();

Pipeline Methods by Category
----------------------------

Selection and filtering:

- ``only()``, ``except()``
- ``filter()``, ``reject()``
- ``where()``, ``whereCallback()``
- ``whereIn()``, ``whereNotIn()``, ``whereNull()``, ``whereNotNull()``
- ``between()``, ``whereBetween()``
- ``whereLike()``, ``whereStartsWith()``, ``whereEndsWith()``, ``whereContains()``
- ``firstWhere()``
- ``firstWhereIn()``

Slicing and positional:

- ``slice()``, ``skip()``, ``skipWhile()``, ``skipUntil()``
- ``nth()``, ``paginate()``, ``chunk()``

Structure and reshape:

- ``flatten()``, ``flattenByKey()``, ``collapse()``
- ``groupBy()``, ``keyBy()``, ``indexBy()``, ``pluck()``, ``transpose()``
- ``mapWithKeys()``, ``values()``, ``rekey()``

Ordering and uniqueness:

- ``sortBy()``, ``sortRecursive()``, ``shuffle()``
- ``sortByMany()``
- ``unique()``, ``duplicates()``, ``uniqueBy()``, ``duplicatesBy()``, ``partition()``
- ``intersect()``, ``diff()``, ``symmetricDiff()``, ``same()``

Terminal methods (end chain with scalar/array/bool):

- ``sum()``, ``min()``, ``max()``, ``first()``, ``last()``, ``reduce()``
- ``any()``, ``countBy()``, ``median()``, ``mode()``, ``minBy()``, ``maxBy()``, ``isMultiDimensional()``

Flow-control helpers:

- ``tap()``, ``pipe()``, ``when()``, ``unless()``
- ``mergeRecursiveDistinct()``, ``replaceRecursive()``, ``overlay()``

Detailed Pipeline Examples
--------------------------

Filtering and set-style operations:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $users = Collection::make([
        ['id' => 1, 'name' => 'Alice', 'role' => 'admin', 'age' => 30],
        ['id' => 2, 'name' => 'Bob', 'role' => 'editor', 'age' => 21],
        ['id' => 3, 'name' => 'Cara', 'role' => null, 'age' => 25],
    ]);

    $admins = $users->where('role', 'admin')->all();
    $notNullRole = $users->whereNotNull('role')->all();
    $adultEditors = $users->where('age', '>=', 21)->whereIn('role', ['editor'])->all();

Slicing and paging:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $list = Collection::make([10, 20, 30, 40, 50, 60]);

    $page1 = $list->paginate(1, 2)->all();         // first 2 items
    $everySecond = $list->nth(2)->all();
    $skipped = $list->skip(3)->all();
    $until40 = $list->skipUntil(fn ($v) => $v === 40)->all();

Grouping and reshaping:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $rows = Collection::make([
        ['team' => 'A', 'score' => 10],
        ['team' => 'B', 'score' => 20],
        ['team' => 'A', 'score' => 30],
    ]);

    $grouped = $rows->groupBy('team')->all();
    $scores = $rows->pluck('score')->all();         // [10, 20, 30]
    $sorted = $rows->sortBy('score', desc: true)->all();
    $sortedMany = $rows->sortByMany([
        ['team', 'asc'],
        ['score', 'desc'],
    ])->all();

LazyCollection
--------------

Use ``LazyCollection`` for generator-backed transformations over large iterables.
Array sources without top-level PHP references are replayed directly without
allocating a per-entry replay memo. Reference-bearing arrays use the same
consumed-value memo as one-shot iterators: unread references remain live, while
values already consumed are replayed. One-shot iterators and generators replay values already
read without eagerly materializing the remaining source; their replay cache grows
with the portion consumed. Use ``fromFactory()`` for long-lived or unbounded
renewable sources when each traversal can create a fresh iterable.

``fromSinglePass()`` accepts an iterable or a lazy factory. The first cursor
to start consumes the source. Derived collections share that traversal, and
a second traversal raises ``LogicException``. Short-circuiting releases the
source when its cursor is closed. A generator or cursor still held by the
caller retains its PHP lifetime. ``take(0)`` starts no traversal.

``fromReplayable($source, maxItems: ...)`` preserves repeatability with an
item limit, including yields with duplicate keys. Asking for the first item
beyond the bound raises ``LengthException`` and keeps the cached prefix
available to new cursors. The bound counts retained entries. Values can carry
their own memory and may reference caller-owned objects.

Use ``allBounded($maxItems)`` to limit materialization by yielded entries.
It raises ``LengthException`` before adding an entry beyond the limit. Both
``all()`` and ``allBounded()`` preserve keys by default, so later values replace
earlier values under the same key. ``allBounded(..., preserveKeys: false)``
collects every yield into a list. ``chunkLazy(..., preserveKeys: true)`` keeps
the existing distinct-key chunk size. Pass ``rejectDuplicateKeys: true`` to
raise ``LogicException`` on a repeated key within a chunk.

Use ``foreach`` for streaming reductions and stop the loop as soon as a result
is known. ``iterator_count($rows->cursor())`` counts yields, including repeated
keys. For a first match, apply ``filterLazy()`` and ``take(1)``. These operations
start a traversal and follow the collection's source mode. For one-level
flattening of caller-managed sources, return a generator that uses
``yield from`` inside ``fromFactory()``.

For concatenation, ``yield from`` each source in order. For a positional zip
that stops at the shortest source, attach its iterators to
``MultipleIterator(MultipleIterator::MIT_NEED_ALL)``. A generator can
rekey entries by yielding ``$newKey => $value``. For rolling windows, keep a
``SplQueue`` capped at the window size. For consecutive groups or
deduplication, specify both equality and a cap on retained values.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\ArrayKit;
    use Infocyph\ArrayKit\Collection\LazyCollection;

    $result = ArrayKit::lazyCollection(range(1, 1000))
        ->filterLazy(fn ($v) => $v % 2 === 0)
        ->mapLazy(fn ($v) => $v * 10)
        ->take(5)
        ->all();

    // [20, 40, 60, 80, 100]

    $events = LazyCollection::from((function (): Generator {
        yield 'created';
        yield 'updated';
    })());

    $events->all(); // ['created', 'updated']
    $events->all(); // ['created', 'updated']

    $fresh = LazyCollection::fromFactory(function (): Generator {
        yield from fetchEvents();
    });

Optional Runwire Binding
------------------------

Runwire is optional. ArrayKit 5.5 targets Runwire ``^5.0`` for integration
development. Ordinary ``LazyCollection`` use works without Runwire. When
a host already owns a compatible Runwire runtime, pass its existing context
instances to ``withRunwire()``.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\LazyCollection;
    use Infocyph\Runwire\RequestContext;
    use Infocyph\Runwire\RuntimeContext;

    /** @var RuntimeContext $runtime */
    /** @var RequestContext $request */

    $rows = LazyCollection::from($cursor)
        ->withRunwire(
            $runtime,
            request: $request,
            checkpointEvery: 256,
        )
        ->filterLazy(fn (array $row): bool => $row['active'])
        ->mapLazy(fn (array $row): int => $row['id'])
        ->all();

An active ``CoroutineScope`` may also be passed. ArrayKit calls
``yieldNow()`` only when that scope is present **and** the supplied runtime
advertises Runwire coroutine capability. Request and scope cancellation are
checked before source consumption and periodically before source advancement.
Derived lazy operations forward the same binding through upstream work, so
filtered-out rows are covered too.

``checkpointEvery`` is an item-consumption interval from 1 through 1,000,000.
A completed request or a request belonging to another ``RuntimeContext`` is
rejected at the binding boundary. Completion after binding is checked again
before consumption and at checkpoints, including after cooperative resumption.
Cancellation, expired deadlines, a closed
active scope, source errors, and callback errors remain terminal exceptions.

ArrayKit never creates or drives a Runwire runtime/event loop, completes a
request, closes a scope, or stores these bindings globally. Missing coroutine
capability disables cooperative yielding; a public, read-only task-local lookup
checks the scope's lifecycle without creating work or modifying task-local state.
Synchronous traversal and applicable
cancellation checks remain available. ``take(0)`` stays fully lazy.

An intermediary library should forward the exact host-owned instances instead
of reconstructing runtime metadata.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\LazyCollection;
    use Infocyph\Runwire\Coroutine\CoroutineScope;
    use Infocyph\Runwire\RequestContext;
    use Infocyph\Runwire\RuntimeContext;

    function forwardLazyRuntime(
        LazyCollection $rows,
        RuntimeContext $runtime,
        ?RequestContext $request = null,
        ?CoroutineScope $scope = null,
    ): LazyCollection {
        return $rows->withRunwire($runtime, $request, $scope);
    }


Terminal calculations:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Collection\Collection;

    $numbers = Collection::make([1, 2, 3, 4, 5]);

    $sum = $numbers->process()->sum();              // 15
    $median = $numbers->process()->median();        // 3
    $mode = $numbers->process()->mode();            // [1,2,3,4,5] (all equal freq)
    $hasEven = $numbers->process()->any(fn ($v) => $v % 2 === 0); // true

Behavior Notes
--------------

- Most pipeline methods return the underlying ``Collection`` for chaining.
- Collection iteration is provided by ``IteratorAggregate``; manual internal
  pointer methods are intentionally not part of the API.
- Terminal methods return scalar/array/bool and stop the chain.
- Dot-notation works in collection accessors and in ``HookedCollection`` get/set overrides.
- ``merge()`` follows PHP ``array_merge`` semantics (string-key overwrite, numeric append/reindex).
- ``paginate()`` throws ``InvalidArgumentException`` when ``page < 1`` or ``perPage < 1``.
- ``flatten(0)`` keeps top-level values unchanged; ``flatten(1)`` flattens one level.
- ``sum()`` and numeric min/max flows ignore non-numeric values.
- ``HookedCollection::copy()`` preserves hooks while isolating collection data
  and cached pipeline state.
- ``duplicates()`` is loose by default and accepts ``true`` for strict comparison.
