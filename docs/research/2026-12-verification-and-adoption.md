# Verification and adoption survey (2026-12)

Input for making Shirakaba a framework that lowers the cost of *verifying* code, now that coding
agents lower the cost of writing it. Shirakaba should not only help agents write correct code; it
should let static analysis and CI catch the code they get wrong. This note records what exists, what
is missing, and a proposed order of work. It is not a decision; design documents follow from it.

Terms used for every guarantee below:

- **Static**: PHPStan or the type system proves it without running the code. Known escapes are named.
- **Build time**: `AppBuilder::build()` or a console command reads the application's declarations and
  checks them deterministically. Configuration is code, so this is nearly as strong as static
  analysis and has almost no false positives. It is where Shirakaba is strongest.
- **Runtime**: a guard or assertion stops the mistake when it runs.
- **Heuristic**: a warning that can miss cases or report correct code.

## Findings to fix first

Found while surveying; each is small.

| # | Problem | Where |
|---|---|---|
| 1 | `Entities::update()` and `patch()` do not call `ScopeOnInsert::admits()`. The WHERE clause is scoped, but the SET can move a row's tenant column to another tenant. | `packages/orm/src/Entities.php` |
| 2 | Row-level security settings are applied to one `Database`'s connection only. Readers for GET and HEAD go to the replica, which does not get them. With the guide's `NULLIF` policy this hides rows rather than leaking them. | `packages/database-bridge/src/RequestDatabase.php` |
| 3 | The guide's `TenantSetting` middleware calls `$scope->find(User::class)`, but `BearerAuthentication` registers `Authentication`; as written the setting is never applied. | `packages/docs/guide/06-database.md` |
| 4 | The guide's idempotent job inserts the "sent" key (autocommitted) before sending. If sending fails, the retry sees the key and the mail is never sent. | `packages/docs/guide/14-background-jobs.md` |
| 5 | Design 01 says environment variables are read through typed accessors; no such class exists, and examples use `(string) getenv()`. | `packages/docs/design/01-principles.md` |
| 6 | Query cache keys do not include session settings. An application that filters by RLS alone, with no tenant in the SQL, shares cache entries between tenants. | `packages/query-cache/src/QueryCache.php` |

Also missing as a prerequisite for the authentication work: nothing turns a session login into an
`Authentication`, so `#[Authenticated]` does not work with sessions unless the application writes
its own middleware.

## 1. Authentication and authorization

### Current state

| Item | State | Where |
|---|---|---|
| Bearer and JWT authentication | Done | `auth/src/BearerAuthentication.php`, `JwtVerifier`, `TokenVerifier` |
| Authenticated user as a type | Partial | `#[Authenticated] User $user` (`AuthenticatedResolver`): 401 without a principal, 403 for a principal of another class. The principal is any `object`. |
| Session login producing a principal | Missing | the guide stores `$session->set('user', ...)` by hand |
| Every route declares whether it needs authentication | Missing | `RouteDefinition` and `RouteDescription` carry no access information; a route protected by middleware looks public in `describe()`, `routes` and OpenAPI |
| Authorization (policies, permissions, roles) | Missing | 403 only from `HttpFailure::forbidden()`; `insufficient_scope` is accepted by `challenge()` but unused |
| Admin-only operations | Partial | only by principal class (`Admin` vs `User`) |
| Explicit exceptions (public endpoints, system work, jobs) | Partial | jobs and commands get a fresh scope from `ScopedWork`; there is no type for a system actor |

Tests: `auth/tests/AuthenticationTest.php`, `auth/tests/JwtVerifierTest.php`,
`session/tests/SessionTest.php`. Design: `packages/docs/design/09-security.md`, which does not
cover authorization.

What is guaranteed today: a handler with an `#[Authenticated]` parameter answers 401 without
credentials. A route that forgot authentication, or any missing authorization, is not detected.

### Proposal

1. **Access declarations on every route (build time).** A route must have an `#[Authenticated]`
   parameter, be marked `->public()`, or sit under middleware implementing `DeclaresAccess` (per
   route or group). `build(strict: true)` and `verify` fail for an undeclared route.
   `RouteDescription` gains `access`, used by `routes --json`, OpenAPI (`security`, 401 and 403)
   and `verify`. This proves that every route was *declared*, not that the declaration is right.
   Cost is small and false positives are near zero; it is the highest-value item in this note.
