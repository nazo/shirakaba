# Roadmap

Shirakaba is an experiment and has not been released. This page lists what exists and what is
planned; the reasons behind each part are in the [design documents](../packages/docs/design/README.md).

## Available

**Core and runtimes**

- PSR-7 messages and PSR-17 factories (`shirakaba/http-message`)
- Application builder, router, typed argument extraction, Problem Details with stable codes,
  request scope with cleanup, cancellation and deadlines, observer interface and test client
  (`shirakaba/core`)
- Runtimes for PHP-FPM, FrankenPHP worker mode, RoadRunner and Swoole, with a conformance suite
  that checks for state leaking between requests and for client disconnects
- Streaming bodies and Server-Sent Events (`shirakaba/streaming`)
- Lazy builds for PHP-FPM and a benchmark baseline (`docs/benchmarks/`)

**HTTP features**

- JSON bodies and responses mapped to DTOs, maps, optional fields and tagged unions (`shirakaba/json`)
- Constraint attributes (`shirakaba/validation`) and strict date and time types (`shirakaba/time`)
- HTML forms and uploads (`shirakaba/form`), sessions and CSRF protection (`shirakaba/session`,
  with database and Redis stores)
- Bearer authentication and JWT verification (`shirakaba/auth`), CORS, trusted proxies, allowed
  hosts and canonical origins
- Rate limits with 429 and RateLimit headers (`shirakaba/rate-limit`)
- An SSRF-safe PSR-18 HTTP client (`shirakaba/http-client`)
- OpenAPI 3.1 generated from route metadata, including typed event streams and hub channels
  (`shirakaba/openapi`)
- Logging and OpenTelemetry tracing observers

**Data**

- Database access with pooled, leased and reusable connections, reader and writer capabilities,
  several databases, read replicas, statement time limits and row-level security settings
- A typed query builder, an ORM with readonly entities, relations loaded into projections and
  required scopes, migrations with diff and lint, and an opt-in result cache
- The database packages work without the framework; `shirakaba/database-bridge` connects them

**Background work and integration**

- Console commands, background jobs on the database or Redis, scheduled tasks
- Publish/subscribe on PostgreSQL or a Mercure hub, with typed hub events
- Mail over SMTP with templates and sending through the queue
- HTML pages from templates that escape by context (element content, attributes, URLs) and refuse
  values in scripts, styles and event handlers, with includes and a `Page` response
- A small Redis client

**Tooling**

- PHPStan rules: long-running safety, no writes in GET and HEAD handlers, explicit clocks, ORM
  queries, required scopes, queries in loops
- Documentation for coding agents (`shirakaba/docs`, `agents:sync`, `llms.txt`, error and problem
  pages, Skills, introspection commands) and agent evaluation tasks (`tools/evals/`)
- Steins as a pinned, non-blocking CI job
- PHPStan bleeding edge and unused code detection, dependency checks of every package, mutation
  testing of the security packages as a non-blocking CI job, and Mago as the formatter
- A Composer repository on GitHub Pages until the packages are published on Packagist

## Planned

Shirakaba's aim is to lower the cost of *verifying* code, now that coding agents lower the cost of
writing it: mistakes should be hard to write, caught by machines when written, and fixable without
much reasoning, so that inexpensive models succeed too. The reasons and alternatives behind the
items below are in three research notes:

- [verification and adoption](research/2026-12-verification-and-adoption.md) (§V below)
- [formal methods](research/2026-12-formal-methods.md) (§F)
- [inexpensive models](research/2026-12-cheap-models.md) (§M)

Work is measured before it is kept: each change aimed at agents is compared against a baseline of
the evaluation environment, one change at a time, and dropped when it does not lower the cost of a
correct and safe change.

### Phase 0: measure, and fix what is wrong today

- **A trustworthy evaluation environment** (M §18):
  - runs in disposable containers, with packages installed from archives rather than symlinks, so
    solutions, hidden tests and (for the no-documentation variant) documentation are unreachable;
  - grading after restoring the PHPStan and test configuration;
  - timeouts, parallel runs, and token and cost capture through the agent's output or a proxy;
  - recording of failure causes;
  - committed results;
  - `evals:reference` in CI.
- **Evaluation tasks at three levels**, each with hidden acceptance and security tests:
  - adding an endpoint, a column, an authorized update, a tenant-scoped read, a transactional
    operation and a job;
  - fixing an analysis error.
- **A baseline** with a strong, an inexpensive and a local model, several runs each, with and without
  the documentation.
- **Defects found in the surveys**:
  - `Entities::update()` and `patch()` do not check `ScopeOnInsert::admits()`;
  - row-level security settings are not applied to replica connections;
  - query cache keys ignore session settings;
  - the guide's tenant middleware and idempotent job examples are wrong;
  - nothing turns a session login into an `Authentication`;
  - the evaluation template lacks the `openapi` command;
  - evaluation tests accept either of two statuses;
  - `RequiredScopeRule` misses `forceDelete()`;
  - nested `retries` are silently ignored.
- **Safe defaults** (V §1, M §7):
  - `SessionMiddleware` requires an explicit CSRF decision;
  - worker runtimes refuse connections that are not reused;
  - raw SQL is typed `literal-string`.
- **Determinism seams** (F §4):
  - a `Random\Randomizer` wherever randomness is used;
  - a monotonic clock;
  - generated IDs;
  - a transport seam for the HTTP client;
  - a PHPStan rule for ambient randomness.
