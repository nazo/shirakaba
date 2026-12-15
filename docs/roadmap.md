# Roadmap

Shirakaba is an experiment and has not been released. This page lists what exists, what the
evidence says so far and what comes next. The reasons behind each part are in the
[design documents](../packages/docs/design/README.md); what each completed phase delivered, how it
was measured and what it found is in the [evaluation records](research/evals/README.md).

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
  required scopes switched off, tenant tables and tables owned through them, permits, fields
  guarded by policies, network calls inside transactions, revealed secrets, APIs that bypass the
  framework, queries in loops and public API naming
  ([API naming](../packages/docs/design/14-api-naming.md))
- Quint models of the queue, transactions, the outbox, scheduled tasks and connection leases,
  replayed against the implementations, and fault injection into database operations
  (`tests/conformance`)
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
- A Composer repository on GitHub Pages, with every tag and `dev-main`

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

What analysis still cannot see, from Phase 2: a tenant condition compared with the wrong value, a
parent checked under another key or by the caller, inserts into a child table, SQL assembled at
run time, a field no policy guards, a guarded change through raw SQL or another function, and an
operation that only reads.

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

## Next

Phases 0 to 3 are done and recorded in the [evaluation records](research/evals/README.md#completed-phases).
In order:

1. **The first model baseline**, blocked until a model is available. Run an inexpensive model on
   the Level 1 to 3 tasks, with and without documentation, five times per configuration,
   including the API discovery and repair tasks (`discover-pagination`, `repair-query-loop`).
   Add a strong model and a local model once that run is stable. It answers the open rows of the
   table above, and gates the agent tools under "Later or conditional". CI keeps the tasks and
   their grading working meanwhile.
2. **Before the first stable release**: the policies on versions, deprecations and PHP versions,
   `CHANGELOG.md` and the supported-versions table in `SECURITY.md` exist (V §13). Split
   repositories and Packagist are not planned for now; the packages stay in the Composer
   repository on GitHub Pages. What remains of V §13: memory over long runs and a soak test, a
   devcontainer or compose setup, a deployment guide with health checks and zero-downtime
   migrations, a runbook from problem codes, and examples with third-party PSR-15 middleware.
3. **Verification, when it is worth it**:
   - Fault injection into Redis, the mailer's transport and the HTTP client, once a component
     depends on them for correctness.
   - An evaluation of `Transition` and `shirakaba/state-machine` with graph checks and Mermaid and
     Quint exports, once Teams has a lifecycle with more transitions than an order's open, paid and
     cancelled.
   - Contracts and property-based tests (F §2), trace validation and concurrency.
   - Architecture examples using phpat and Deptrac in `verify` (V §5).

## When an application needs them

Added when Teams needs them (V §10), each with a working use case and regression tests there.

- Tenancy: tenant context carried into jobs, cache and storage keys partitioned by tenant (with the
  PSR-16 package), composite foreign keys checked, and inserts into child tables checked (V §2).
- Side effects: an `Idempotency-Key` middleware that stores and replays whole responses, a
  `JobContext` for job handlers, and a runtime guard that makes mail and HTTP clients throw inside
  a transaction in tests (V §3).
- Consistency: `openapi:diff` to classify breaking API changes between releases, column lengths and
  precision in `SchemaCheck`, `#[MapsTo]` checks of DTO constraints against columns, and migration
  plans compared with the previous release's mapping (V §4).
- Features: OpenID Connect and JWKS verification, a PSR-16 cache with locks, health checks,
  storage with partitioned paths, webhook verification, translation with a catalogue check and an
  audit log, and signed URLs.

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
