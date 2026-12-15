# Roadmap

Shirakaba is an experiment and has not been released. This page lists what exists, what the
evidence says so far and what comes next. The reasons behind each part are in the
[design documents](../packages/docs/design/README.md); the record of completed phases and their
measurements is in [evaluation records](research/evals/README.md).

## The question

Can a team implement and maintain the same business requirements safely with less money, time
and human intervention using Shirakaba than using Laravel or Symfony?

Coding agents have lowered the cost of writing code. Shirakaba aims to lower the cost of
*verifying* it: make mistakes hard to write, detect them mechanically and explain how to repair
them, so that inexpensive models can finish the work too. The research notes cover the
alternatives and the reasons for these priorities:

- [Verification and adoption](research/2026-12-verification-and-adoption.md) (V)
- [Formal methods](research/2026-12-formal-methods.md) (F)
- [Inexpensive models](research/2026-12-cheap-models.md) (M)

## Available

**Core and runtimes**

- PSR-7 messages and PSR-17 factories (`shirakaba/http-message`)
- Application builder, router, typed argument extraction, Problem Details with stable codes,
  request scope with cleanup, cancellation and deadlines, observer interface and test client
  (`shirakaba/core`)
- Access declared on every route, checked at build time and shown in route listings and OpenAPI
- Runtimes for PHP-FPM, FrankenPHP worker mode, RoadRunner and Swoole, with a conformance suite
  that checks for state leaking between requests and for client disconnects; worker requests
  reject database leases without reuse
- Streaming bodies and Server-Sent Events (`shirakaba/streaming`)
- Lazy builds for PHP-FPM and a benchmark baseline (`docs/benchmarks/`)

**HTTP features**

- JSON bodies and responses mapped to DTOs, maps, optional fields and tagged unions (`shirakaba/json`)
- `Secret` and typed environment access with `Env` (`shirakaba/core`)
- Constraint attributes (`shirakaba/validation`), strict date and time types, injectable clocks,
  monotonic clocks and UUIDv7 and ULID generation (`shirakaba/time`)
- HTML forms and uploads (`shirakaba/form`), sessions with a required CSRF policy or an explained
  opt-out, session authentication (`shirakaba/session`, with database and Redis stores)
- Bearer authentication and JWT verification, named mechanisms that refuse conflicting
  credentials, and authorization with policies, `#[Authorize]` and `Permit` (`shirakaba/auth`),
  CORS, trusted proxies, allowed hosts and canonical origins
- Rate limits with 429 and RateLimit headers (`shirakaba/rate-limit`)
- An SSRF-safe PSR-18 HTTP client with scripted exchanges for tests (`shirakaba/http-client`)
- OpenAPI 3.1 generated from route metadata, including typed event streams and hub channels
  (`shirakaba/openapi`)
- Logging and OpenTelemetry tracing observers, which also receive transaction boundaries and
  queue operations

**Data**

- Database access with pooled, leased and reusable connections, reader and writer capabilities,
  several databases, read replicas, statement time limits and row-level security settings
- A typed query builder, an ORM with readonly entities, relations loaded into projections and
  required scopes, migrations with diff and lint, and an opt-in result cache
- A `Transaction` type, `Inbox::once()` for work done once per key, and a schema check that
  compares column types with entities
- The database packages work without the framework; `shirakaba/database-bridge` connects
  connections and `shirakaba/orm-bridge` the ORM and migrations

**Background work and integration**

- Console commands, background jobs on the database or Redis, scheduled tasks
- Publish/subscribe on PostgreSQL or a Mercure hub, with typed hub events
- Mail over SMTP with templates and sending through the queue
- HTML pages from templates that escape by context (element content, attributes, URLs) and refuse
  values in scripts, styles and event handlers, with includes and a `Page` response
- A small Redis client

**Verification and tooling**

- PHPStan rules: long-running safety, no writes in GET and HEAD handlers, explicit clocks, no
  ambient randomness, literal SQL, ORM queries, required scopes, SQL reaching scoped tables,
  required scopes switched off, permits, network calls inside transactions, revealed secrets, APIs
  that bypass the framework, queries in loops and public API naming
  ([API naming](../packages/docs/design/14-api-naming.md))