2. **`SessionAuthentication` middleware** that registers an `Authentication` from the session, so
   both login styles reach the same principal.
3. **Authorization as types.**
   - *Declared extractor (build time and runtime).* `#[Authorize(EditProject::class)] Project $project`
     loads the entity by its path key with the required scopes, runs the policy, and gives 403, or
     404 when it does not exist. The policy is part of the route description, so `verify` can count
     unsafe-method routes that take an authorized argument.
   - *Permit type (static).* `Permit<TResource, TAbility>` with a private constructor, created only
     by a policy. Application services that take `Permit<Project, Edit>` cannot be called without
     authorization; PHPStan generics prove it (PHP has no runtime generics). The framework supplies
     the type and PHPStan support; whether services require it is the application's choice.
   - *Unauthorized writes (heuristic).* For entities marked `#[RequiresAuthorization]`, a PHPStan
     rule warns when `Entities::update`, `patch` or `delete` gets a value that did not come from a
     `Permit` or an `#[Authorize]` parameter. Data flow cannot be followed completely, so this is a
     warning.
   - Rejected: requiring a `Permit` in the ORM API itself, which would burden applications that do
     not authorize per resource.
4. **Sensitive reads.** Fields marked `#[Sensitive(ability)]` on DTOs and projections, with a
   heuristic rule for filling them without a `Permit`. Lower priority than the `Secret` type (§6).
5. **Admin-only code.** Principal classes already separate admins. "Classes in `App\Admin` are
   called only from handlers whose principal is `Admin`" is a dependency rule (§5, static). Steins
   could express it as an effect once it is released.
6. **Explicit exceptions.** `->public()`, a `SystemActor` principal for jobs and commands, and
   `#[Unauthenticated(reason: '...')]`, all listed with their reasons by `verify`.

Effort: items 1 and 2 small, item 3 medium. Runtime overhead: none beyond today (declarations are
checked at build time). Differentiation: large; Laravel's gates and policies and Symfony's voters
cannot detect a missing check. Prerequisite for §2, §7 and §8.

## 2. Multi-tenant isolation

### Current state

| Item | State | Where |
|---|---|---|
| Tenant-owned vs shared data | Done (ORM) | `#[RequiredScope(InTenant::class)]`, `orm/src/Scope.php`, `ScopeOnInsert` |
| Scope on reads and keyed writes | Done (runtime and static) | `EntityQuery::effective()` throws `ScopeMissing`; `phpstan/src/RequiredScopeRule.php` |
| Inserts | Done | `insert()` and `insertAll()` check `admits()`; `upsert()` refuses scoped entities |
| Updates moving a row to another tenant | Missing (finding 1) | |
| Relations, `whereHas()`, `load()` | Done | the related entity's scopes are passed on (`Mapping/Loader.php`) |
| Plain query builder | Out of scope | `query/` has no scopes; RLS is the documented defence |
| Row-level security | Done (PostgreSQL) | `database/src/Connection.php` `setSetting()`; `DISCARD ALL` on reuse |
| Cache keys | Partial (finding 6) | |
| Storage paths | No storage package | |
| Tenant in jobs and events | Missing | only `traceparent` is propagated (`queue/src/TraceContext.php`) |
| Leaks in long-running processes | Done | `RequestScope`, the conformance suite, `NoSharedMutableStateRule`, `NoStateInAppScopedObjectRule` |
| Explicit cross-tenant access | Partial | `withoutScope(InTenant::class)`, one class at a time, but not audited or restricted |
| Automatic tests | Missing | |

`RequiredScopeRule` does not follow chains split across variables or functions, vague types such as
`list<Scope>`, spread arguments, or `EntityQuery::forceDelete()`; the runtime check still catches
them. Tests: `orm/tests/ScopeTest.php`, `phpstan/tests/RequiredScopeRuleTest.php`,
`database/tests/SessionSettingTest.php`, `database-bridge/tests/ConnectionReuseTest.php`.

### Proposal

