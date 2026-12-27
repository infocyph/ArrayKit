Dot Notation
============

``Infocyph\ArrayKit\Array\DotNotation`` is the core nested access utility used across ArrayKit.

It supports:

- dot-path reads/writes (``user.profile.name``)
- multi-key reads and bulk set/fill
- wildcard traversal in reads and forget operations
- typed accessors with exceptions
- flatten/expand conversion

Basic Get/Set
-------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = ['user' => ['profile' => ['name' => 'Alice']]];

    $name = DotNotation::get($data, 'user.profile.name'); // Alice
    $missing = DotNotation::get($data, 'user.profile.email', 'n/a'); // n/a

    DotNotation::set($data, 'user.profile.email', 'alice@example.com');

    // Replace entire array (key = null)
    DotNotation::set($data, null, ['fresh' => true]);

Literal Dot Keys (Escaped Paths)
--------------------------------

Use ``\\.`` inside a path segment to target literal key dots:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = ['service.name' => 'ArrayKit'];

    $name = DotNotation::get($data, 'service\\.name'); // ArrayKit
    DotNotation::set($data, 'service\\.env', 'prod');
    DotNotation::forget($data, 'service\\.env');

Plain dotted strings always identify paths. Direct lookup is reserved for keys
without path syntax, so reads and mutations resolve the same location even when
both a literal dotted key and an equivalent nested path exist.

Reading Multiple Keys
---------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [
        'app' => ['name' => 'ArrayKit', 'env' => 'local'],
        'db' => ['host' => 'localhost'],
    ];

    $result = DotNotation::get($data, ['app.name', 'db.host'], 'default');
    // [
    //   'app.name' => 'ArrayKit',
    //   'db.host' => 'localhost',
    // ]

Fill vs Set
-----------

``set()`` writes values normally. ``fill()`` only writes when key is missing.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = ['app' => ['env' => 'prod']];

    DotNotation::set($data, 'app.env', 'local');    // overwrite -> local
    DotNotation::fill($data, 'app.env', 'staging'); // does not overwrite
    DotNotation::fill($data, 'app.debug', true);    // writes

If an intermediate segment is already a scalar, ``fill()`` leaves it unchanged;
it does not replace existing data merely to create a deeper path.

Object properties (including null-valued properties) are treated as existing
when filling:

.. code-block:: php

    <?php
    $data = ['user' => (object) ['middle_name' => null]];
    DotNotation::fill($data, 'user.middle_name', 'X');
    // remains null; existing null property is not considered missing

Bulk Set/Fill
-------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [];

    DotNotation::set($data, [
        'user.name' => 'Alice',
        'user.email' => 'alice@example.com',
    ]);

    DotNotation::fill($data, [
        'user.name' => 'Bob',          // ignored
        'user.role' => 'admin',        // added
    ]);

Existence Checks
----------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = ['user' => ['name' => 'Alice']];

    $has = DotNotation::has($data, 'user.name'); // true
    $hasBoth = DotNotation::has($data, ['user.name', 'user.email']); // false
    $hasAny = DotNotation::hasAny($data, ['x.y', 'user.name']); // true

Forgetting Keys
---------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [
        'users' => [
            ['name' => 'A', 'secret' => 'x'],
            ['name' => 'B', 'secret' => 'y'],
        ],
    ];

    // Remove one nested path
    DotNotation::forget($data, 'users.0.secret');

    // Wildcard remove (all users.*.secret)
    DotNotation::forget($data, 'users.*.secret');

    // Terminal wildcards clear every item at their target
    DotNotation::forget($data, 'users.*');

Forgetting an impossible child path never deletes its scalar parent. For example,
``forget($data, 'a.b')`` leaves ``a`` unchanged when ``a`` is scalar.

Wildcards and Special Segments in get()
---------------------------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [
        'users' => [
            ['name' => 'Alice'],
            ['name' => 'Bob'],
        ],
    ];

    $names = DotNotation::get($data, 'users.*.name'); // ['Alice', 'Bob']
    $first = DotNotation::get($data, 'users.{first}.name'); // Alice
    $last = DotNotation::get($data, 'users.{last}.name');   // Bob

