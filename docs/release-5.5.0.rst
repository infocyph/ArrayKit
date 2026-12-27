ArrayKit 5.5.0
==============

Highlights
----------

- Lazy collections offer explicit single-pass, bounded replay and bounded
  materialization modes. Key-preserving chunks can reject duplicate keys.
- Compile a dot path once for repeated bounded reads. Use
  ``DotNotation::setSafe()`` to check wildcard writes before mutating arrays.
- Reuse nested configuration validation through ``ArrayShape::compile()``.
  Limit retained snapshots with ``snapshotBounded()`` and release them with
  ``forgetSnapshot()``.
- ``hydrateStrict()`` accepts in-range decimal integer strings for integer
  fields and requires declared public writable properties without hooks.

Compatibility and Upgrade
-------------------------

ArrayKit requires PHP ``^8.4``. The PHP minimum is 8.4 and PHP 9 is outside
the supported range. Runwire 5.0 is the development and integration target.
Runwire remains optional for consumers. The packaged binding is exercised
with Runwire 4.0.1, 4.2 and 5.0, using contexts supplied by the host.

Dotenv input and variable expansion have limits on size, depth and work.
Compiled configuration export has traversal and output limits. A partial cache
warm-up aborts publication if a retained namespace file is unreadable or
invalid. If warm-up fails on an existing cache, rebuild the affected namespace
from a trusted source. See :doc:`migration`, :doc:`config` and
:doc:`lazy-config`.

Verification
------------

The release checks cover PHP 8.4–8.6, standalone Composer installation,
optional Runwire consumers, a DBLayer SQLite workload and two 300-second
worker soaks. The interleaved benchmark compares the candidate with 5.4.0
and includes an identical-baseline control. See the `PR checks
<https://github.com/infocyph/ArrayKit/pull/40/checks>`_ for candidate evidence.

The optimized source candidate passed both five-minute worker soaks under
the 16 MiB RSS growth budget, with 0.051 MiB for release acceptance and
0.035 MiB for the exact Runwire 5.0 lane. Its identical 5.4.0 controls
varied by up to 21.8% in successful throughput. The strict 2% regression
gate requires a stable runner. See the `optimized source run
<https://github.com/infocyph/ArrayKit/actions/runs/52051120882>`_ for the
raw results and worker reports.

On a verified stable runner, ``ARRAYKIT_BENCHMARK_STABLE=1 composer
benchmark:representative`` samples the pinned baseline, control and candidate.
Use ``composer ic:benchmark:compare`` with ``--stable-environment --max-regression=2``
to compare the baseline and control in both directions, then compare the
baseline with the candidate.