An opt-in tenancy kit: nothing here applies to applications without tenants.

1. Fix findings 1, 2, 3 and 6.
2. **Allow-list for `withoutScope` (static).** A PHPStan parameter names the namespaces that may
   switch a scope off (`App\Admin`, `App\Batch`); anywhere else is an error. `verify` lists every
   use.
3. **Cross-tenant associations (schema and runtime).** The strongest defence is a composite foreign
   key, `(tenant_id, project_id)` referencing `projects (tenant_id, id)`. Support it in migrations
   and `SchemaDiff`, and make `entities:check` warn when a relation between two scoped entities has
   no such key. This is stronger than static tracking and costs nothing at runtime.
4. **Raw SQL (heuristic, with RLS behind it).** A PHPStan rule reports and counts direct `query/`
   access to tables of scoped entities. On PostgreSQL, RLS is the last line of defence.
5. **Context propagation (runtime and heuristic).** Generalise `TraceContext` into a
   `ContextPropagator`: the tenant is stored beside the payload and restored into the job's scope
   by `JobRunner`. A rule warns when a job handler touches scoped entities but has no way to receive
   a tenant.
6. **Cache and storage (structural).** The planned PSR-16 package offers `PartitionedCache(Partition)`,
   which puts a partition into every key; `PartitionedStorage` does the same for paths. The banned
   API rule (§5) reports a plain PSR-16 cache handed to application code.
7. **No framework tenant ID type.** Applications pass their own value object to scopes and partitions,
   so the framework does not impose a tenancy model.
8. **Tests.** A recipe to run the whole suite against PostgreSQL with RLS enforced, and a
   `StatementLog` assertion that statements on scoped tables carry the tenant condition (heuristic).

Effort: items 1 and 2 small, 3 to 6 and 8 medium. Differentiation: large; Laravel's global scopes can
be removed without notice and Symfony has no standard mechanism.

## 3. Transactions and side effects

### Current state

| Item | State | Where |
|---|---|---|
| Transactions | Done | `Writer::transaction(Closure, retries)`, savepoints for nesting, retries only on `TransientFailure` for the outermost transaction (`database/src/Connection.php`) |
| After-commit callbacks | Done | `Writer::afterCommit()`; dropped on rollback, run synchronously after commit |
| Transactional outbox | Done | `DatabaseQueue::push()` inserts with the caller's `Writer`; `mailer-queue` and PostgreSQL pub/sub are tied to the commit |
| Redis queue | Done (after commit) | a crash between commit and push loses the job (documented) |
| Retry policy | Done | `queue/src/RetryPolicy.php`, `PushOptions::maxAttempts`, `JobFailed` |
| Idempotency keys | Partial | the queue's `uniqueKey` is unique only while waiting or running |
| Inbox, HTTP `Idempotency-Key` | Missing | |
| Optimistic locking | Done | `#[Version]` → `StaleEntity` → 409 |
| "Requires a transaction" | Missing | the opposite exists: the rate limit and session stores refuse to run inside one |
| External effects inside a transaction | Not detected | `HttpClient` is tagged `io`; SMTP, Redis and Mercure have no purity tags |
| Several databases | Not protected | `DatabaseQueue::push()` does not check which database the `Writer` belongs to |
| `retries` on a nested call | Silently ignored | |

Design: `packages/docs/design/10-background-work.md` names the outbox and at-least-once delivery;
`packages/docs/design/08-database.md` does not describe transaction semantics.

### Proposal

1. **A `Transaction` type (static).** `transaction()` passes its closure a `Transaction`, a subtype of
   `Writer`. Code that needs a transaction takes `Transaction $tx` and cannot be called outside one.
   No runtime cost; the best cost-to-value item in this section.
2. **Effect labels.** Tag `HttpClient` `io.net.http` and the SMTP, Redis and Mercure clients in
   Steins' vocabulary, and keep a list of irreversible effects.
3. **`SideEffectInTransactionRule` (static, limited).** Inside a closure passed to `transaction()`, or
   a method taking `Transaction`, a direct or one-level call to an irreversible effect is an error,
   except inside `afterCommit()` or through the outbox (`Jobs::push`, `QueuedMailer`). Deeper calls
   wait for Steins' effect inference.
