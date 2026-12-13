# Formal methods survey (2026-12)

Input for making Shirakaba friendly to formal methods: connecting specifications written and checked
in existing tools (Quint, TLA+, Alloy, Lean, Dafny, SMT solvers) with PHP applications, and
checking continuously that the two agree. Building a verification engine, or verifying arbitrary
PHP, is not the goal. This note records what exists, what the tools offer today, and a proposed
order of work. It is not a decision. It follows
[the verification and adoption survey](2026-12-verification-and-adoption.md), whose `verify`
report and guardrail manifest it extends.

## Five layers, five kinds of guarantee

| Layer | Gives | Does not give |
|---|---|---|
| Type safety (PHP, PHPStan) | every execution respects the declared types | anything about values or sequences of operations |
| Effect safety (purity tags, Steins, Reader/Writer) | code marked pure performs no listed effect; GET handlers take no `Writer` | effects through unknown callees; database reads vs writes (not yet in Steins) |
| Design by contract | conditions hold *in the executions that ran* (tests, development) | conditions in executions that did not run, unless a prover discharges them |
| Specification and model checking | the *model* satisfies its properties: proved, exhaustive, within a bound, or in sampled runs | anything about the PHP code |
| Implementation conformance | the PHP code agreed with the model on the traces that were run | agreement on traces that were not run; it is testing, not proof |

A report must never let a success in one layer read as a success in another. In particular, a model
that passes model checking says nothing about the implementation, and a finite number of conforming
traces is not a proof of refinement.

## What the tools offer today

Checked on 2026-12-10; versions move quickly.

- **Quint** 0.35.0 (2026-11-27), now maintained by quint-co (previously Informal Systems). Installed
  from npm (`@informalsystems/quint`), with a Rust evaluator binary; `verify` needs Java 21+.
  - `typecheck` (JSON output with types and effects).
  - `run`: simulation with `--max-steps`, `--max-samples`, `--n-traces`, `--seed`, invariants,
    `observation` definitions and JSON output. The Rust backend is the default since 0.31.
  - `test`: `run` definitions in the specification, with JSON results.
  - `verify`: Apalache (bounded, `--max-steps`, inductive invariants, ITF counterexamples) or TLC;
    since 0.35, `--backend veil` proves inductive invariants with Lean.
  - `--temporal` for temporal properties (`leadsTo` since 0.32).
  - **Model-based testing**: `run --mbt --out-itf` writes traces in the Informal Trace Format (ITF),
    annotated with the action taken (`mbt::actionTaken`) and its nondeterministic choices
    (`mbt::nondetPicks`). The only official harness is quint-connect, for Rust; other languages read
    ITF themselves. **There is no PHP harness.**
- **Apalache** 0.63.0 (2026-11), Java 21+: bounded model checking (a result holds up to the given
  length) and inductive invariant checking (a proof when the invariant is inductive).
- **TLA+ tools** 1.8.0 (2026-12-06): TLC with `-dumpTrace json` and `-loadTrace json`, whose JSON
  carries no types (sets and functions both become arrays). ITF output is only a proposal. Trace
  validation of implementation logs against TLA+ specifications is published work (Cirstea, Kuppe,
  Loillier, Merz, SEFM 2024; SoSyM 2026), with follow-ups for Go (TraceLink, OOPSLA 2025). MongoDB
  reported both a failed and, later, a successful trace-checking effort, and successful test
  generation from TLA+.
