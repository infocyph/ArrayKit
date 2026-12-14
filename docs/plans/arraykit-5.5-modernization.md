# ArrayKit 5.5 — master feature, security and resource-efficiency plan

Status: **PLANNED — implementation not started.** Target: 5.5 (additive compatible release); reassess at P00/P01 and whenever public behavior changes. A breaking change requires explicit approval and a 6.0 decision; do not silently break callers or impose migration work on downstream projects. No publication, PR merge, tag or version change authorized by this plan-only commit.

Scope: infocyph/ArrayKit exclusively. Branch: `feature/arraykit-5.5` from `main` at `77e3223fb496d1f1f00c0b61e95ed14e47869efc`. Latest published release observed: 5.4.0 (2026-11-27). Engineering authority: [PHPForge Engineering Principles](https://github.com/infocyph/PHPForge/blob/main/resources/engineering-principles.md). Review the actual current rule revision and installed PHPForge/repository instructions before implementation, record rule dispositions and recheck after context recovery.

## 1. Objective and mandatory constraints

Build a feature-rich, resource-light, secure, standalone PHP data and configuration toolkit with the least practical cost per correct operation. Target competitive performance, practical feature coverage and explicit safety across arrays, dot paths, eager/lazy collections, configuration, environment parsing, DTOs and shape assertions. Fastest/most secure/feature-rich are aspirations, not established claims; prove scoped claims with comparable workloads, native semantics and reproducible adversarial evidence.

- Correctness, security, explicit contracts and operational stability first; maximize measured sustained successful RPM within resource budgets. When throughput is equivalent, prefer lower CPU, heap/RSS, I/O, allocations, retained state and complexity (CORE/PERF/MEM). No security or integrity shortcuts for speed. Optimize algorithms and data movement before syntax.
- Freeze existing Composer package and extension declarations and constraints. No new required/dev/suggested packages or extensions, no vendored dependency workarounds or mandatory external executables. Preserve the current dependency-free third-party runtime graph. Baseline composer.json blob `98ab303f040858a991f6c82682daea1decdafe4a`: PHP >=8.4, ext-filter, ext-hash, ext-tokenizer; development ext-intl, PHPForge dev-main@dev, Runwire ^4.0.1; existing optional ext-intl and Runwire suggestions unchanged. Prefer entire composer.json unchanged. Prove declaration freeze in CI; record resolved versions and use matched dependency graphs for internal A/B. Comparison fixtures may use external isolated manifests only, never ArrayKit's graph.
- PHP 8.4 minimum, qualification on 8.4/8.5/8.6 with existing extension/runtime matrix; modern PHP native primitives and PSR boundaries only where appropriate. Optional ICU and Runwire integration remain optional; no mandatory runtime adapter or lifecycle takeover.
- Source size: preferred 450–600 KB (or smaller if justified), proposed upper cap 750,000 bytes for tracked production PHP under src/ (decimal KB). Count all production implementation regardless of placement; separately track package/install/dependency sizes and loaded files/classes. Do not remove security, correctness, meaningful APIs or docs merely to shrink bytes. User approval needed to exceed budget.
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
| Tracked file contents | 906,964 bytes |
| Array/dot subsystem | 176,025 bytes |
| Config/environment subsystem | 100,376 bytes |
| Collection subsystem | 60,340 bytes |
| DTO subsystem | 15,769 bytes |
| Other facade, hooks, functions | 15,834 bytes |
| Composer blob | 98ab303f040858a991f6c82682daea1decdafe4a |

Comparative source snapshots (not installed size, parity or speed): Illuminate Collections 13.x at 8851ce8cda976429e4a1c3571c166d8bdaacdd5d = 235,763 PHP bytes (11 files); Doctrine Collections at 3bfc8db0cde488306bad2619b09fcf5f6f9994c9 = 51,782 PHP bytes (14 files). ArrayKit array/dot + collection = 236,365 bytes. References: [Illuminate Collections](https://github.com/illuminate/collections), [Doctrine Collections](https://github.com/doctrine/collections), [Nette Utils](https://github.com/nette/utils), [loophp/collection](https://github.com/loophp/collection), [Symfony Config](https://github.com/symfony/config), [PropertyAccess](https://github.com/symfony/property-access), [OptionsResolver](https://github.com/symfony/options-resolver), [Serializer](https://github.com/symfony/serializer), [Dotenv](https://github.com/symfony/dotenv), [phpdotenv](https://github.com/vlucas/phpdotenv). Use native PHP arrays/generators as minimum-overhead baseline; do not copy code without license review or add comparator dependencies to ArrayKit.

5.4.0 release docs report PHPStan, Psalm, two dependency-resolution QA matrices, result-contract checks, docs and exact Runwire integration passing, plus two 300-second worker soaks within 16 MiB growth. Hosted benchmark environment did **not** certify strict 2% regression budget. This is inherited evidence only, not verification of this branch; requalify exact candidate and establish reliable A/A and A/B. Existing representative benchmark pins 5.3.1; P00 should retain historical comparability and use latest 5.4.0/pinned main as current baseline without silently switching gate targets.

### Concrete source findings to verify first

- LAZ01/02/03/16: LazyCollection::from() uses replayableFactory for non-array or top-level referenced array inputs, retaining consumed entries and terminal failure for repeatability. Intentional documented behavior, not an accidental leak. Renewable fromFactory already avoids replay memo; preserve it. Add explicit single-pass mode with resource release and explicit bounded replay as additive contracts. Existing repeatability cannot be removed in 5.5. Do not claim O(1) for arbitrary source, callback, uniqueness, global grouping/sorting or memoized replay.
- LAZ04: chunkLazy(preserveKeys: true) counts distinct array keys, so duplicate yielded keys may overwrite prior entries and alter chunk boundaries. Test and specify collision and yielded-item counting; select compatible fix or explicit new policy; no silent loss.
- DTO01/02/03: DTOTrait public-property checks and coercion use ReflectionProperty; numeric-to-int casts may truncate/overflow. Audit exact supported conversion and mutation contract; strict mode should reject loss and unsafe conversions. Preserve legacy behavior where necessary until approved breaking decision; never add permissive hydration for untrusted input.
- ENV01–04: EnvValueResolver detects cycles but audit acyclic chains and expansion amplification; bound input, intermediate/final bytes, recursion, variable count and work, not only final length. Validate before allocating unbounded strings.
- CFG: ArrayShape currently handles simple scalar types and nested list expressions. Reuse/extend this compact assertion core; compile optional reusable structural descriptors off hot read path, no general validation/serialization engine. Existing config immutable generations, flat leaf index, snapshots, typed getters, layering and resilient cache behavior already exist.
- COL: BaseCollectionTrait dispatches through process()/Pipeline and caches pipeline reference; audit real allocation, copying, mutation and retained graph cost. Do not assume all forwarding is waste. Preserve existing public surface and semantics until evidence and explicit contract approval.

Source references: src/Collection/LazyCollection.php, src/Collection/Concerns/BaseCollectionTrait.php, src/Collection/Pipeline.php, src/DTO/Concerns/DTOTrait.php, src/Array/ArrayShape.php, src/Config/Support/EnvValueResolver.php, docs/lifecycle.rst, docs/release-5.4.0.rst, docs/config-layering.rst.

## 3. Phase tracker

Phase IDs P00–P12 differ from priority P0/P1/P2. P0 safety findings block affected work immediately; no waiting until a later phase to fix confirmed integrity defects. Establish baseline and architecture before substantial expansion. All phases pending; candidate rows need exact source verification, implementation disposition and evidence. No duplicated features already present.

| Phase | Scope and exit criteria | State |
| --- | --- | --- |
| P00 | Pin baseline, review public contracts, PHPForge/tooling, actual dependency freeze, resource baseline, benchmark variance and version decision | Pending; initial source snapshot recorded |
| P01 | Full production source, tests/config/docs audit; apply all rule families and map actual defects/overlaps to IDs | Pending |
| P02 | Code reduction, shared algorithms, Collection/Pipeline consolidation and justified public API review; no incompatible removals in 5.5 | Pending |
| P03 | Resource and hot-path optimization, OPT01–20; measured native alternatives and equivalence | Pending |
| P04 | Lazy streaming, replay modes, key semantics, resource ownership and terminal operations (LAZ) | Pending |
| P05 | Practical array/collection operations (ARR/COL); reuse eager/lazy primitives with matching semantics | Pending |
| P06 | Compiled/bounded dot paths, guarded traversal and mutation (DOT) | Pending |
| P07 | ArrayShape/config structure, merge, cache and immutable runtime contracts (CFG) | Pending |
| P08 | DTO coercion, metadata, readonly construction and graph safety (DTO) | Pending |
| P09 | Dotenv/environment boundaries and parser differential tests (ENV) | Pending |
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

All 83 previous feature/audit candidates are preserved, plus 20 optimization targets. These are not 83 verified missing features. P0 = safety/correctness; P1 = practical core; P2 = optional advanced feature requiring value/complexity evidence; Audit = determine priority from actual findings. Validate against pinned/current source and PHPForge before implementing. Disposition per ID: implemented, already covered with evidence, consolidated under canonical ID, existing/native primitive sufficient with documentation, or explicitly approved exclusion with rationale. Do not silently drop entries. Related lazy/eager operations must share semantic decisions and avoid unnecessary duplication.

### Lazy streaming and replay (P04)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| LAZ01 | P0 | Explicit single-pass streaming | Pending |
| LAZ02 | P0 | Bounded opt-in replay and memoization | Pending |
| LAZ03 | P0 | Early termination and resource release audit | Pending |
| LAZ04 | P0 | Duplicate iterable-key semantics | Pending |
| LAZ05 | P1 | Lazy flatten and flatMap | Pending |
| LAZ06 | P1 | Lazy skip, skipWhile and takeWhile | Pending |
| LAZ07 | P1 | Lazy unique with explicit memory contract | Pending |
| LAZ08 | P1 | Lazy concatenation and zip | Pending |
| LAZ09 | P1 | Streaming reduce and each | Pending |
| LAZ10 | P1 | Streaming first, find, any and every | Pending |
| LAZ11 | P1 | Streaming count, sum, min, max and average | Pending |
| LAZ12 | P1 | Sliding windows and conditional chunking | Pending |
| LAZ13 | P2 | Lazy grouping of consecutive values | Pending |
| LAZ14 | P1 | Lazy key transformation and reindexing | Pending |
| LAZ15 | P1 | Generator-stage fusion where measurably beneficial | Pending |
| LAZ16 | P0 | Explicit materialization and memory limits | Pending |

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
| ARR13 | P0 | Deep structural mutation atomicity audit | Pending |
| ARR14 | P0 | Set-operation complexity and memory audit | Pending |

### Collection architecture (P02/P05)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| COL01 | P0 | Consolidate shared operation implementations | Pending |
| COL02 | P1 | Reduce dynamic method-dispatch overhead | Pending |
| COL03 | P1 | Explicit mutable versus copied processing contracts | Pending |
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
| DOT06 | Audit | Consistent atomic array moves and renames | Pending |
| DOT07 | P0 | Array/object visibility and magic-method audit | Pending |
| DOT08 | P1 | Path-tokenization allocation optimization | Pending |

### DTO hydration and export (P08)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| DTO01 | P0 | Strict overflow-safe coercion | Pending |
| DTO02 | P1 | Reusable bounded property metadata | Pending |
| DTO03 | P1 | Avoid repeated property reflection | Pending |
| DTO04 | P1 | Constructor-based readonly DTO hydration | Pending |
| DTO05 | P1 | Union and nullable type handling | Pending |
| DTO06 | P1 | Backed enum conversion | Pending |
| DTO07 | P1 | Explicit unknown-property policies | Pending |
| DTO08 | P1 | Required-property validation | Pending |
| DTO09 | P0 | Allowlisted hydration and export fields | Pending |
| DTO10 | P0 | Prevent partial mutation on failed hydration where contracted | Pending |
| DTO11 | P0 | Consistent bounded nested graph handling | Pending |
| DTO12 | P1 | Reuse ArrayShape contracts | Pending |

### Dotenv and environment handling (P09)

| ID | Priority | Candidate / acceptance scope | State |
| --- | --- | --- | --- |
| ENV01 | P0 | Variable expansion depth limits | Pending |
| ENV02 | P0 | Maximum expanded-value size | Pending |
| ENV03 | P0 | Input file and variable-count limits | Pending |
| ENV04 | P0 | Expansion-amplification resistance | Pending |
| ENV05 | P0 | Environment-source precedence audit | Pending |
| ENV06 | P0 | Sensitive values in diagnostics audit | Pending |
| ENV07 | P1 | Atomic environment-loading semantics | Pending |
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

Follow PERF-01–07 and MEM-09. Compare equivalent correct output, strict/key/null behavior, callback work, buffering/replay mode, input cardinality, PHP build, extension versions, OPcache/JIT, hardware, runtime, production Composer mode, dependency resolution and concurrency. Compare native PHP and matching competitor functionality, not unlike operations. Separate cold load, warm state, compilation and optional feature costs; do not count failed/partial output as successful. External comparison packages installed only in isolated CI fixture projects; no modifications to ArrayKit Composer graph or downstream repositories.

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

- Use existing PHPBench and representative release harness; pin current baseline and record old baseline separately. Establish repeated A/A variance and interleaved A/B runs across relevant concurrency levels and representative data, warmed and cold separated; record exact revisions, commands, environment, samples and median. Stable critical workload default <=2% median successful RPM regression; target variance <=2.5% where practical. Inconclusive noisy hosted measurements remain pending, not pass. Re-run/control variance rather than weakening gates. Workload-specific CPU, memory, latency and I/O budgets established P00; preserve or improve baseline where practical, document any explicitly approved bounded tradeoffs.
- Measure heap and RSS separately, peak/steady/growth, CPU per success, allocation/data movement, loaded classes/files, filesystem operations and optional overhead. No unbounded growth, no memory-limit increase to hide defects, no automatic full materialization or indefinite memoization in new streaming modes. Ensure callback/resource limits are truthful (user callbacks are not sandboxed). Source cap and Composer freeze are separate from runtime performance.
- Keep existing QA/static analysis/security, release result-contract checks, PHP 8.4/8.5/8.6 and optional ICU/Runwire matrices, compatibility and docs tests. Add focused unit/property/differential tests, adverse inputs and lifecycle/worker evidence using existing tools. Tests must verify key/equality/reference semantics and failure paths, not merely happy paths. No new mandatory packages. Required checks green at exact final revision and full benchmark/resource qualification before release-ready claim.
- Benchmark results cannot establish universal fastest, most secure or complete parity. Publish scoped comparison matrix, supported inputs/semantics and measured results only. Record security boundaries and remaining limitations; no claim of universal resource safety.

## 8. Batch tracker and evidence

Use existing GitHub Actions workflow and installed PHPForge tooling. Before each batch identify actual source paths, callers, authorized contracts, affected boundary and rule dispositions (EXEC-01); update during implementation (EXEC-02); record exact revision, checks, results, and pending/failed/blocked evidence before completion (EXEC-03). One coherent commit includes code/tests/docs and tracker state as appropriate. No weakening gates or repeated completed batches. Preserve stable IDs and record canonical owner for overlaps.

| Batch | Scope | Rule/boundary | Required evidence | State | Commit / CI |
| --- | --- | --- | --- | --- | --- |
| PLAN-01 | Master plan, baseline, complete inventory | EXEC-01/03; CORE-01; CONFIG-02 | Branch ancestry, plan read-back, Composer unchanged, only plan added | Plan committed; read-back after commit, no test claim | Planning commit |
| P00-01 | Baseline and version/contract decision | PERF-01–07; MEM-09; COMPAT; CONFIG-02 | Exact-head QA, baseline source/deps, A/A measurements, budgets | Pending | — |
| P01-01 onward | Cohesive full audit batches | All applicable 13 families | Reviewed path inventory, findings, contracts, exact-head checks | Pending | — |

Maintain per-ID disposition, phase status, canonical implementation batch, touched paths, source/resource deltas, public contract changes, CI links, failures and risks. Justify not-applicable rules. If an external dependency/running environment prevents qualification, report exact blocker rather than add package, weaken check or claim completion. Reconcile all 83 IDs and 20 OPT targets before readiness. Keep temporary plan until completion and explicit cleanup authorization; Git history retains evidence.

## 9. Open risks and decisions

- 5.5 is proposed additive target; default replay change, incompatible removals, coercion or mutation semantics may require 6.0. No silent switch; preserve downstream ^5.4 range until explicit decision.
- Source targets are planning budgets, not implementation predictions. Do not add features merely to fill cap.
- Existing replay retention and executable config ownership are documented contracts; improve explicit safe modes without implying an existing universal guarantee or sandbox.
- 5.4.0 strict performance certification remains unresolved; baseline and comparative evidence mandatory.
- Advanced bounded combinatorial/statistical/streaming capabilities must earn implementation cost; retain every candidate disposition even if native operation/documentation suffices.
- This is a plan-only branch commit. No production code, dependencies, other repositories, main, release or PR modified by the plan.
