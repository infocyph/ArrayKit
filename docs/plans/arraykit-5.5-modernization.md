# ArrayKit 5.5 — master feature, security and resource-efficiency plan

**Status:** In development. ArrayKit 5.5 is the additive release target, with Runwire 5.0 as the primary optional integration target. Reassess compatibility at P00/P01 and whenever public behavior changes. Any breaking ArrayKit change requires an explicit release decision.

**Scope:** ArrayKit on `feature/arraykit-5.5`, based on `77e3223fb496d1f1f00c0b61e95ed14e47869efc` (`main` at the 5.4.0 tag on 2026-11-27). Use `vendor/infocyph/phpforge/resources/engineering-principles.md` and the installed PHPForge agent notes. This review used PHPForge revision `c04e4e6134d4365198a79e69d64557754dce5e1f`. Record the active rule revision at implementation and recheck applicable rulings when resuming work.

## 1. Objective and mandatory constraints

Keep ArrayKit a small, secure, standalone PHP data and configuration toolkit. Prefer the smallest production implementation that preserves correctness, public contracts and the measured performance budgets. Use existing public APIs and native PHP where they meet the contract. Add code for a verified defect, a required compatibility boundary or a capability that current primitives cannot provide cleanly.

- Correctness, security, explicit contracts and operational stability first; maximize measured sustained successful RPM within resource budgets. When throughput is equivalent, prefer lower CPU, heap/RSS, I/O, allocations, retained state and complexity (CORE/PERF/MEM). No security or integrity shortcuts for speed. Optimize algorithms and data movement before syntax.
- Limit Composer changes to the existing PHP constraint edit (`>=8.4` to `^8.4`), the planned Runwire development constraint (`^4.0.1` to `^5.0`), and the corresponding Runwire suggestion text. `^8.4` preserves the 8.4 floor and excludes PHP 9. Record that range in the 5.5 upgrade notes. Keep all other package and extension declarations fixed, including the optional ICU suggestion. ArrayKit's production install remains free of third-party packages. Verify the allowed manifest deltas and resolved versions in CI. Use isolated manifests for comparisons and optional consumer checks.
- PHP 8.4 minimum, qualification on 8.4/8.5/8.6 with existing extension/runtime matrix; modern PHP native primitives and PSR boundaries only where appropriate. Optional ICU and Runwire integration remain optional; no mandatory runtime adapter or lifecycle takeover.
- Minimize production source size against the 368,344-byte 5.4.0 baseline. Prefer net reductions where behavior stays equivalent. Track production bytes and loaded files/classes with each implementation batch and account for required growth. Count production implementation regardless of placement. Preserve necessary checks, documentation, tests and public contracts. Source readability and measured runtime budgets still apply.
- Consolidate before expanding: one implementation per semantic operation, share eager/lazy primitives only where their contracts truly match. No new collection hierarchy, generic pipeline VM, general expression language or speculative abstraction. No per-item reflection, unnecessary callback dispatch, copying, object graphs, magic methods or hidden materialization. Keep native array fast paths and explicit streaming.
- No framework coupling; no full serializer/validation framework, HTTP utilities, date/string toolkit, YAML/XML parser, DI container (InterMix), cache backend (CacheLayer), async runtime (Runwire), ORM/persistence, mandatory native extension or convenience-alias explosion. Existing hooks, facade, namespaced helpers, DTO, config and collection contracts retained unless an explicitly approved major release changes them.
- ArrayKit only. DBLayer and other downstream libraries can be compatibility/host workload references; no source changes in other repositories, no dependency bumps there. Preserve DBLayer ^5.4 compatibility for an additive 5.5 release. Existing DBLayer lazyCollection uses fromFactory; do not claim it uses unbounded replay.
- Hosted GitHub Actions only for execution and qualification; ubuntu-latest where supported; concurrency cancel-in-progress, no redundant triggers for same workload. Keep required QA, static analysis, security, native runtime/optional integration and docs checks. Defer nonessential extended workloads only with explicit tracker status; run representative measurements for hot-path changes and all required release evidence before readiness. Never weaken detectors, scopes, thresholds, tests or introduce baselines/suppressions to hide failures.
- Rolling batches: one coherent batch per commit including updated tracker, no unrelated cleanup, fix valid findings at root cause. Batch broad source review by cohesive boundaries (38 production PHP files total at baseline, so no artificial 50-file minimum). Continue independent batches where feasible; track exact revisions and CI, avoid repeating completed work. Do not auto-merge or publish.

## 2. Pinned baseline and evidence