- **Effect labels and semantic events** (V §3, F §7):
  - `io.net.http` and labels for the mail, Redis and Mercure clients;
  - observer events for transaction boundaries and queue operations.

### Phase 1: foundations

- **API consistency, as one breaking change before the release** (M §2), checked by a PHPStan rule
  over the packages:
  - one set of read verbs (`fetchAll`, `fetchOne`, `fetchValue`, `find`, `get`);
  - projections named apart from `Insert::into`;
  - bulk `updateAll` and `deleteAll`;
  - the connection argument always after the subject;
  - `get` always throws;
  - `of` only for constructing values.
- **A naming guideline** and a checklist for new public APIs.
- **An API index with signatures** generated through PHPStan's reflection (`api.json`, `api.md`), and
  `api search`, `api describe` and `api example`, version-matched by construction (M §11).
- **Verified documentation** (M §16): examples included from checked files, labelled pseudo-code, and
  shell commands run in CI.
- **Errors that say how to fix them** (M §12):
  - a fix page for every build-time error and Shirakaba PHPStan rule;
  - `tip()` with the installed path;
  - `explain <code>`;
  - a repair class (mechanical, choice or decision);
  - root causes listed first.
- **Skills as recipes**, installed by `agents:sync` with a task-to-skill table, each one also an
  evaluation task (M §15).
- **Access declarations on every route** (V §1):
  - `->public()`, an `#[Authenticated]` parameter, or middleware that declares access;
  - shown in `describe()`, `routes` and OpenAPI with 401 and 403.
- **A `Transaction` type** for code that must run inside a transaction, and a `Writer` that knows its
  database (V §3).
- **`Secret` and typed environment access** (`Env`) (V §6, design 01).
- **Banned APIs** that bypass the framework's safe abstractions, with per-application allow-lists
  (V §5).
- **`verify`** (V §8, F §13):
  - aggregates the existing checks with scoped verdicts, never a bare PASS;
  - text, JSON, SARIF and GitHub annotations;
  - a **guardrail manifest** that makes any weakening of analysis, tests, scopes, access declarations
    or specifications a reviewable diff (V §9, M §23).
- **Quint proof of concept** on the queue contract shared by the database, Redis and in-memory
  queues (F, minimal proof of concept):
  - a model with invariants;
  - model-based traces replayed against all three implementations.

### Phase 2: what only Shirakaba offers

Each item is kept only if the evaluation supports it.

- **Authorization**: an `#[Authorize]` extractor and `Permit` types that only policies create (V §1).
- **Tenancy kit** (V §2):
  - `withoutScope` limited to configured namespaces;
  - tenant context carried into jobs;
  - partitioned cache and storage keys;
  - checks for composite foreign keys.
- **Side effects and transactions** (V §3):
  - a rule against irreversible effects inside transactions, and a runtime guard for tests;
  - `Inbox::once()`, a job context, and an `Idempotency-Key` middleware.
- **Tests derived from declarations** (`ApplicationChecks`, V §7):
  - unauthenticated access;
  - invalid bodies;
  - response contracts;
  - state leaks;
  - idempotent jobs.

  Typed test factories come first.
- **Code generation** (M §3):
  - a wiring convention (feature folders listed in one builder);
  - `make:*` commands that edit explicit wiring code through the AST, with dry runs, JSON output and
    no overwrites.
- **Task context, local checks and fixes** (M §9, §13, §14):
  - `context <task>`, `check --changed` and `fix` over existing tools;
  - Rector sets for upgrades.
- **Entity sets bound to the request's connection, clock and scopes**, if measurement shows they
  lower cost (M §6).
- **Task cards** shared by evaluation tasks and real work, with escalation reported as data
  (M §22).
- **`shirakaba/quint`** if the proof of concept pays off (F §5, §6):
  - an ITF reader and a PHPUnit harness with shrinking;
  - `Transition` and `shirakaba/state-machine` with graph checks and Mermaid and Quint exports.
- **Consistency checks** (V §4):
  - column types and lengths in `entities:check`;
  - `openapi --check` and `openapi:diff`;
  - migration lint that reads the mapping.

### Phase 3: evidence and depth

- A reference application (organisations, projects, tasks; orders, payments and inventory), grown
  with each feature (V §11, F §15).
- **Comparisons with Laravel and Symfony** (V §12, M §21):
  - bug injection without agents;
  - agent tasks in realistic and in controlled settings.
- **More formal methods** (F §7, §8, §11):
  - trace validation;
  - concurrency and fault harnesses;
  - models of the connection, outbox and schedule.
- Contracts and property-based tests, after the Quint proof of concept (F §2).
- Architecture examples (phpat, Deptrac) included in `verify` (V §5).

### Features for business applications

Alongside the phases (V §10):

- OpenID Connect and JWKS verification.
- A PSR-16 cache with locks.
- Health checks.
- Storage with partitioned paths.
- Webhook verification.
- Translation with a catalogue check, and an audit log.
- Signed URLs.
- An application template for `composer create-project`.

### Before the first stable release

- A compatibility and deprecation policy, a CHANGELOG, a PHP version policy and a supported-versions
  table (V §13).
- Release under the final name: split repositories per package and Packagist.

### Later or conditional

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

### Not planned

- General taint analysis: Psalm exists, and types cover the main cases.
- Proving that authorization policies are right for the business.
- Distributed transactions.
- Rebuilding Deptrac.
- A debug toolbar.
- A generic abstraction over formal tools while Quint is the only one.