4. **Runtime guard.** An option, for tests and development, that makes `SmtpTransport` and
   `HttpClient` throw while the request's connection is in a transaction. Catches what the rule
   misses; off in production.
5. **Retries.** Rule 3 also covers closures with `retries > 0`. A nested call with `retries` throws
   instead of ignoring it.
6. **Several databases.** A `Writer` knows its `Database`; `DatabaseQueue::push()` and similar code
   throw for a `Writer` of another database (runtime). Typed named databases (`AnalyticsWriter`) are
   documented as an application option.
7. **Inbox and idempotency.** `Inbox::once(Transaction $tx, string $key, Closure $work)` inserts the
   key and does the work in one transaction, which fixes finding 4. Job handlers receive a
   `JobContext` (job ID, attempt). An `Idempotency-Key` middleware for HTTP (stored in the database,
   replaying the first response) is a medium item with strong demand.
8. **Tests.** `JobTester::assertIdempotent()` runs a job twice and compares the database (§7).

Effort: items 1 and 6 small; 2, 3, 4 and 7 medium. Differentiation: large; Laravel's after-commit
dispatch is optional and nothing detects mail sent inside a transaction.

## 4. Database, PHP and OpenAPI consistency

### Current state

| Item | State | Where |
|---|---|---|
| Column names and value types in ORM queries | Done (static) | `phpstan/src/EntityQueryRule.php`, constant strings only |
| Mapping vs live schema | Partial | `entities:check` / `orm/src/SchemaCheck.php`: missing tables and columns, nullability; types and lengths are not compared |
| Generated migrations | Partial | `orm/src/SchemaDiff.php` / `db:diff --check`: additions only |
| Raw SQL result types | Partial | `SelectResultTypeExtension`: shapes, values stay `mixed` |
| Validation vs column length | Missing | `validation/src/Length.php` is never compared with the column |
| Enums | Partial | stored by value without a CHECK constraint; inline `enum` in OpenAPI |
| Response DTOs vs OpenAPI | Partial | bodies come from `#[JsonResponse]`; a handler returning `Json` without it is documented as "any JSON value" with no warning |
| Actual responses vs OpenAPI | Example only | `examples/tasks/tests/TaskApiTest.php` |
| API compatibility | Missing | |
| Stale generated files | Example only | no `openapi --check` for applications |
| Migration lint | Done | `migrations/src/Linter.php`: drops, renames, NOT NULL without default, indexes and foreign keys on existing tables, raw SQL |

### Proposal

1. **`entities:check` compares types, lengths, precision, sign and enum values (build time, needs a
   database).** It reads `information_schema` per dialect. To avoid false positives, only columns
   declared with `#[Column(type, length)]` are compared strictly; others use a compatibility table
   (an `int` property on a BIGINT column is fine).
2. **DTO-to-column checks only where declared (static).** An optional `#[MapsTo(Entity::class, 'column')]`
   on a DTO field compares `Length`, nullability and ranges with the column. Undeclared fields are
   not checked, because DTOs and columns often do not correspond one to one.
3. **OpenAPI.** `--strict` warns about routes that return `Json` without `#[JsonResponse]`; later, a
   typed `JsonOf<T>` lets the return type decide the body (static). `openapi --check` detects a
   stale committed document in applications.
4. **Response contracts (tests).** A `TestClient` mode that validates every response against its
   declared schema (development dependency only), standardising what the example application does.
   Existing tests become contract tests.
5. **API compatibility.** `openapi:diff old.json new.json` classifies breaking changes: removed
   paths or fields, newly required request fields, response enums that grew, changed types. The
   generated subset of OpenAPI is small enough for an in-house implementation; oasdiff in CI is a
   stopgap.
6. **Migrations.**

   | Check | Verdict | How |
   |---|---|---|
   | Dropping or renaming a column the mapping still uses | Provable | lint reads the ORM mapping |
   | NOT NULL on an existing table without a default | Provable (exists) | |
   | Type changes, removed enum values | Not yet | `Blueprint` has no alter operation; lint it when one is added |
   | Old release still works during a rolling deploy | Partly provable | compare with a snapshot of the previous release's mapping: both N−1 and N must be able to read the schema. This mechanises expand and contract |
   | Long locks | Warning only | depends on engine, version and data volume; optional row counts from `--database` |
   | Data loss | Provable for drops (exists) | narrowing types needs the alter operation first |