| Measure | Baseline |
| --- | --- |
| Main commit | 77e3223fb496d1f1f00c0b61e95ed14e47869efc |
| Published release | 5.4.0 |
| Production source | 368,344 bytes; 38 PHP files |
| 5.5 candidate source | 370,724 bytes across 39 PHP files. The consolidation removed about 3.2 KB from the earlier candidate. The candidate adds 2,380 bytes to 5.4.0. |
| Tracked file contents | 906,964 bytes |
| Array/dot subsystem | 176,025 bytes |
| Config/environment subsystem | 100,376 bytes |
| Collection subsystem | 60,340 bytes |
| DTO subsystem | 15,769 bytes |
| Other facade, hooks, functions | 15,834 bytes |
| Composer baseline | `98ab303f040858a991f6c82682daea1decdafe4a` with PHP `>=8.4` and Runwire `^4.0.1` in `require-dev` |
| Runwire upgrade reference | Tag `5.0` at `4656d6263f4690e70301add8de3efe26b599ed37`, matching Composer's installed version and reference after the upgrade from `4.2`. |

Comparative source snapshots (not installed size, parity or speed): Illuminate Collections 13.x at 8851ce8cda976429e4a1c3571c166d8bdaacdd5d = 235,763 PHP bytes (11 files); Doctrine Collections at 3bfc8db0cde488306bad2619b09fcf5f6f9994c9 = 51,782 PHP bytes (14 files). ArrayKit array/dot + collection = 236,365 bytes. References: [Illuminate Collections](https://github.com/illuminate/collections), [Doctrine Collections](https://github.com/doctrine/collections), [Nette Utils](https://github.com/nette/utils), [loophp/collection](https://github.com/loophp/collection), [Symfony Config](https://github.com/symfony/config), [PropertyAccess](https://github.com/symfony/property-access), [OptionsResolver](https://github.com/symfony/options-resolver), [Serializer](https://github.com/symfony/serializer), [Dotenv](https://github.com/symfony/dotenv), [phpdotenv](https://github.com/vlucas/phpdotenv). Use native PHP arrays/generators as minimum-overhead baseline; do not copy code without license review or add comparator dependencies to ArrayKit.

5.4.0 release docs report passing PHPStan, Psalm, two dependency-resolution QA matrices, result-contract checks, docs, exact Runwire integration and two 300-second worker soaks within 16 MiB growth. The historical 5.3.1 comparison generated benchmark documents in [run 51961119547](https://github.com/infocyph/ArrayKit/actions/runs/51961119547). The representative harness now compares against 5.4.0. Strict 2% performance qualification remains pending on the available hosted runner.

### Runwire 5.0 upgrade (P00)

1. Verify Composer resolution of `^5.0` and exact `5.0` from a clean CI checkout. Record the resolved version and source reference using Composer metadata. Runwire 5.0 requires PHP `^8.4`, `ext-filter` and a 64-bit build. The 64-bit requirement applies where Runwire is installed. See the [Runwire 5.0 migration guide](https://github.com/infocyph/Runwire/blob/4656d6263f4690e70301add8de3efe26b599ed37/docs/upgrade-5.0.rst).
2. Review `LazyCollection::withRunwire()` and `RunwireLazyBinding` against the tagged APIs for `RuntimeContext`, `RequestContext`, `CoroutineScope`, task-local ownership checks, cancellation tokens and coroutine capability. Keep named arguments, chaining and rebinding behavior compatible. Preserve request and scope cancellation, deadline propagation, active-task checks and capability-gated yielding. The host supplies the contexts and owns the event loop, workers, request completion and resource lifecycle. Update the binding only where the verified contract requires it.
3. Update the exact-version job in `.github/workflows/security-standards.yml` to test `5.0` on PHP 8.4/8.5/8.6, including the job and artifact labels. Keep the resolved development graph in the normal and prefer-lowest QA lanes. Reuse the lazy-binding, regression and release acceptance suites and the worker soak. Add focused cases only for uncovered migration risks. Check unbound and cancellation-only operation, cancelled or completed contexts, foreign runtime/task rejection, and resource cleanup on exception or early exit. Retain the 300-second and 16 MiB soak budgets.
4. Prove standalone operation in an isolated production consumer without Runwire. Exercise the same public binding in separate consumers with exact 5.0 and the previously qualified 4.x floor (`4.0.1`), and check the resolved 4.x host version when it differs. The development minimum moves to 5.0. A decision to end 4.x host compatibility requires evidence and an explicit release decision. Update the README, installation, collection and migration documentation for the versions actually qualified. Preserve the 5.4 release record.
5. Establish the 5.4.0 and upgrade measurements before broader hot-path work. Compare unbound and bound workloads independently. Use matching dependency graphs for ArrayKit A/B and hold the ArrayKit source constant when isolating the Runwire version change. If either side cannot run with the same runtime graph, record those results as qualification for each version and keep the matched comparison pending.

### Concrete source findings to verify first

- LAZ01/02/03/16: LazyCollection::from() uses replayableFactory for non-array or top-level referenced array inputs, retaining consumed entries and terminal failure for repeatability. Intentional documented behavior, not an accidental leak. Renewable fromFactory already avoids replay memo; preserve it. Add explicit single-pass mode with resource release and explicit bounded replay as additive contracts. Existing repeatability cannot be removed in 5.5. Do not claim O(1) for arbitrary source, callback, uniqueness, global grouping/sorting or memoized replay.
- LAZ04: chunkLazy(preserveKeys: true) counts distinct array keys, so duplicate yielded keys may overwrite prior entries and alter chunk boundaries. Test and specify collision and yielded-item counting; select compatible fix or explicit new policy; no silent loss.
- DTO01/02/03: DTOTrait public-property checks and coercion use ReflectionProperty; numeric-to-int casts may truncate/overflow. Audit exact supported conversion and mutation contract; strict mode should reject loss and unsafe conversions. Preserve legacy behavior where necessary until approved breaking decision; never add permissive hydration for untrusted input.
- ENV01–04: EnvValueResolver detects cycles but audit acyclic chains and expansion amplification; bound input, intermediate/final bytes, recursion, variable count and work, not only final length. Validate before allocating unbounded strings.
- CFG: ArrayShape currently handles simple scalar types and nested list expressions. Reuse/extend this compact assertion core; compile optional reusable structural descriptors off hot read path, no general validation/serialization engine. Existing config immutable generations, flat leaf index, snapshots, typed getters, layering and resilient cache behavior already exist.
- COL: BaseCollectionTrait dispatches through process()/Pipeline and caches pipeline reference; audit real allocation, copying, mutation and retained graph cost. Do not assume all forwarding is waste. Preserve existing public surface and semantics until evidence and explicit contract approval.

Source references: src/Collection/LazyCollection.php, src/Collection/Concerns/BaseCollectionTrait.php, src/Collection/Pipeline.php, src/DTO/Concerns/DTOTrait.php, src/Array/ArrayShape.php, src/Config/Support/EnvValueResolver.php, docs/lifecycle.rst, docs/release-5.4.0.rst, docs/config-layering.rst.

## 3. Phase tracker

Phase IDs P00–P12 differ from priority P0/P1/P2. Fix confirmed safety findings as soon as they affect an active batch. Establish baseline and architecture before substantial expansion. Verify each candidate against source and record its disposition and evidence. Reuse features already present.

| Phase | Scope and exit criteria | State |
| --- | --- | --- |
| P00 | Pin baseline and public contracts, review tooling and allowed Composer deltas, qualify the Runwire 5.0 upgrade, and establish resource budgets and benchmark variance | Runwire upgrade, packaged consumers and hosted 8.4/8.5/8.6 qualification passed on the resource-boundary batch. Strict benchmark qualification pending. |
| P01 | Full production source, tests/config/docs audit; apply all rule families and map actual defects/overlaps to IDs | Pending |
| P02 | Code reduction, shared algorithms, Collection/Pipeline consolidation and justified public API review; no incompatible removals in 5.5 | Removed internal array and dot-path forwarding, unused traversal branches and duplicate environment lookup. Preserve the documented Pipeline entry points and fallback behavior. |
| P03 | Resource and hot-path optimization, OPT01–20; measured native alternatives and equivalence | Pending |
| P04 | Lazy streaming, replay modes, key semantics, resource ownership and terminal operations (LAZ) | Single-pass, replay and materialization limits implemented. Remaining terminal and transformation candidates open. |
| P05 | Practical array/collection operations (ARR/COL); reuse eager/lazy primitives with matching semantics | Pending |
| P06 | Compiled/bounded dot paths, guarded traversal and mutation (DOT) | Path cache retention bounded and array-only reads available. Compiled public paths and bounded mutations open. |
| P07 | ArrayShape/config structure, merge, cache and immutable runtime contracts (CFG) | Pending |
| P08 | DTO coercion, metadata, readonly construction and graph safety (DTO) | Strict integer hydration reuses native assignment through the existing helper. Existing guarded graph APIs remain available. |
| P09 | Dotenv/environment boundaries and parser differential tests (ENV) | Input and expansion budgets implemented. Differential parser checks pending. |
| P10 | Full re-audit, adversarial tests, source/dependency budgets, compatibility, no unresolved blocking findings | Pending |
| P11 | Comparative benchmarks, persistent-worker/resource and downstream representative workload qualification | Pending |
| P12 | Documentation, migration/upgrade notes, exact-head CI, release readiness and human approval | Pending |

## 4. PHPForge and optimization audit

Apply all 13 families CORE/FLOW/PERF/COMPAT/TYPE/STRUCT/REQUEST/MEM/SEC/DATA/OBS/CONFIG/OPS and EXEC-01–03. Record rule ID + ruling, affected boundary, evidence and status. Pay particular attention to CORE-01/02, FLOW-02/04, PERF-01–07, TYPE-01, STRUCT-04/05/08/09/10/11/13, REQUEST-02, MEM-01/07/09, CONFIG-01/02/04/06, OPS-01/02. Structural review thresholds trigger investigation, not mechanical splitting. Use installed PHPForge detectors before inventing duplicate tooling. Verify current source, not just previous summaries.

| ID | Audit target | State |
| --- | --- | --- |
| OPT01 | Minimize array copies and repeated traversals | Pending |
| OPT02 | Prefer native PHP 8.4+ functions where appropriate | Pending |
| OPT03 | Reduce callback overhead in frequently executed loops | Pending |
| OPT04 | Optimize small-array versus indexed-set crossover | Pending |
| OPT05 | Audit strict equality fingerprinting overhead | Pending |
| OPT06 | Eliminate duplicate shape and path normalization | Pending |
| OPT07 | Reduce reflection allocations | Pending |
| OPT08 | Eliminate unnecessary Pipeline objects | Pending |
| OPT09 | Optimize dynamic method dispatch | Pending |
| OPT10 | Reduce eager initialization | Pending |
| OPT11 | Bound lazy source retention | Pending |
| OPT12 | Bound configuration metadata and snapshots | Pending |
| OPT13 | Audit static state and retained references | Pending |
| OPT14 | Reduce configuration filesystem checks | Pending |
| OPT15 | Optimize generated cache loading | Pending |
| OPT16 | Reduce unnecessary string parsing | Pending |
| OPT17 | Measure PHP heap, RSS and CPU independently | Pending |
| OPT18 | Establish comparative native PHP benchmarks | Pending |
| OPT19 | Compare Illuminate and Doctrine Collections | Pending |
| OPT20 | Validate resource usage in downstream workloads | Pending |

## 5. Complete candidate inventory

Retain the 83 feature and audit candidates and 20 optimization targets for review. P0 tracks safety and correctness, P1 tracks practical candidates, P2 tracks advanced candidates, and Audit requires source evidence. Treat the inventory as a review list. Close an item against existing APIs, native PHP, documentation or a shared implementation wherever those meet the need. Record evidence for required changes and defer optional new APIs that add code without a distinct contract or demonstrated benefit. Keep related lazy and eager semantics consistent.

### Lazy streaming and replay (P04)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| LAZ01 | P0 | Explicit single-pass streaming | Implemented as `fromSinglePass()` with deterministic repeat rejection. |
| LAZ02 | P0 | Bounded opt-in replay and memoization | Implemented as `fromReplayable()`. Limits count yielded entries and replay the terminal overflow. |
| LAZ03 | P0 | Early termination and resource release audit | Focused coverage for source release, suspended replay, and retained caller-owned cursors. |
| LAZ04 | P0 | Duplicate iterable-key semantics | Optional strict chunk collision checks. Preserve existing overwrite and distinct-key semantics. |
| LAZ05 | P1 | Lazy flatten and flatMap | Use a generator and `yield from` with `fromFactory()` where callers own the inner source. Revisit a public method if a host-bound use case needs it. |
| LAZ06 | P1 | Lazy skip, skipWhile and takeWhile | Use `takeUntil()` for take-while and generator traversal for prefixes. Keep a single implementation of source modes. |
| LAZ07 | P1 | Lazy unique with explicit memory contract | Pending |
| LAZ08 | P1 | Lazy concatenation and zip | Pending |
| LAZ09 | P1 | Streaming reduce and each | Native `foreach` over the collection covers callbacks and accumulators. |
| LAZ10 | P1 | Streaming first, find, any and every | Use `take(1)`, `filterLazy()` or a short-circuiting `foreach` to preserve key and null semantics. |
| LAZ11 | P1 | Streaming count, sum, min, max and average | Native `iterator_count()` covers yield count. Compare required numeric semantics before adding aggregation APIs. |
| LAZ12 | P1 | Sliding windows and conditional chunking | Pending |
| LAZ13 | P2 | Lazy grouping of consecutive values | Pending |
| LAZ14 | P1 | Lazy key transformation and reindexing | Pending |
| LAZ15 | P1 | Generator-stage fusion where measurably beneficial | Pending |
| LAZ16 | P0 | Explicit materialization and memory limits | Implemented as `allBounded()`. Item limits include repeated keys. |

### Array and collection operations (P05)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| ARR01 | P1 | FlatMap with explicit key semantics | Pending |
| ARR02 | P1 | Zip and unzip | Pending |
| ARR03 | P1 | Sliding windows | Pending |
| ARR04 | P1 | Conditional chunking | Pending |
| ARR05 | P2 | Cartesian product with output bounds | Pending |
| ARR06 | P1 | Array differences with nested paths | Pending |
| ARR07 | P1 | Stable explicit deep comparison | Pending |
| ARR08 | P1 | Configurable duplicate-key collision policies | Pending |
| ARR09 | P1 | Structural projection and exclusion | Pending |
| ARR10 | P1 | Efficient top-K and bottom-K selection | Pending |
| ARR11 | P2 | Streaming variance and standard deviation | Pending |
| ARR12 | P1 | Efficient bounded sampling | Pending |
| ARR13 | P0 | Deep structural mutation atomicity audit | Existing `Release532BatchATest.php` covers array reference rollback and the object setter boundary. |
| ARR14 | P0 | Set-operation complexity and memory audit | Retained the existing lookup thresholds and fallback, with adversarial native-equivalence coverage in the array suites. |

### Collection architecture (P02/P05)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| COL01 | P0 | Consolidate shared operation implementations | Eager array and collection methods use the existing canonical value-set operations directly. |
| COL02 | P1 | Reduce dynamic method-dispatch overhead | Pending |
| COL03 | P1 | Explicit mutable versus copied processing contracts | Existing `process()`, `copy()` and `immutableProcess()` cover mutable and copied processing. |
| COL04 | P1 | Improve generic type inference | Pending |
| COL05 | P0 | Consistent key-preservation contracts | Pending |
| COL06 | P0 | Reduce intermediate arrays in chained operations | Pending |
| COL07 | P1 | Single-pass processing of compatible operations | Pending |
| COL08 | P0 | Audit retained Collection/Pipeline references | Pending |
| COL09 | P1 | Consistent callback argument contracts | Pending |
| COL10 | P1 | Remove redundant aliases and forwarding methods where compatible; otherwise internal consolidation or major-release decision | Pending |

### Configuration validation and compilation (P07)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| CFG01 | P1 | Nested structural definitions | Pending |
| CFG02 | P1 | Union and nullable types | Pending |
| CFG03 | P1 | Enum and class-type assertions | Pending |
| CFG04 | P1 | Required, optional and default values | Pending |
| CFG05 | P1 | Unknown-key handling policies | Pending |
| CFG06 | P1 | Numeric ranges and length constraints | Pending |
| CFG07 | P1 | Explicit value normalization | Pending |
| CFG08 | P1 | Per-key merge policies | Pending |
| CFG09 | P1 | Compiled reusable schema metadata | Pending |
| CFG10 | P0 | Configuration validation before cache publication | Pending |
| CFG11 | P0 | Sensitive configuration redaction | Pending |
| CFG12 | P0 | Config snapshot retention limits | Pending |
| CFG13 | P0 | Generated cache integrity and lifecycle audit | Pending |
| CFG14 | P1 | Immutable runtime configuration mode | Pending |
| CFG15 | P0 | Configuration generation consistency audit | Pending |

### Dot-path operations (P06)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| DOT01 | P1 | Reusable compiled path segments | Pending |
| DOT02 | P1 | Bounded multi-path retrieval | Pending |
| DOT03 | Audit | Missing-value versus null contracts | Pending |
| DOT04 | P0 | Wildcard expansion limits | Pending |
| DOT05 | P0 | Guarded wildcard mutation | Pending |
| DOT06 | Audit | Consistent atomic array moves and renames | Existing `Release532BatchATest.php` covers source and reference rollback on destination errors. |
| DOT07 | P0 | Array/object visibility and magic-method audit | `getSafe(..., allowObjects: false)` prevents magic traversal. Guarded mutations remain open. |
| DOT08 | P1 | Path-tokenization allocation optimization | Cache excludes long or highly segmented paths. Matched performance evidence pending. |

### DTO hydration and export (P08)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| DTO01 | P0 | Strict overflow-safe coercion | `hydrateStrict()` accepts native integers and in-range decimal strings. Legacy hydration retains its coercion contract. |
| DTO02 | P1 | Reusable bounded property metadata | Existing caller-local reflection covers the strict path. Defer persistent metadata until measured benefit justifies it. |
| DTO03 | P1 | Avoid repeated property reflection | Retain the existing coercive/nested path pending measured reflection overhead. `hydrateStrict()` checks property metadata once before assignment. |
| DTO04 | P1 | Constructor-based readonly DTO hydration | Pending |
| DTO05 | P1 | Union and nullable type handling | Pending |
| DTO06 | P1 | Backed enum conversion | Pending |
| DTO07 | P1 | Explicit unknown-property policies | Pending |
| DTO08 | P1 | Required-property validation | Pending |
| DTO09 | P0 | Allowlisted hydration and export fields | Pending |
| DTO10 | P0 | Prevent partial mutation on failed hydration where contracted | Pending |
| DTO11 | P0 | Consistent bounded nested graph handling | Existing `hydrateNestedGuarded()` and `toArrayDeepGuarded()` cover cycle, depth and node budgets. |
| DTO12 | P1 | Reuse ArrayShape contracts | Pending |

### Dotenv and environment handling (P09)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| ENV01 | P0 | Variable expansion depth limits | Implemented with a 64-value active recursion limit. |
| ENV02 | P0 | Maximum expanded-value size | Implemented with a 1 MiB per-value limit before appending replacements. |
| ENV03 | P0 | Input file and variable-count limits | Implemented for strings, bounded file reads and streamed lines. |
| ENV04 | P0 | Expansion-amplification resistance | Implemented with an 8 MiB aggregate budget and incremental replacement. |
| ENV05 | P0 | Environment-source precedence audit | Dotenv expansion and runtime lookup share `Environment::get()` after checking file-defined and assigned values. |
| ENV06 | P0 | Sensitive values in diagnostics audit | Pending |
| ENV07 | P1 | Atomic environment-loading semantics | Existing config load/merge parses first and applies only successful parser output. |
| ENV08 | P1 | Differential parser tests against Symfony Dotenv and phpdotenv | Pending |

## 6. Domain acceptance contracts

### Streaming, arrays and collection semantics
- Explicit source modes: arrays, single-pass source (consume once, deterministic repeat rejection), renewable factory (fresh iterator per traversal), replay/memoization (explicit retained prefix; bounded new API with specified overflow behavior). Preserve existing from()/make() repeatability in 5.5. Avoid retaining exhausted generators, closures, exceptions, source graphs or runtime context beyond required lifetime. Test early break, exceptions, cancellation, repeated/interleaved cursors, factory failure, empty/infinite sources and keyed collisions. Do not close caller-owned resources without contract; distinguish owned vs borrowed and PHP generator lifetime.
- Bounded single-pass overhead excluding source/callback/output; terminal all()/group/sort/unique may require O(n) or more. Explicit limit, collision and materialization policies; never claim constant memory for global operations. Lazy take(0) must not advance source; short-circuit operations do not over-consume. Preserve Runwire checkpoints/ownership when fusing stages; no implicit async or repeated runtime lookup.
- Share flatten, zip, windows, chunking and key handling where appropriate; explicit stable ordering, list vs associative array, PHP numeric-string keys, duplicate keys, null vs missing, strict vs loose equality, references, NaN/infinite values, integer precision and overflow. Test empty, sparse, mixed, duplicate, cyclic, deep and adversarial inputs. Compare simple native array loops vs indexed/fingerprinted sets across sizes and hit patterns; collision verification mandatory. No new cache simply to avoid cheap computation. Top-K and sampling should justify algorithmic benefit; bounds for combinatorial expansion; secure random defaults and isolated seeded determinism preserved.
- Separate mutable collection operations and copy semantics; no hidden clones or retained self/pipeline cycles where unnecessary. Generic static inference, explicit callback key/value conventions, consistent equality and key semantics, no unnecessary dynamic dispatch wrappers. Optimize internally before expanding surface; removing public aliases in a minor release requires a separate explicit compatibility decision.

### Dot paths, shape validation and configuration
- Preserve literal escaped dot/wildcard syntax, null presence, PHP canonical numeric keys, missing/array/object behavior. Compiled paths are explicit reusable values with bounded metadata; avoid global unbounded caches. Guard depth, visited nodes, wildcard fanout, path/segment length and output before allocating; test cycles, references, aliasing, invalid escapes and key collisions. Do not invoke arbitrary magic methods or mutate inaccessible/static properties on untrusted input. Array move/rename should preserve source on failure where contracted; object setters/hooks may have external effects that cannot be rolled back. Document and test ownership and failure semantics.
- Extend ArrayShape only for useful typed nested structural assertions/normalization/defaults/merge policies. Separate absent vs null; validate definitions once, reuse compact compiled metadata; no code eval, arbitrary callbacks on untrusted data, annotation discovery or validation framework. Validate configuration before publishing generation; preserve atomic pointer activation, ownership, namespace isolation, list replacement, exact scalar index consistency and old readers. Do not trust executable PHP cache files or directories writable by untrusted input; deployment-owned artifact boundary. Fail closed for authoritative invalid source, resilience limited to disposable generated cache. Preserve explicit hooks and their side-effect boundary.
- Bound snapshots/read memo/cache metadata and configuration generation lifetime; do not silently evict snapshots or change existing semantics in 5.5. Provide explicit bounded modes or document/reject policy. Audit symlinks, path escape, partial writes, malformed/corrupt artifacts, concurrent publisher/reader, OPcache and worker generation retention. Avoid repeated filesystem I/O/validation or env parsing on ordinary reads; build/deploy warmup only. Sensitive values must not appear in diagnostics, snapshots exposed to logs or benchmark artifacts. Immutable/read-only config semantics must specify nested references/object identity and runtime overrides; do not promise deep immutability where not enforced.

### DTO and environment
- Explicit strict hydration rules: public instance properties/allowlists, no accidental dynamic/static/private assignment, precise integer/decimal/float/bool conversions, union/null/enum resolution without lossy guessing, readonly constructor arguments and required/default fields. Validate before assignment where atomic array/object behavior can be guaranteed; do not promise rollback of constructors, setters or callbacks. Distinguish trusted and guarded graph APIs; bounded depth/node/output/reference cycles, unknown property policy and sensitive export exclusions. Reuse ArrayShape checks and bounded per-class metadata only when measured. No full Symfony Serializer clone or arbitrary class instantiation from user input.
- Preserve documented dotenv grammar, quoting, escaping, precedence and cycle detection. Bound file bytes, line/variable counts, depth, aggregate work and expanded bytes, with checks before concatenation; adversarial DAG amplification, long chains, invalid syntax, duplicate keys and missing refs. No shell execution or implicit environment mutation; explicit source/override policy and stage validation before publication, document unavoidable partial external process effects. Do not log secrets or raw expansion payloads. Differential tests should record intended syntax differences rather than enforce incompatible parity.

## 7. Performance, resources and release gates

Follow PERF-01–07 and MEM-09. Compare equivalent correct output, strict/key/null behavior, callback work, buffering/replay mode, input cardinality, PHP build, extension versions, OPcache/JIT, hardware, runtime, production Composer mode, dependency resolution and concurrency. Use native PHP and matching competitor operations. Measure cold load, warm state, compilation and optional feature costs independently. Count only complete, correct output. Install comparator packages in isolated CI fixtures and use downstream repositories as read-only compatibility references.

| Workload | Evidence |
| --- | --- |
| Bootstrap and first use | Wall time, CPU, heap/peak/RSS, loaded files/classes, OPcache memory |
| Array map/filter/sort/group/set/duplicates | Time, CPU/op, peak/steady heap, allocations where available, input/output sizes; small/medium/large and strict/mixed cases |
| Dot path/wildcards | Single/repeated compiled vs parsed path, depth/fanout, allocations, missing/null correctness |
| Eager collections and pipelines | Native arrays vs collection/pipeline, mutation/copy behavior, chained passes, CPU and memory |
| Lazy pipelines | Native generators/Illuminate/loophp, large/infinite bounded sources, time-to-first/last, peak/steady memory, early break, replay vs single-pass vs factory |
| Configuration | Cold namespace load, scalar fast path, typed read, merge, snapshots, cache generation and concurrent reader/publisher, I/O and loaded-file costs |
| DTO/ArrayShape | Native assignment vs reflection/compiled metadata, scalar/nested/readonly cases, validation/coercion failure costs and bounds |
| Dotenv | Normal and hostile expansion, input/output budgets, CPU/peak memory, parser equivalence |
| Persistent workers | Repeated jobs, memory/RSS trend, object retention, optional Runwire and resource release; existing 300s soak/16 MiB baseline retained and stricter budgets only with evidence |
| Representative host workloads | Valid sustained RPM, CPU/success, p50/p95/p99, heap/RSS, queue/worker capacity; read-only downstream compatibility fixtures where useful |

- Use existing PHPBench and the representative release harness. Pin the current baseline and retain the historical benchmark record. Establish repeated A/A variance and interleaved A/B runs across relevant concurrency levels and representative data. Report cold and warm results with exact revisions, commands, environment, samples and medians. For stable critical workloads, keep the 2% median successful RPM regression budget. Qualification stays pending when measured variance prevents a reliable decision at that threshold. Establish workload-specific CPU, memory, latency and I/O budgets in P00 and document any approved tradeoffs.
- Measure heap and RSS separately, peak/steady/growth, CPU per success, allocation/data movement, loaded classes/files, filesystem operations and optional overhead. No unbounded growth, no memory-limit increase to hide defects, no automatic full materialization or indefinite memoization in new streaming modes. Ensure callback/resource limits are truthful (user callbacks are not sandboxed). Verify the source budget and allowed Composer deltas independently of runtime performance.
- Keep existing QA/static analysis/security, release result-contract checks, PHP 8.4/8.5/8.6 and optional ICU/Runwire matrices, compatibility and docs tests. Add focused unit/property/differential tests, adverse inputs and lifecycle/worker evidence using existing tools. Tests must verify key/equality/reference semantics and failure paths, not merely happy paths. No new mandatory packages. Required checks green at exact final revision and full benchmark/resource qualification before release-ready claim.
- Build the Composer archive from the exact candidate, verify it contains the tracked runtime files and respects export exclusions, then run optimized `--no-dev` consumer checks against the extracted package. Exercise the standalone and host-bound cases in P00 and again on the final candidate. Record archive, consumer, hosted CI and benchmark evidence against their corresponding revisions.
- Benchmark results cannot establish universal fastest, most secure or complete parity. Publish scoped comparison matrix, supported inputs/semantics and measured results only. Record security boundaries and remaining limitations; no claim of universal resource safety.

## 8. Batch tracker and evidence

Use existing GitHub Actions workflow and installed PHPForge tooling. Before each batch identify actual source paths, callers, authorized contracts, affected boundary and rule dispositions (EXEC-01); update during implementation (EXEC-02); record exact revision, checks, results, and pending/failed/blocked evidence before completion (EXEC-03). One coherent commit includes code/tests/docs and tracker state as appropriate. No weakening gates or repeated completed batches. Preserve stable IDs and record canonical owner for overlaps.

| Batch | Scope | Rule/boundary | Required evidence | State | Commit / CI |
| --- | --- | --- | --- | --- | --- |
| PLAN-01 | Master plan, baseline, complete inventory | EXEC-01/03; CORE-01; CONFIG-02 | Branch ancestry, plan read-back, Composer unchanged, only plan added | Plan committed; read-back after commit, no test claim | Planning commit |
| PLAN-02 | Plan review and Runwire 5.0 target | EXEC-01/03, CORE-01, CONFIG-02 | `git diff --check`, PHPForge setup diagnostics, candidate inventory read-back, existing PHP constraint recorded, Runwire tag and cached package reference matched | Plan verified. Implementation and hosted qualification pending. | Working tree |
| P00-01 | Baseline and version/contract decision | FLOW-04, PERF-01–07, MEM-09, COMPAT-01/02, CONFIG-02 | PHPForge setup commands succeeded. Baseline hosted QA, exact Runwire 4.0.1 and worker acceptance passed. Sphinx failed on the unlinked plan, addressed through the Development toctree. | Hosted docs fix and A/A evidence pending. | [Baseline run](https://github.com/infocyph/ArrayKit/actions/runs/49248605290) |
| P00-02 | Runwire 5.0 dependency and optional binding qualification | CONFIG-02, COMPAT-01/02/04, OPS-01/02, MEM-09 | Composer updated Runwire alone. Local PHP 8.5.4 Runwire/acceptance selection passed 46 tests and 1,618 assertions. Archived consumers passed without Runwire and with 4.0.1, 4.2 and 5.0. The archive check exposed development artifacts, now excluded. | Local verification passed. Exact 5.0 hosted matrix, soak and matched benchmark pending. | [Draft PR 40](https://github.com/infocyph/ArrayKit/pull/40) |
| P01-01 onward | Cohesive full audit batches | All applicable 13 families | Reviewed path inventory, findings, contracts, exact-head checks | Pending | — |
| P04/P06/P09 | Bound lazy data retention, safe path access and dotenv parsing | CORE-01, COMPAT-02/04, MEM-07/09, SEC-01, TYPE-01 | Single-pass cleanup, replay overflow and concurrent cursor tests, array-only path tests, path-cache retention, dotenv depth/size/amplification checks. | Focused regressions passed. Final hosted verification pending. | [Draft PR 40](https://github.com/infocyph/ArrayKit/pull/40) |
| P02/P08 | Minimize production code and protect exact integer hydration | CORE-01, FLOW-02, STRUCT, COMPAT-02/04, TYPE-01 | Remove forwarding, reuse traversal paths, share environment lookup and delegate strict writes to the existing DTO assignment helper. Verify exact integer edge cases and legacy API signatures. | Focused verification passed. Hosted verification pending. | [Draft PR 40](https://github.com/infocyph/ArrayKit/pull/40) |

Maintain per-ID disposition, phase status, canonical implementation batch, touched paths, source/resource deltas, public contract changes, CI links, failures and risks. Justify not-applicable rules. If an external dependency/running environment prevents qualification, report exact blocker rather than add package, weaken check or claim completion. Reconcile all 83 IDs and 20 OPT targets before readiness. Keep temporary plan until completion and explicit cleanup authorization; Git history retains evidence.

## 9. Open risks and decisions

- 5.5 is proposed additive target; default replay change, incompatible removals, coercion or mutation semantics may require 6.0. No silent switch; preserve downstream ^5.4 range until explicit decision.
- Keep feature candidates that have sufficient native equivalents out of the production code. Record source growth that is necessary for safety or compatibility.
- Existing replay retention and executable config ownership are documented contracts; improve explicit safe modes without implying an existing universal guarantee or sandbox.
- 5.4.0 strict performance certification remains unresolved; baseline and comparative evidence mandatory.
- Advanced bounded combinatorial/statistical/streaming capabilities must earn implementation cost; retain every candidate disposition even if native operation/documentation suffices.
- Runwire 5.0 on PHP 8.4/8.5/8.6, packaged consumer checks and both 300-second worker soaks passed at PR head `51f414769fe9484a87a5712e2e9bc5aada56b515`. Each soak reported 0.03125 MiB growth. Repeat hosted gates on the final candidate. [Run 51961119547](https://github.com/infocyph/ArrayKit/actions/runs/51961119547).