- **Alloy** 6.2 (temporal), **Dafny** 4.11 (targets C#, Java, JS, Python, Go and Rust, not PHP),
  **Lean** 4.36 (C ABI FFI only), **Z3** and **cvc5** (SMT-LIB over a CLI; no maintained PHP bindings).
- **PHP**:
  - PhpDeal 2.0 (contracts as attributes, enforced through Go! AOP).
  - Eris (property-based testing, maintained, PHPUnit 10 to 13); PhpQuickCheck is dormant.
  - symfony/workflow exports diagrams (Graphviz, Mermaid, PlantUML) but not formal models.
  - No maintained symbolic execution or SMT tool for PHP.
- **Linearizability checkers**: Porcupine (Go; operations with call and return times) and
  Knossos/Elle (Jepsen; EDN or JSON histories through elle-cli).
- **Deterministic simulation**: FoundationDB, TigerBeetle's VOPR, Antithesis. They show what full
  control of time, randomness, scheduling and faults buys, and also what it costs.

Quint is the right first target: its syntax is close to programming languages, it has simulation,
bounded and inductive checking behind one CLI, and its MBT traces are typed and name their actions.
Shirakaba's value is in what the Quint ecosystem lacks for PHP: an ITF reader, a PHPUnit harness,
projections from framework state, deterministic doubles, and the link to `verify`.

## Findings from reading the framework's own code

Small divergences that a model of the queue would have found. They make the queue the natural
first subject.

| # | Finding | Where |
|---|---|---|
| 1 | A lease counts as expired when `reserved_until < now` in `DatabaseQueue` and `InMemoryQueue`, but when the score is `<= now` in `RedisQueue`. | `queue/src/DatabaseQueue.php`, `queue-redis/src/RedisQueue.php` |
| 2 | The three queues order due jobs differently. The database orders by `available_at, id`, the in-memory queue by insertion and the Redis queue by score, with ties broken by a random member. | same, `queue/src/Testing/InMemoryQueue.php` |
| 3 | `InMemoryQueue` checks unique keys at push time and stores the job after commit, so two pushes in one uncommitted transaction both pass. The database refuses the second. | `InMemoryQueue.php` |
| 4 | Acknowledge, release and fail check the reservation token but not `reserved_until`, so a worker whose lease expired can still finish the job if nobody has re-reserved it. Probably intended, but not stated. | `DatabaseQueue.php` |
| 5 | `JobOutcome::Lost` reaches observers as status 200, 503 or 500, because the status is computed before ack or release. | `queue/src/JobRunner.php` |
| 6 | Inferred, not tested: `Schedule::run()` inside an outer transaction on PostgreSQL catches `UniqueViolation`, which leaves the transaction aborted. | `queue/src/Schedule.php` |

## 1. Pure core and effects

### Current state

| Item | State | Where |
|---|---|---|
| Purity declaration | Partial | `@phpstan-pure` on five methods (`core/src/Routing/PathTemplate.php`, `core/src/Extraction/Scalar.php`); `@phpstan-impure <label>` in about 40 places. Design 13 rules out attributes: "Only PHPDoc tags are used". |
| Transitive effects | Partial | PHPStan reports impure and possibly impure calls inside a `@phpstan-pure` function; Steins 0.1.8 infers labels, run as a non-blocking CI job with no envelopes declared |
| Immutable state | Done (convention) | entities and DTOs are `final readonly`; `Entities::change()` rebuilds through the constructor |
| Effects as data | Partial | `#[JsonDto]` jobs are data and are pushed into the caller's transaction (an outbox) |
| Ambient time | Done | `NoAmbientClockRule` |
| Ambient randomness, IDs | Missing | no rule; `random_bytes` and `random_int` are called directly |

### Proposal

- **No `#[Pure]` attribute.** `@phpstan-pure` already declares purity, PHPStan checks the calls
  inside, and Steins reads the same tag. A second notation would split the source of truth.
- **No effect library.** Represent effects as the job DTOs that already exist:

  ```php
  /** @phpstan-pure */
  function cancel(Order $order): Transition // Transition<Order>
  {
      if ($order->status === OrderStatus::Shipped) {
          return Transition::refused('order.shipped');
      }
      return Transition::to(
          Entities::change($order, ['status' => OrderStatus::Cancelled]),
          new SendCancellationMail($order->id), // a #[JsonDto] job
      );
  }
  ```

  A small `Transition<TState>` (state, refusal code, `list<object>` of effects) and an
  `apply(Transaction $tx, Transition $t)` helper. The helper writes the state with optimistic
  locking (`#[Version]`) and pushes the effects through `Jobs` in the same transaction, so effects
  happen only after a commit, by the outbox that exists. Refusals are values with stable codes that
  map to Problem Details (409 or 422).
- **Inputs are explicit**: time and random values are parameters of the pure function, decided by
  the shell (`$clock->now()` passed in). This is the existing clock convention, applied to randomness.
- **Detection**:
  - extend the ambient rule to `random_int`, `random_bytes`, `mt_rand`, `rand`, `uniqid`,
    `lcg_value` and `new Randomizer()` without an engine (static);
  - inside `@phpstan-pure` functions, PHPStan already reports database, HTTP and clock calls because
    their methods are tagged impure;
  - Steins checks transitive effects without blocking until it is released.

Effort small. No runtime cost; applications that do not use it are untouched.

## 2. Design by contract

### Current state

- Value objects check invariants in their constructors and throw (`PushOptions`, `RetryPolicy`,
  `SmtpTransport`).
- `assert()` appears once in package code (`core/src/Internal/HandlerInvoker.php`), and CI runs with
  `zend.assertions=1`.
- Validation constraints (`validation/src/*`, interface `core/src/Extraction/Constraint`) are
  parameter attributes evaluated only on extracted input; they check single values, not relations.
- Nothing states pre- or postconditions, or contracts across objects.

### Options compared

| Approach | Static analysis | Runtime cost | Translatable to logic | Verdict |
|---|---|---|---|---|
| Plain PHP functions (`assert(...)`) | none | zero with `zend.assertions=-1` | no | the baseline; already PHP |
| Typed predicate classes (`Predicate<T>`: `holds(T): bool`, `describe()`) | type checked | only where called | only by hand | **recommended** |
| Restricted expression subset (expression objects) | possible | interpretation | yes | only if SMT becomes a goal (§9) |
| Mapping to an external specification (`#[Models('order::noShipAfterCancel')]`) | build-time link check | none | the specification is the logic | **recommended**, for traceability |
| Attributes (`#[Requires]`, `#[Ensures]`, `#[Invariant]`) | discoverable | none by themselves | no | useful only as declarations tools read |
| Enforcement by AOP or code generation (PhpDeal) | none | weaving | no | rejected: implicit, against the principles |

### Proposal

- **Invariants of objects stay in constructors.** That is where PHP enforces them on every path, and
  `Entities::change()` already re-runs them. An `#[Invariant]` attribute would duplicate them.
- **Relations between before and after**, and across objects (a transfer keeps the sum; the tenant
  never changes), are predicate classes checked explicitly:
  `Contract::ensure(new BalanceConserved($before, $after))`, built on `assert()` so production can
  turn it off. A violation reports the predicate's description and code, like Problem Details.
- **Transition contracts.** `Transition` can carry the predicates that must hold between the old and
  new state (`TenantUnchanged`), checked by `apply()` in development and tests.
- **`#[Requires]` and `#[Ensures]`** pointing at predicate classes, *declarations only*. They serve
  two things:
  - property-based tests generate inputs that satisfy `Requires` (from types and validation
    constraints) and check `Ensures`;
  - `#[Models(...)]` links a predicate to a named Quint invariant for the coverage map (§10).
- **Contracts on exceptions** are expressed as refusals (`Transition::refused`) rather than as
  contracts on throws.
- **Property-based testing**: adopt Eris, which is maintained, rather than writing a generator. A
  thin layer derives generators from types and constraints, with a fixed seed and failing seeds saved.
- **Overlap with validation**: validation guards the boundary on single input values; contracts
  relate states inside the application. Constraint classes can be reused as single-value predicates.

Effort small to medium. Runtime cost is zero in production (assertions off).

## 3. State machines

### Current state

There is no state-machine type. Framework states are booleans and nullable columns: the job states
are implied by `failed_at`, `reservation` and `reserved_until`, and the connection state by `depth`,
`released` and `appliedSettings`. `JobOutcome` is the only lifecycle enum.

### Proposal

A small `shirakaba/state-machine` package:

- **Declaration**: a backed enum of states and a transition table in PHP. For example, an enum
  implementing `StateMachine` with
  `transitions(): list<Edge>` (`Edge::from(Paid)->to(Shipped)->on('ship')`), plus initial and final
  states. This is configuration as code, readable by tools.
- **Use**: `$machine->apply($entity, 'ship', Guard ...)` returns a `Transition` (§1), so effects and
  contracts come for free. Guards are predicate classes.
- **Graph checks at build time**, which need no external tool: undefined transitions, states not
  reachable from the initial state, states other than final ones with no way out (dead ends),
  cycles that never reach a final state, and final states with outgoing edges.
- **No direct changes (static)**: a PHPStan rule reports `Entities::change()` or `patch()` that sets
  a property declared as a machine's state, except inside the machine.
- **Concurrency**: the state column is written with `#[Version]` and a
  `WHERE status = <from>` condition, so a lost race is a `StaleEntity` (409) instead of a silent
  overwrite.
- **Exports**: Mermaid (documentation) and a Quint skeleton (states as a sum type, one action per
  edge with the guard left as a named `pure def` to fill in).
- **Tests**: every edge, and every refused edge, as generated test cases.

Graph analysis covers finite structure. Guards with data, several machines interacting, concurrency
and retries need a model checker. Shirakaba exports the skeleton; the properties are written in Quint
(§10).

Effort medium. No runtime cost beyond one table lookup.

## 4. Deterministic execution

| Item | State | Where | Proposal |
|---|---|---|---|
| Clock interface | Done | PSR-20, `time/src/SystemClock.php` | — |
| Virtual clock | Done | `time/src/FrozenClock.php` (`set`, `advance`) | — |
| Monotonic time | Missing | `Deadline`, `Worker` pacing, pool idle checks and `waitForJobs` call `hrtime` directly | `MonotonicClock` in `shirakaba/time`, with a fake driven by `FrozenClock` |
| Seeded randomness | Partial | only `MimeWriter` takes a `Random\Randomizer` | take PHP's own `Random\Randomizer` (seed it with `Mt19937` in tests) wherever randomness is used: sessions, CSRF, reservation tokens, retry jitter, `jti`, cache tag versions; no new abstraction |
| IDs, UUIDs | Missing | — | `Ids` (UUIDv7, ULID) built from a clock and a `Randomizer`, in `shirakaba/time` |
| External HTTP | Missing | `HttpClient` uses curl directly | an internal transport seam, with a scripted transport for tests (failures, timeouts, lost responses) |
| Job order | Partial | `JobRunner::runNext()`; the queues differ (findings 1 to 3) | one specified order, tested by the queue model (§11) |
| Message order | Partial | `InMemoryPubSub` | a scripted delivery order |
| Timeouts, retries | Partial | `RetryPolicy(jitter: 0.0)` | the monotonic clock makes deadlines testable |
| Clean state between tests | Partial | `TestDatabases`, `RequestScope` | transaction-per-test helper |
| Reproducing a run | Missing | — | one seed for every test double, printed on failure |

The static rule from §1 reports randomness and IDs created outside these seams; the clock rule
already covers time.

A deterministic run reproduces the application's own choices. It does not reproduce the database's
lock scheduling, the operating system or the network. Those need real integration tests (§8).

## 5. Integration with verification tools

### Proposal

- **Specifications live beside the code**: `specifications/*.qnt` in an application, and in the
  package for Shirakaba's own models.
- **Pinned tools**: a `tools/quint/package.json` with an exact version, updated through Dependabot
  with its five-day wait. Apalache comes with Quint, pinned by Quint's version.
- **Commands**:
  - `spec:check`: `quint typecheck`, `quint test` and `quint run` with the declared invariants,
    seeds and bounds;
  - `spec:verify`: `quint verify` with Apalache, bounded or inductive;
  - `spec:traces`: `quint run --mbt --out-itf` into a trace directory;
  - `spec:conformance`: the PHPUnit suite of §6.

  The value is not the wrapping. It is:
  - bounds and seeds declared per property in a PHP file, so they are reviewed like code (§12);
  - results normalised into the `verify` format, with the tool version, seed, bound, states or
    samples, and result kind;
  - counterexamples turned straight into PHP regression tests (§6).
- **Caching**: key results by the hash of the specification, the tool version and the parameters.
  A cache hit is reported as such, with its date.
- **Missing tools**: the result is UNCHECKED with the reason, never PASS. CI installs the tools; a
  development machine without Node or Java still runs everything else.
- **CI**: simulation and `quint test` on every push (seconds); bounded verification non-blocking at
  first, like Steins.

There is deliberately no `shirakaba/formal` abstraction over several tools while Quint is the only
one; it would be designed from one example.

## 6. Model-based testing

### Proposal

A `shirakaba/quint` package (development dependency only):

- **ITF reader**: typed values (`#bigint`, `#tup`, `#set`, `#map`, variants) into PHP values, with the
  action and its nondeterministic picks from `--mbt`.
- **PHPUnit harness**:

  ```php
  final class QueueConformanceTest extends TestCase
  {
      use ModelTests;

      protected function model(): Model
      {
          return Model::traces(__DIR__ . '/../specifications/traces/queue')
              ->reset(fn () => $this->freshQueue())
              ->action('push', fn (Args $a) => $this->queue->push(...))
              ->action('tick', fn (Args $a) => $this->clock->advance($a->int('seconds')))
              ->project(fn (): array => $this->abstractState());
      }
  }
  ```

  Each trace is one PHPUnit data set: reset, then for each step run the mapped action and compare the
  projected state with the model's state.
- **Mapping rules**:
  - Model values map through declared converters, so the model's ids stand in for real ids.
  - Expected refusals: a model step that refuses must make the PHP action throw the mapped exception
    or return a refusal.
  - Nondeterminism the model allows (for example, which of two due jobs is reserved) is compared
    against the set of allowed states, not one state.
  - Several PHP steps per model step are fine in an action; internal PHP steps that the model does
    not have are invisible because only projections are compared.
- **On failure** the harness saves the trace, the seed and the first diverging step, and **shrinks**
  it by dropping steps and keeping only prefixes the model still accepts, which `quint run` checks.
  A saved trace is replayed as a regression test.
- **Telling the model from the implementation**:
  - the trace came from a model that passed its invariants, so a divergence is an implementation
    mismatch or a wrong projection;
  - a counterexample from `quint run` or `verify` is a model problem until shown in PHP;
  - replaying a counterexample against PHP decides whether the implementation has the same bug.
- **Coverage**: actions and transitions of the model that the traces exercised, plus PHP coverage
  from PHPUnit.
- **Levels**: domain functions, application services, or HTTP through `TestClient`. The harness does
  not care which; the projection does.

Reports say "N traces of at most M steps conformed (seed S)". That is evidence, not a proof of
refinement.

## 7. Trace validation

### Current state

- Observers receive request and job boundaries, SQL text and external calls.
- They do not receive transaction begin, commit and rollback (these bypass `execute()`), queue
  reserve, ack, release and fail, or domain events.
- Event attributes exclude parameter values by design, which semantic traces need.

### Proposal

- **Semantic events first.** Add events for transaction boundaries and savepoints, and for queue
  operations (`job.reserved`, `job.acknowledged`, ...), with ids and outcomes.
  - `apply()` (§1) emits `transition` events: machine, entity id, edge, from, to.
  - They reuse the observer interface, so the cost is one call when no observer listens.
- **A recording observer** (development, CI, staging) writes JSON Lines with causal links. Causality
  is carried by `traceparent` and span ids (already propagated into jobs), plus job ids and
  transaction ids, never timestamps.
- **Checking**: each trace is compiled into a Quint `run` definition that applies the recorded
  actions with their arguments and `expect`s the recorded abstract state after each step. `quint test`
  then checks whether the model allows the trace. The tool needs no new feature.
- **Incomplete traces**:
  - missing state is left unconstrained (only actions are checked);
  - missing actions make the trace "unknown", not "violating";
  - sampled traces cannot be checked and are marked so.
- **Concurrency**: events of different requests are a partial order; the checker accepts the trace
  if some interleaving consistent with the causal links is allowed. Start with single-entity traces,
  which are totally ordered by the entity's version.
- **Privacy and cost**: semantic traces carry ids and states, so they are for staging and CI by
  default, with ids hashed. The production default is off.

Effort medium to large. The events are worth adding early because they also improve logs.

## 8. Concurrency and faults

### Proposal

PHP runs one request per process (or coroutine), so the framework can make interleavings
controllable only through its own seams.

- **Two connections in one test** interleave statements explicitly. This already works for the
  queue (`testLeasesKeepWorkersApartAndExpire`). A helper names the steps, and the steps can come from
  a model trace.
- **Blocking interleavings** (`FOR UPDATE`, unique-key races) need separate processes: a small
  `Barrier` over advisory locks, with workers started by `proc_open`, against a real database.
- **Fault injection** through test doubles at the seams:
  - `FaultInjectingConnection`: fail the Nth statement, fail the commit, report failure after a
    successful commit (the "lost response");
  - a scripted HTTP transport: timeouts, lost responses after success;
  - a scripted mailer;
  - queue doubles that duplicate, drop or reorder deliveries.

  "Process stopped after commit" is simulated by dropping everything that would have run after the
  commit point.
- **Histories**: a recorder writes operations as call and return pairs in Porcupine's or Elle's JSON
  format, so existing linearizability checkers can be used instead of writing one.
- **Real infrastructure**: isolation levels, lock behaviour and `SKIP LOCKED` under contention are
  tested against MySQL and PostgreSQL with `composer test:databases`; in-memory doubles never stand in
  for them.

Effort medium for the doubles, larger for the process harness.

## 9. Partial verification of PHP logic

### Options

| Option | Assessment |
|---|---|
| Not in Shirakaba | **recommended for now** |
| Through Steins | Steins checks effects, not functional properties; follow it, do not depend on it |
| A restricted PHP subset to SMT-LIB | Large: PHP semantics (int overflow to float, loose comparison, copy-on-write arrays, exceptions), loops needing invariants, and every library function needing a specification. Feasible for a tiny subset (int arithmetic, enums, readonly objects, no loops) |
| Contract expressions only | Small if contracts are expression objects (§2); proves that preconditions imply postconditions for arithmetic, not that the PHP code matches |
| Logic verified in Lean or Dafny | Neither targets PHP; it would mean hand-porting or FFI to native code, which breaks the deployment model |
| A separate project | the right home if the subset proves useful |

Revisit after §5 and §6 have shown value. Counterexamples from an SMT solver would map back to PHP
values through the same converters the model tests use.

## 10. Keeping specifications and code together

### Proposal

- **A coverage map at build time**:
  - `#[Models('queue::reserve')]` on PHP actions, and `#[Models('order::noShipAfterCancel')]` on
    predicates;
  - the harness's `action()` and `project()` registrations;
  - the names in the Quint files from `quint typecheck --out`.

  From these, `spec:map` reports model actions with no PHP mapping, PHP state machines with no model,
  and invariants with no linked predicate or test.
- **Change detection**: the map records a hash of each mapped PHP method and each Quint definition. A
  change on one side without the other is reported (a warning, not an error).
- **Development styles**:

  | Style | Use for | Risk |
  |---|---|---|
  | Specification first | concurrency, protocols, money | the model drifts from the code later; mitigated by MBT |
  | Implementation first | documenting existing behaviour (export the state machine skeleton) | the model copies the code's bugs; only a scaffold |
  | Shared declaration | the structure of state machines (states and edges) | shared mistakes in the structure |

  Recommendation: share only structure. Properties (invariants, temporal properties) are always
  written separately in Quint by a person or a reviewed agent, so a model generated from code still
  checks something independent.
- **What has to be trusted**: the model, the exporter, the projection functions, the ITF reader, the
  converters, Quint and Apalache themselves, and every dependency the PHP code calls. Reports list
  this trusted base and never say "verified" for the implementation.

## 11. Formal methods for Shirakaba itself

Candidates, ranked by clarity of states, exposure to concurrency and faults, and model size:

| Rank | Subject | Properties | Size |
|---|---|---|---|
| 1 | Database queue: leases, tokens, retries, unique keys, failure | one valid holder per job; an acknowledged job never comes back; a failed job is not reserved; at most one non-failed job per unique key; attempts never exceed the maximum; a job whose holder crashed is eventually due again | small |
| 2 | Connection transactions | savepoint depth matches; after-commit callbacks run once, only after the outermost commit, never after a rollback; settings are re-applied after a rollback | small, sequential |
| 3 | Transactional outbox end to end (push in a transaction, worker, crash, retry) | nothing from a rolled-back transaction is delivered; every committed job is eventually delivered or failed; duplicates only on worker crash | medium |
| 4 | Schedule claims | each (task, slot) is pushed at most once; a failed claim leaves the slot unclaimed | small |
| 5 | Session lifecycle (regenerate, invalidate, CSRF) | an old id never stays valid after regenerate; the CSRF token changes with the id | small |
| 6 | Connection pool and leases | a connection is never leased twice; a released lease refuses statements | small |
| 7 | Request scope, tenancy, authorization capabilities | after §1 and §2 of the earlier survey exist | later |
| 8 | Distributed locks, graceful shutdown | after those features exist | later |

Layout: `packages/queue/specifications/queue.qnt` and similar. CI gets a `quint` job that type-checks,
simulates and runs conformance, non-blocking at first like Steins.

## 12. Coding agents

### Proposal

- **Skills** for workflows, consistent with design 13 ("skills only for workflows"):
  - writing a specification from requirements;
  - adding an invariant;
  - implementing from a specification;
  - triaging a counterexample (model bug, projection bug or implementation bug);
  - turning a counterexample into a regression test.

  Quint's own documentation is linked, not vendored.
- **Structured results**: `spec:*` commands emit the `verify` JSON:
  - the property, the result kind, bounds and seed;
  - the counterexample as a list of steps (action, arguments, changed variables);
  - the trusted base.

  A counterexample is rendered as a short step table, which agents read better than raw ITF.
- **Weakening is a reviewed change.** The guardrail manifest of the earlier survey gains:
  - every invariant and temporal property with a hash of its body;
  - `assume` statements;
  - bounds (`--max-steps`, `--max-samples`, `--length`), seeds and which properties each CI job
    checks;
  - modelled faults (crash and duplicate actions present in `step`);
  - the action mappings and projected fields of every conformance test;
  - disabled specification jobs.

  Any change to these appears in the one manifest file under CODEOWNERS. The manifest cannot judge
  whether a change was justified; it makes the change impossible to miss. Enforcement is still
  branch protection and required reviews.

## 13. Reporting

The `verify` report gets result kinds that cannot be confused:

| Kind | Meaning |
|---|---|
| PROVED | a proof succeeded (an inductive invariant through Apalache or Veil) |
| EXHAUSTIVE | every reachable state of a finite model was explored (TLC) |
| BOUNDED | no counterexample up to N steps (Apalache) |
| SIMULATED | no counterexample in N sampled runs of at most M steps (seed S) |
| CONFORMS | N model traces agreed with the PHP implementation |
| CONTRACTS | runtime contracts held during the test run (N checks) |
| TIMEOUT / UNKNOWN | the tool stopped or could not decide |
| UNCHECKED | the tool is missing or the check is disabled, with the reason |
| OUT OF SCOPE | stated, never implied (business validity, production traces when off) |

Each entry carries:

- the specification and property;
- the tool and its version;
- the initial state, bounds and seed;
- the states or samples explored;
- the assumptions;
- the unmapped actions and implementations;
- the mapping coverage;
- the counterexample if there is one;
- whether the result came from the cache, and the date of the run.

Text, JSON and SARIF outputs as in the earlier survey.

## 14. Packages

Fewer packages than proposed, merged into what exists:

| Proposed | Recommendation |
|---|---|
| `shirakaba/contract` | `Predicate`, `Contract::ensure`, `#[Requires]`, `#[Ensures]`, `#[Models]`: a small package, or the testing part of `validation`; decide after the PoC |
| `shirakaba/state-machine` | yes, small, with `Transition` |
| `shirakaba/deterministic` | no: the monotonic clock and IDs go into `shirakaba/time`; randomness uses PHP's `Random\Randomizer`; doubles go into each package's `Testing` namespace |
| `shirakaba/formal`, `formal-quint`, `itf`, `model-testing` | one `shirakaba/quint` (ITF, harness, commands, trace compilation) until a second tool exists |
| `shirakaba/trace-validation` | part of `shirakaba/quint` plus semantic events in the existing packages |
| `shirakaba/fault-injection` | `Testing` namespaces of `database`, `http-client`, `mailer` and `queue` |

## 15. Reference application and evaluation

- An order, payment and inventory application, part of the reference application in the earlier
  survey.
- Properties to check: no negative stock; no overselling; no shipping unpaid or cancelled orders; no
  double payment; no notification for a rolled-back order; invariants kept under duplicate jobs; no
  cross-tenant operations; recovery stays in allowed states.
- **Six variants**, each adding a layer: plain PHP with unit tests; PHPStan and Shirakaba's rules;
  contracts and state machines; a Quint model with model checking; model-based tests;
  deterministic fault and concurrency tests.
- **Method**: inject bugs both into the PHP code and into the model, and record which variant
  catches which bug.
- **Metrics**: the earlier survey's list, plus specification size, mapping size, divergences found
  only by conformance tests, and the time spent maintaining the specification.
- The evaluation must be allowed to conclude that a layer costs more than it finds.

## Priorities, re-evaluated

**P0: foundations and a proof of concept.**

- Determinism seams: a `Randomizer` everywhere randomness is used, a monotonic clock, IDs, an HTTP
  transport seam, and the randomness rule.
- Semantic events for transactions and queue operations.
- The PoC below.

**P1: for application developers, if the PoC pays off.**

- `shirakaba/quint` as a package (ITF, harness, shrinking, commands, `verify` results).
- `Transition` and `shirakaba/state-machine` with graph checks and exports.
- Predicates and explicit contracts; property-based tests through Eris.
- Guardrail manifest entries for specifications.
- Skills.

**P2.**

- Trace validation through compiled `run` definitions.
- The process-level concurrency harness and fault doubles.
- The coverage map and change detection.
- Models for the connection, outbox and schedule.

**P3: research.** Contract expressions to SMT-LIB, a restricted PHP subset, Lean or Dafny, code
generation from specifications, stricter refinement checking.

This mostly agrees with the proposed order. Two changes:

- Contracts move behind the Quint PoC, because the PoC decides how much contract machinery is worth
  building.
- The semantic events move into P0, because both conformance and trace validation need them.

## Minimal proof of concept

**Subject:** the queue contract shared by `DatabaseQueue`, `InMemoryQueue` and `RedisQueue`. It is
small, concurrent, failure-prone and already has three implementations that differ (findings 1 to 3).

1. `tools/quint/package.json` pins `@informalsystems/quint` 0.35.0.
2. `packages/queue/specifications/queue.qnt` models:
   - **state**: jobs (status, attempts, holder token, lease end, unique key) and time;
   - **actions**: `push` (with and without key, committed or rolled back), `reserve(worker)`,
     `ack`, `release`, `fail` with a token, `tick(seconds)` and `crash(worker)`;
   - **invariants**: those in rank 1 of §11.

   The lease boundary and the order of due jobs are written down as decisions.
3. `quint run --mbt --n-traces=200 --max-steps=30 --seed=…` writes ITF traces; `quint verify` checks
   the invariants within a bound.
4. A PHP ITF reader and a PHPUnit test, written ad hoc first in `packages/queue/tests/Model/`. It
   replays every trace against each queue with a `FrozenClock` (SQLite, plus PostgreSQL and Redis
   when available) and compares an abstract projection after each step.

**Success criteria:**

- Divergences 1 to 3 are either found or decided in the model.
- The mapping and projection code stays under about 150 lines per queue.
- The suite runs in under a minute in CI.
- The report states "SIMULATED / BOUNDED / CONFORMS" with seeds and bounds.

If these hold, generalise the reader and harness into `shirakaba/quint` (P1); if not, record why
here and stop at the determinism seams, which are worth having anyway.