Wildcard and Path Utilities
---------------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [
        'users' => [
            ['name' => 'Alice', 'email' => 'a@example.com'],
            ['name' => 'Bob', 'email' => 'b@example.com'],
        ],
    ];

    $hasWildcard = DotNotation::hasWildcard('users.*.email'); // true
    $allPaths = DotNotation::paths($data); // ['users.0.name', ...]
    $matched = DotNotation::matches($data, 'users.*.email'); // true

    DotNotation::rename($data, 'users.0.name', 'users.0.full_name');
    DotNotation::move($data, 'users.1.email', 'contacts.secondary');

Safe Traversal Limits
---------------------

Use ``getSafe()`` when path traversal depth or node count must be bounded.
Pass ``allowObjects: false`` for array-only traversal. Objects reached before
the end of a path resolve as missing in this mode. Leaf objects can still be
returned as values. ArrayKit does not call object getters or ``all()`` while
traversing in array-only mode.

.. code-block:: php

    <?php
    $value = DotNotation::getSafe($data, 'users.*.email', 'missing', maxDepth: 8, maxNodes: 50000);

Compile a path when the same array-only lookup is used repeatedly. The reader
preserves literal escapes and present ``null`` values. It throws when its
visited-node budget is exceeded.

.. code-block:: php

    $readEmails = DotNotation::compile('users.*.email', maxNodes: 500);
    $emails = $readEmails($data, 'missing');

``setSafe()`` checks every selected branch before writing. It rejects object
traversal and referenced slots. Both guarded entry points cap path length at
4096 bytes and accept an explicit segment depth and node budget.

.. code-block:: php

    DotNotation::setSafe($data, 'users.*.status', 'verified', maxNodes: 500);

Flatten and Expand
------------------

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $flat = DotNotation::flatten([
        'user' => ['name' => 'Alice', 'email' => 'alice@example.com'],
    ]);
    // [
    //   'user.name' => 'Alice',
    //   'user.email' => 'alice@example.com',
    // ]

    $expanded = DotNotation::expand($flat);

Typed Accessors
---------------

Typed helpers enforce value type and throw ``InvalidArgumentException`` on mismatch.

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $cfg = [
        'app' => ['name' => 'ArrayKit', 'debug' => true],
        'port' => 8080,
        'ratio' => 0.75,
    ];

    $name = DotNotation::string($cfg, 'app.name');
    $debug = DotNotation::boolean($cfg, 'app.debug');
    $port = DotNotation::integer($cfg, 'port');
    $ratio = DotNotation::float($cfg, 'ratio');

ArrayAccess-style Helpers
-------------------------

``DotNotation`` also exposes static ``offset*`` methods:

.. code-block:: php

    <?php
    use Infocyph\ArrayKit\Array\DotNotation;

    $data = [];
    DotNotation::offsetSet($data, 'a.b', 1);
    $exists = DotNotation::offsetExists($data, 'a.b'); // true
    $value = DotNotation::offsetGet($data, 'a.b');     // 1
    DotNotation::offsetUnset($data, 'a.b');

Behavior Notes
--------------

- ``get($array, null)`` returns the full array.
- Existing keys with ``null`` values return ``null`` (not the default).
- Existing object properties with ``null`` values are also treated as present.
- Missing integer keys return the provided default.
- Plain dotted strings are paths; escape a dot (``foo\\.bar``) to address a
  literal dotted key.
- ``get()``, ``set()``, ``fill()``, ``forget()``, ``rename()``, and ``move()``
  share that path-resolution rule.
- ``flatten()`` and ``paths()`` escape literal dots, backslashes, wildcards, and
  ``{first}``/``{last}`` selectors, so ``expand(flatten($data))`` round-trips
  those keys.
- Object writes support ``stdClass`` additions, existing public writable
  properties, and magic ``__set`` handlers. Missing ordinary properties and
  inaccessible or readonly properties fail with ``InvalidArgumentException``.
- ``rename()`` and ``move()`` stage array changes before committing source
  removal. A destination-write failure retains the original array source.
  Magic setters and other application-owned object methods can have external
  side effects and are not transactionally rolled back.
- Defaults may be plain values or ``Closure`` instances. Closures are evaluated
  only when path resolution fails; other callable values are returned unchanged.
- Wildcard traversal in ``get`` returns arrays of matched results.
- ``set`` supports wildcards at any path depth, including multiple wildcards.
- ``forget`` supports wildcard and nested removal across arrays.
- Compiled paths are kept in a bounded cache, and traversal advances a segment
  cursor without copying the remaining path on each step.