Effort: items 1, 3 and 4 medium; 5 medium; the snapshot comparison in 6 medium to large.
Differentiation: medium to large, because OpenAPI is generated from code and the mapping is typed.

## 5. Application architecture

### Current state

Nothing application-specific. `NoSharedMutableStateRule` and `NoStateInAppScopedObjectRule` check
runtime safety, not architecture.

### Proposal

- **Leave to existing tools:** layer and module dependency directions, cycles, public API vs
  internals. Recommend phpat (rules run inside PHPStan) or Deptrac, with example configurations for
  layered, DDD, modular monolith and vertical slice applications. Rebuilding them has little value.
- **Provide in Shirakaba**, because only the framework knows them:
  - *Banned APIs (static).* A default set in `shirakaba/phpstan`, with per-application allow-lists:
    `new PDO`, `curl_*`, `file_get_contents()` on URLs, `mail()`, `$_SESSION`, `session_start()`,
    `header()`, `setcookie()`, `echo` and `exit` in handlers, `getenv()` outside wiring, and
    constructing `DateTime` directly (extending `NoAmbientClockRule`).
  - *No infrastructure built outside wiring.* `new HttpClient` or `new RedisClient` in handlers or
    domain code is reported unless the namespace is configured as wiring.
  - *Capability types per layer.* "This namespace may not take a `Writer`, `Transaction` or
    `Permit`", generalising the Reader/Writer split; the types from §1 and §3 become layer rules.
- **`verify` imports phpat or Deptrac results** (§8).

Effort small to medium; differentiation medium, larger together with §9.

## 6. Sensitive data and data flow

### Current state

- Unexpected exceptions become a bare 500 (`core/src/Http/Failure.php`), and observer events never
  carry paths, queries, cookies or `Authorization` (`core/src/Observe/RequestSummary.php`).
- `#[\SensitiveParameter]` is used in five places; `JwtKey::hmac()` is not marked.
- There is no secret type, no redaction and no debug mode. `LoggingObserver` logs exception
  messages as they are.

### Proposal

1. **A `Secret` type (structural).** `__toString`, `__debugInfo`, `__serialize`, `jsonSerialize` and
   `var_export` redact or throw; only `reveal()` returns the value. `JsonMapper` and OpenAPI refuse
   DTOs containing a `Secret` at build time. It belongs in core as a dependency-free value class so
   the mailer, Redis client, auth and pub/sub packages can use it.
2. **Revealed values (heuristic).** A PHPStan rule warns when the result of `reveal()` goes straight
   into a logger, a span attribute, an exception message or a response DTO (one level of flow).
3. **SQL injection (static).** Type the SQL arguments of `Reader::fetch*` and `Writer::execute` as
   `literal-string`. PHPStan proves it without a taint analyser. The same applies to template names,
   redirect targets and header names.
4. **Logging.** An option for `LoggingObserver` to omit exception messages; `verify` checks
   `zend.exception_ignore_args=1`.
5. **Taint analysis.** PHPStan has no general taint analysis; Psalm does. Shirakaba prevents leaks
   structurally with types (`Secret`, `literal-string`, typed DTOs) and documents Psalm for those
   who want general taint analysis. Maintaining support for two analysers is not worth it.

Effort small to medium. Differentiation medium; adoption value large (audits).

## 7. Tests the framework derives

### Current state

`core/src/Testing/TestClient`, `database-bridge/src/Testing/StatementLog`,
`mailer/src/Testing/RecordingMailer`, `queue/src/Testing/InMemoryQueue`,
`console/src/Testing/ConsoleTester` and `database/src/Testing/TestDatabases` exist. The runtime
conformance suite (`tests/conformance/`) is internal. Nothing derives tests from route metadata;
there are no factories, no property-based or fuzz tests. Mutation testing covers only the
framework's security packages.

### Proposal

An `ApplicationChecks` trait that derives tests from `ApplicationDescription` and the declarations
in §1, so an application adds one class:

```php
final class ApplicationChecksTest extends TestCase
{
    use ApplicationChecks; // the application provides app(), principals() and, optionally, fixtures
}
```

| Check | Source | Effort for the application |
|---|---|---|
| Protected routes without credentials → 401 | access declarations; path values generated from parameter types and constraints | none |
| Insufficient rights → 403 or 404 | `#[Authorize]` routes | one principal without rights |
| Another tenant's resource → 404 | fixtures for two tenants | some |
| Invalid bodies → 400 with problem codes | JSON Schema: wrong types, missing required fields, boundaries ±1, with a fixed seed and no dependency | none (lightweight property-based testing) |
| Responses match OpenAPI | §4.4 | none |
| State leaks | the same `Application` serves GETs for two principals in turn; neither sees the other's data | none (GET only) |
| Rollback on exceptions | `FaultInjectingDatabase` fails the Nth statement | some |
| External failures | failing transports for `HttpClient` and the mailer | some |
| Duplicate jobs, idempotent retries | `JobTester::assertIdempotent()` | some |
| Order dependence | `executionOrder="random"` in the application template | configuration |

Typed factories generated from the entity mapping are a prerequisite (§10). Contract testing with a
TypeScript client is part of §11. For mutation testing, an Infection example for applications is
enough.

Effort medium to large. Differentiation: among the largest; coverage grows from declarations
instead of from more test code.

## 8. One verification report

### Current state

Separate commands exist: `routes`, `entities:check`, `db:lint`, `db:diff --check`,
`openapi --strict`, `templates:check`, `agents:sync --check`. There is no aggregate command and no
SARIF output (only Infection writes GitHub annotations).

### Proposal

- A `shirakaba/verify` package. The application passes its builder, databases and templates in a
  `verify.php`, as configuration is code. Other packages are suggested; a missing one makes its
  section UNCHECKED.