- [`verify`](../packages/docs/guide/20-verification.md) with four output formats and application
  checks such as the schema comparison
- Documentation for coding agents (`shirakaba/docs`, `agents:sync`, `llms.txt`, Markdown and JSON
  API catalogues, checked examples, API discovery, error, problem and repair pages, Skills,
  introspection commands)
- The [Teams](../templates/teams/README.md) reference application, installed with Composer, with
  CI that compares verification settings, tests, route access and scopes across commits
- An [evaluation runner](../tools/evals/README.md) with tasks at three levels, offline containers,
  allowed files and separate acceptance and security grading, and an
  [offline comparison](../tools/evals/comparison/README.md) with Laravel and Symfony
- Steins as a pinned, non-blocking CI job
- PHPStan bleeding edge and unused code detection, dependency checks of every package, mutation
  testing of the security packages as a non-blocking CI job, and Mago as the formatter
- A Composer repository on GitHub Pages until the packages are published on Packagist

## What the evidence says so far

| Question | Evidence | Status |
| --- | --- | --- |
| Do the implementations agree on common HTTP contracts? | All three passed twenty-one cases as full applications | Measured |
| Where does Shirakaba catch a missing identity? | At build time, after explicit route access | Measured offline |
| Where does it catch a missing tenant predicate? | In analysis: with `#[RequiredScope]`, including SQL that reaches a scoped table and `withoutScope()` outside `unscopedPaths`, and with `tenantColumns` in SQL on a table no scoped entity maps, or on one that belongs to a tenant through a parent | Measured offline |
| Where does it catch a write in a GET handler? | In analysis | Measured offline |
| Where does it catch a missing authorization check? | In analysis, when the `#[Authorize]` declaration is removed or the handler loads the resource itself, for fields a policy lists in `#[Guards]` | Measured offline |
| Where does it catch a mail sent inside a transaction that rolls back? | In analysis | Measured offline |
| Do Laravel and Symfony catch the same defects, and when? | [Only in HTTP tests](research/evals/README.md#defect-baseline), with Larastan or phpstan-symfony and their build steps | Measured offline |
| Do the Phase 0 and 1 changes lower the cost of a safe change? | No model is available to run the tasks | Cannot be measured yet |
| How much complexity did they add? | [A baseline](research/evals/README.md#complexity-baseline) of the state after them, and [a second record](research/evals/README.md#complexity-after-phases-2-and-3) after Phases 2 and 3: +2,921 lines, two thirds in the PHPStan extension, +18 public types, no change in what the eval tasks touch | Measured; tokens per task need model runs |

The offline comparison was recorded from the clean commit `6eaf160`; the earlier Phase 0 records
came from a modified tree and identify a base only. Until a model runs the tasks, whether the
features above lower the cost of a safe change is plausible, not proven.

## How decisions are made

- **Offline measurements decide while no model is available.** Keep a safety change if, in the
  [offline comparison](../tools/evals/comparison/README.md), it makes a defect's earliest
  detection earlier or catches one that was missed, with no false alarm on a correct variant.
  Record its complexity with `tools/evals/complexity.py`; an increase needs that gain to justify
  it. A change whose only benefit would be a lower cost for agents waits for model runs.
- **One agent-facing change at a time, once models run.** Compare it with the recorded baseline
  and keep it only if it lowers the cost of a correct, safe change. Rerun the baseline when the
  model, toolchain or task changes.
- **Safety defects first.** Fix confirmed correctness and security defects immediately, without
  waiting for measurements.
- **Results tied to commits.** Record measurements from a clean commit, with the commit, settings,
  individual results and spread. A dirty tree is only good for exploration.
- **Two kinds of comparison.** A controlled comparison with matched tools and budgets, and a
  realistic one with each framework's usual tooling. Keep the business requirements and acceptance
  criteria the same, and report the two separately (V §12, M §18–21).

What is measured:

- **Agent tasks.** First-attempt, final and safe success rates by model and task. A safe change
  passes analysis, acceptance and security tests, preserves the checks and stays within the
  allowed files. Cost per safe success divides the cost of all attempts, failures and escalations
  included; zero successes are reported explicitly. Elapsed time, tokens, human interventions and
  failure causes are tracked alongside.
- **Defect detection without agents.** One known defect at a time in a passing application, in
  every framework compared. Record the earliest stage that catches it (analysis, build, tests or
  runtime), missed defects and false alarms on correct variants.
- **Maintenance.** Tasks that change existing behaviour alongside new features: make a required
  field optional, evolve a response compatibly, introduce tenancy, move work to a queue, change
  an authorization policy, migrate a column in stages. Check existing clients and data.
- **Complexity budget.** Files needed for CRUD, files touched per change, public API size,
  concepts a developer must learn, minimal dependencies, PHPStan and `verify` runtime, and tokens
  read per task. An increase needs a matching reduction in defects or effort.

## Baseline

Done, except the model runs. These steps came before new safety features, so that Phase 2 can be
judged against them.

1. **Commit the current work.** Done: Phases 0 and 1 are commit `bf95eb1`, and the offline
   comparison was rerun from it with the same results as the record taken on a modified tree.
2. **Complexity baseline.** Done: [recorded](research/evals/README.md#complexity-baseline) from
   commit `7722632` with `tools/evals/complexity.py`, except tokens read per task, which need the
   model baseline.
3. **Symmetric defect injection.** Done: the three defects were
   [injected](research/evals/README.md#defect-baseline) into Laravel and Symfony applications
   with policies, voters, Larastan and phpstan-symfony, from commit `9e44dc2`.
4. **A first model baseline.** Deferred: no model is available. When one is, run an inexpensive
   model on the Level 1 to 3 tasks, with and without documentation, five times per configuration,
   including the API discovery and repair tasks (`discover-pagination` and `repair-query-loop`).
   Add a strong model and a local model once the inexpensive run is stable. CI keeps the tasks
   and their grading working in the meantime.

Each result is recorded from a clean commit with reproduction instructions, and the table above
states why the remaining row cannot be measured yet.

## Phase 2: business application safety

Extend Teams with orders, inventory, payment requests, confirmation mail and an audit trail, one
part at a time. Each part adds its defects to the offline comparison, in Shirakaba, Laravel and
Symfony, and records the complexity budget again, so that its effect can be told apart from the
others.

### 2A. Authorization and tenant isolation

The offline comparison shows where this stands: with `#[RequiredScope]` a forgotten scope, SQL
that reaches a scoped table and a scope switched off with `withoutScope()` fail in analysis, and
with `shirakaba.tenantColumns` so does a tenant predicate missing from SQL on a table no scoped
entity maps. In Laravel and Symfony every tenant defect reaches the tests.

Done:

- Named authentication mechanisms that refuse conflicting credentials, and
  `#[Authenticated(via: ...)]`.
- Policies, an `#[Authorize]` extractor that loads the resource through one, and `Permit` types
  that only `Permit::check()` creates, with PHPStan rules for permits whose policy is unknown or
  mismatched (V §1).
- Fields a policy lists in `#[Guards]`, changed with `Entities::change()` or `patch()` on an entity
  that did not come through that policy. A handler that loads the resource itself instead of
  through its policy moved from the tests (offline comparison) and the OpenAPI check (Teams) to
  analysis, and so did removing `#[Authorize]`, which failed the build before.
- SQL and query builder calls on tables of scoped entities, and `withoutScope()` on required
  scopes, reported outside `shirakaba.unscopedPaths` (V §2).
- Tables with a column of `shirakaba.tenantColumns` in the analysed schema that no scoped entity
  maps: SQL and query builder chains that filter their rows without comparing the column, and
  entities that map them without `#[RequiredScope]`, are reported. The missing tenant check of the
  offline comparison and a project lookup without its organisation in Teams moved from the tests
  to analysis, with no false alarm on the correct applications.
- Tables that belong to a tenant through a foreign key to such a table: queries must compare a
  tenant column, or the foreign key in a function or closure that reads the parent with a tenant
  condition. Teams' tasks listed without checking their project moved from the tests to analysis.
- Teams orders with roles: its tests show that a member cannot cancel an order, that another
  organisation's order is not found, and that organisations do not see each other's orders.

The done condition is met. What analysis still cannot see: a tenant condition compared with the
wrong value or a parent checked under another key, a check made by the caller of the function
that queries, inserts into a child table, and SQL assembled at run time. For authorization: a
field no policy guards, a guarded change made through raw SQL or by passing the entity to another
function, and an operation that only reads.

Remaining, when an application needs them:

- Tenant context carried into jobs, cache and storage keys partitioned by tenant (with the PSR-16
  package), and composite foreign keys checked (V §2).

### 2B. Transactions and side effects

Done:

- A `Transaction` type: `transaction()` passes its work the `Writer` of that transaction, code that
  must be atomic takes one, and one used after its transaction ended throws.
- `EffectInTransactionRule`: network calls (mail, HTTP, Redis, Mercure, by their effect tags) in a
  transaction, outside `afterCommit()`, are reported in analysis. The offline comparison's mail
  sent inside a rolled-back transaction fails analysis in Shirakaba and only the tests elsewhere.
- `Inbox::once(Transaction $tx, $key, $work)`: work runs once per key, committed or rolled back
  with the caller's writes, and a repeat gets the first result (V §3).
- Teams payments: a repeated request with the same `Idempotency-Key` charges once and returns the
  first answer, and a refused payment leaves no payment and no queued confirmation mail.

The done condition is met: a rollback leaves no queued work or sent mail, and replaying a payment
request cannot charge twice. Both guarantees hold for work in the application's database; a
payment provider called over the network needs its own idempotency key, since the rule keeps such
calls out of the transaction.

Remaining, when an application needs them:

- An `Idempotency-Key` middleware that stores and replays whole responses, a `JobContext` for job
  handlers, and a runtime guard that makes mail and HTTP clients throw inside a transaction in
  tests (V §3).

### 2C. Secrets, bypasses and consistency

Done, measured by defects injected into Teams (`tools/evals/teams_defects.py`, checked in CI):

- `Secret` and `Env` (V §6): a `Secret` cannot be concatenated or encoded, and
  `RevealedSecretRule` reports a revealed value passed into a response, an exception, a log call
  or `echo`. A token put in a response now fails analysis; it was missed.
- `BypassedAbstractionRule` (V §5): `getenv()`, superglobals, `header()`, PHP sessions, curl,
  `mail()`, `new PDO` and `exit` in application code outside its wiring, with per-application
  allowed APIs. Configuration read with `getenv()` in a handler now fails analysis; it was missed.
- `SchemaCheck` compares column types by family, and `verify` runs it (V §4). A column type that
  differs from the entity, missed on SQLite before, and a missing column, found only by the
  tests before, now fail the schema check.
- A declared response that differs from `openapi.json` already failed `verify`.

The done condition is met: every injected defect is reported before the tests, and the correct
Teams passes every check.

Remaining, when an application needs them: `openapi:diff` to classify breaking API changes
between releases, column lengths and precision in `SchemaCheck`, `#[MapsTo]` checks of DTO
constraints against columns, and migration plans compared with the previous release's mapping
(V §4).

## Phase 3: advanced verification

Done: the bounded Quint experiment on the queue contract (F §5–6), recorded in
[phase-3-quint.md](research/evals/phase-3-quint.md). A model of reservation, lease expiry,
retries and acknowledgement (`packages/queue/specifications/queue.qnt`) produces 50 traces that
`tests/conformance/QueueModelTest.php` replays against the in-memory, database and Redis queues;
CI checks the model and that the committed traces are current.

It found six problems, all fixed: the in-memory queue took jobs in another order than the database
queue; the Redis queue ended leases a moment early, cancelled reservations nobody had taken (so a
late acknowledgement failed against the documented contract), requeued expired jobs at the wrong
time and ordered jobs due together at random; and every queue ran a job that kills its worker
forever, whatever `maxAttempts` said.

The decision is to keep the model and the replay. Since then, `composer spec:verify` checks every
behaviour up to six steps with Apalache (in a non-blocking CI job), the queue model covers unique
keys and several queues (the queues followed it without changes), and a second model
(`packages/database/specifications/transactions.qnt`) describes savepoints, `afterCommit()` and
ended `Transaction`s; `tests/conformance/TransactionModelTest.php` replays it against SQLite, MySQL
and PostgreSQL, which followed it without changes. A third model
(`packages/queue/specifications/outbox.qnt`) follows an order from its transaction through
deliveries, worker crashes and retries to a charge made once through `Inbox::once()`;
`tests/conformance/OutboxModelTest.php` replays it on the three databases, which followed it
without changes. A fourth model (`packages/queue/specifications/schedule.qnt`) describes
`schedule:run`; writing it showed that one failing task stopped every task after it each minute,
which is fixed, and the replay against the fixed code passes on the three databases. A fifth
model (`packages/database/specifications/leases.qnt`) describes leases, reuse and session
settings; it showed that a failed commit left a row-level security setting believed applied when
the server had undone it, which is fixed, and its replay passes on PostgreSQL. Fault injection
([phase-3-faults.md](research/evals/phase-3-faults.md)) fails each database operation of a request,
a job and a scheduled run in turn; they held everywhere, and extending the question to effects
after a commit showed that one failing `afterCommit()` callback cancelled the rest, which is fixed.
The trace reader stays in
`tests/conformance/Itf.php` rather than a `shirakaba/quint` package, until something outside the
repository replays a model. Next, when they are worth it:

- An evaluation of `Transition` and `shirakaba/state-machine` with graph checks and Mermaid and
  Quint exports; contracts and property-based tests (F §2); trace validation and concurrency.
- Fault injection into Redis, the mailer's transport and the HTTP client, when a component
  depends on them for correctness.
- Architecture examples using phpat and Deptrac in `verify` (V §5).

## Features for business applications

Added when Teams needs them (V §10), each with a working use case and regression tests there.

- OpenID Connect and JWKS verification
- A PSR-16 cache with locks
- Health checks
- Storage with partitioned paths
- Webhook verification
- Translation with a catalogue check, and an audit log
- Signed URLs

## Before the first stable release

- A compatibility and deprecation policy, a CHANGELOG, a PHP version policy and a supported-versions
  table (V §13).
- Release under the final name: split repositories per package and Packagist.

## Later or conditional

### Agent productivity, once models run

Its benefit is a lower cost for agents, which only model runs measure. Use recurring failures and
expensive steps from those runs to select experiments, and measure each tool on its own before
adding it to the default workflow.

- Typed test factories, then `ApplicationChecks` derived from declarations for unauthenticated
  access, invalid bodies, response contracts, state leaks and job idempotency (V §7).
- A wiring convention with feature folders listed in one builder, and `make:*` commands that edit
  explicit wiring through the AST, with dry runs, JSON output and no overwrites (M §3).
- `context <task>`, `check --changed`, `fix` and Rector sets for upgrades (M §9, §13–14).
- Task recipes installed through `agents:sync`, with a task-to-skill table and an evaluation for
  each recipe; task cards shared between evaluations and real work, with escalations recorded
  (M §15, §22).
- Entity sets bound to the request's connection, clock and scopes, if they reduce cost (M §6).

**Done when** each retained tool has a measured benefit on new features or maintenance tasks,
reported with its impact on safety, human intervention and complexity.

### Other

- WebSocket and gRPC as runtime packages (Swoole first for WebSocket, RoadRunner for gRPC).
- Attribute-based routing as a separate package, if it does not conflict with the wiring convention
  that generators edit.
- A compiled route table, if building large route tables under PHP-FPM needs it.
- Batches and chains of background jobs, when an application needs them.
- OpenTelemetry metrics.
- Effect envelopes on public extension points, and Steins as a blocking check, once Steins is
  released and can tell database reads from writes.
- A container that generates plain PHP, only if explicit wiring becomes the bottleneck.
- SMT-based checks of contract expressions or a restricted PHP subset, as a separate project if at
  all (F §9).

## Not planned

- General taint analysis: Psalm exists, and types cover the main cases.
- Proving that authorization policies are right for the business.
- Distributed transactions.
- Rebuilding Deptrac.
- A debug toolbar.
- A generic abstraction over formal tools while Quint is the only one.