- Each section reports the scope (42 routes, 18 entities, 20 tables), the evidence (which check or
  rule, its code and documentation page), what was not covered and why ("4 raw SQL sites not
  analysed"), explicit exceptions with reasons (`->public()`, `withoutScope`, `#[Unauthenticated]`),
  suppressed or disabled rules (§9), what needs runtime checks, and the locations of problems.
- No bare PASS, which reads as "proven safe". Verdicts state their scope:

  ```text
  DECLARED   Authentication       42/42 routes (5 public, listed)
  CHECKED    Tenant scopes        118 ORM queries; 4 raw SQL sites not analysed
  PARTIAL    Sensitive data       Secret type used; no data-flow proof
  UNCHECKED  Business invariants  out of scope
  ```

- PHPStan is not re-implemented: `verify` reads `phpstan analyse --error-format=json` and
  `phpstan dump-parameters --json`.
- Formats: text; JSON, which doubles as the format for agents (`code`, `docs`, `fix_hints`,
  `file:line`); SARIF 2.1 for GitHub code scanning; GitHub Actions `::error file=...` annotations.

Effort medium. Build the skeleton early and add sections as declarations arrive; its value grows
with each.

## 9. Guardrails against weakening

### Current state

PHPStan runs at level max with no ignores and no baseline, but nothing checks that this stays true:
`tools/monorepo/src/Validator.php` checks only `composer.json`. There is no CODEOWNERS file.

### Proposal

Make any weakening of the guardrails a diff of one file.

1. **A guardrail manifest.** `verify --guardrails` writes a deterministic `guardrails.lock.json`,
   committed with the code. It records:
   - PHPStan's effective configuration: level, strictness flags, `ignoreErrors`, `excludePaths`,
     enabled rules;
   - counts of `@phpstan-ignore`, `@var` overrides, `mixed`, explicit casts, `withoutScope`,
     `->public()`, `#[Unauthenticated]`, side-effect exceptions and banned-API allow-list entries.
2. **CI fails** when the generated manifest differs from the committed one, so guardrails cannot
   loosen as a side effect of an application change.
3. **Human review** of `guardrails.lock.json`, `phpstan*.neon`, `.github/` and the scripts in
   `composer.json` through CODEOWNERS and branch protection.
4. **Weakened tests (heuristic).** Report fewer assertions or new `markTestSkipped` calls in changed
   tests; recommend Infection on changed code (`--git-diff-filter`).

What the framework cannot guarantee: an agent that can change the whole repository can change the
manifest and the CI configuration too. Enforcement belongs to branch protection, required checks,
CODEOWNERS and agent tokens without write access to `.github/`. Shirakaba detects and shows; GitHub
enforces. The documentation should say so.

Effort small to medium. Differentiation large; it answers the agent-era problem directly.

## 10. Features business applications expect

| Feature | State | Proposal | Priority |
|---|---|---|---|
| OAuth 2.0 / OpenID Connect client | Missing | `shirakaba/oidc`: authorization code with PKCE, JWKS fetching and caching; covers Cognito, Entra ID and Google; reuses the JWT verifier | High |
| Tokens from external identity providers | Missing (design 09: out of scope) | an official `TokenVerifier` that fetches JWKS | High |
| S3-compatible storage | Missing | a `Storage` interface, a local implementation, and S3 through a small SigV4 implementation (with presigned URLs) or a Flysystem adapter; partitions from §2 | Medium |
| File uploads | Done | `form` (size, types) | — |
| Cache (PSR-6/16) | Planned | PSR-16 is enough; Redis and database stores | High |
| Distributed locks | Missing | with the cache package (Redis, database advisory locks) | Medium |
| SQS and other cloud queues | Missing | a `Queue` adapter, later | Low |
| Scheduled tasks | Done | `queue/src/Schedule.php` | — |
| Webhooks | Missing | receiving: HMAC, timestamp tolerance, replay protection with the inbox (§3); sending: through the queue, signed | Medium |
| Fixtures, factories, seeders | Missing | typed factories (prerequisite for §7) | High |
| Typed environment and configuration | Missing (finding 5) | `Env::string()`, `int()`, `secret()` (§6); `.env` loading as an optional development aid | Highest |
| Translation | Partial (localised templates) | ICU MessageFormat (ext-intl), with a PHPStan check for keys missing from the catalogue | Medium |
| Audit log | Missing | `AuditTrail`, written in the same transaction, recording the principal and the `Permit` | Medium |
| Health, readiness, liveness | Missing | small handlers (database ping) | High (small) |
| Graceful shutdown | Partial (console and queue) | HTTP is the server's job; document it | Low |
| Debugging and profiling | Missing | `Server-Timing` and a development observer; a toolbar is out of scope | Low |
| WebSocket, gRPC | Planned | as in the roadmap | Low |

Other barriers when moving from Laravel or Symfony: URL generation from route names, signed URLs
(email verification, invitations), encrypted cookies and sealed values, HTTP caching (ETag and 304),
pagination, redisplaying form errors in HTML, and an application template for
`composer create-project`, which shapes the first experience.

## 11. Reference application

- An organisation / project / task SaaS in `examples/`, grown with each feature so that it doubles as
  the acceptance test of new work.
- It shows the access declarations, RLS with composite foreign keys, the outbox, the inbox and the
  `Transaction` type, a TypeScript client generated from OpenAPI with a staleness check in CI,
  OpenTelemetry, a sample `verify` report, `AGENTS.md` and Skills.
- It is the baseline for the bug-injection comparison in §12.
- Start once §1 and §2 have landed (medium to large).

## 12. Measuring against other frameworks

`tools/evals/` has four tasks (`fix-build`, `greet-endpoint`, `note-entity`, `welcome-job`), judged by
PHPStan and hidden tests, with and without the bundled documentation. No other framework is compared
and no results are committed.

Two stages:

1. **Bug-injection detection (no agent; cheap and reproducible).** The same small application (5 to 8
   endpoints, multi-tenant) in Laravel, Symfony and Shirakaba. Twelve bug patches: removed
   authentication, removed authorization, removed tenant condition, a write in a GET handler, mail
   inside a transaction, shared mutable state, a leak between requests, a query in a loop, a
   schema/type mismatch, a logged secret, a forbidden module dependency, a breaking API change. Each
   patch is applied and the question is whether CI fails. Three configurations: defaults; PHPStan at
   max with Larastan or the Symfony extension; plus Psalm taint analysis. Also record false
   positives on the unmodified applications and run times.
2. **Agent tasks.** Extend the existing runner to record success rate, fix rate for analysis errors,
   tokens and time from the agent's JSON output. "Needed human correction" is approximated by
   hidden tests and the `verify` report.

Fairness: the Laravel and Symfony applications follow their official starters; the bug list and the
criteria are committed before measuring; results that favour the other frameworks (ecosystem,
training data) are reported too.

## 13. Barriers to production use

| Item | Today | Needed before the first release | Can follow later |
|---|---|---|---|
| Compatibility and versioning | none ("changes without notice") | SemVer; the status of `Internal` and `@internal`; one version for all packages | |
| Deprecations | none | `@deprecated` with migration notes | Rector rules |
| PHP versions | minimum 8.5 | a stated policy (for example, the two latest minors) | |
| Security policy | `SECURITY.md` | a supported-versions table | |
| CHANGELOG | none | yes | |
| Distribution | GitHub Pages repository | Packagist and split repositories (roadmap) | |
| Performance | µs baselines, no memory figures | memory over long runs (for example 100k requests) | comparative benchmarks |
| Long-running stability | conformance suite | a soak test | |
| Development setup | Docker for test databases | `create-project` template, devcontainer or compose | |
| Deployment | guide 11 | environment and secrets, health checks, zero-downtime migrations (§4.6) | |
| Incident investigation | logs and traces | a runbook from problem codes | profiler |
| Interoperability | PSR-7, 15, 17, 18, 20 | examples using third-party PSR-15 middleware | |

## Proposed order

**Phase 0: small fixes (days).** The six findings; session authentication producing a principal;
`forceDelete` in `RequiredScopeRule`; nested `retries` throwing; `io.net.http` on `HttpClient` and
effect labels on the transports.

**Phase 1: foundations (highest value for the cost; later phases depend on them).**

1. Typed `Env` and the `Secret` type (§10, §6)
2. Access declarations on every route, in descriptions and OpenAPI with 403 (§1.1)
3. The `Transaction` type, and a `Writer` that knows its database (§3.1, §3.6)
4. Banned APIs and `literal-string` SQL (§5, §6.3)
5. The `verify` skeleton aggregating existing checks, with JSON, SARIF and annotations, and the
   guardrail manifest (§8, §9)

**Phase 2: what only Shirakaba offers.**

6. Authorization: the `#[Authorize]` extractor and `Permit` types (§1.3)
7. The tenancy kit: `withoutScope` allow-list, context in jobs, `PartitionedCache`, composite foreign
   key checks (§2)
8. Side effects in transactions (rule and runtime guard), `Inbox::once`, `JobContext` (§3)
9. `ApplicationChecks` (unauthenticated access, invalid bodies, contracts, leaks, idempotent jobs),
   with typed factories first (§7, §10)

**Phase 3: consistency and evidence.**

10. Types and lengths in `entities:check`, `openapi --check` and `openapi:diff`, migration lint that
    reads the mapping (§4)
11. The reference application (§11) and the bug-injection comparison (§12.1)
12. Architecture examples (phpat, Deptrac) imported into `verify` (§5)

**Phase 4: adoption, in parallel with phases 1 to 3.** OIDC and JWKS, the PSR-16 cache and locks,
health checks, storage, webhooks, translation, the audit log; the compatibility policy, a CHANGELOG
and the `create-project` template.

**Not recommended now:**

- General taint analysis on PHPStan: Psalm exists, and types cover the main cases.
- A data-flow proof that authorization is correct for the business.
- Effect proofs before Steins can tell database reads from writes.
- Distributed transactions.
- Predicting lock durations exactly.
- Rebuilding Deptrac.
- A debug toolbar.

## Further proposals

- **Problem codes for every finding.** Every check in `verify` gets a stable code and a documentation
  page, extending the Problem Details scheme to verification results. This directly raises the rate
  at which agents fix findings themselves.
- **Declarations as release artefacts.** Keep the access declarations, scope exceptions, OpenAPI
  document and mapping snapshot of each release. Their difference from the previous release is one
  review surface for API compatibility, loosened permissions and migration safety.
