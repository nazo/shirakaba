# Evaluation records

This directory keeps the results of measurements and the record of what each completed phase of
the [roadmap](../../roadmap.md) delivered. The roadmap describes the current state and the next
steps; this page describes how the project got there.

## Recorded results

| File | What it records |
| --- | --- |
| [phase-0b-reference.json](phase-0b-reference.json) | Reference solutions and negative controls run by the [evaluation runner](../../../tools/evals/README.md) |
| [phase-0c-offline.json](phase-0c-offline.json) | The first [offline comparison](../../../tools/evals/comparison/README.md) with Laravel routing and Symfony Routing |
| [phase-0d-before.json](phase-0d-before.json), [phase-0d-after.json](phase-0d-after.json), [phase-0d.md](phase-0d.md) | The explicit safety checks against the base commit |
| [phase-1-offline.json](phase-1-offline.json) | The offline comparison repeated after explicit route access, from the clean commit `bf95eb1` |
| [baseline-defects.json](baseline-defects.json) | The same defects injected into Shirakaba, Laravel and Symfony applications, from the clean commit `6eaf160` |
| [phase-3-faults.md](phase-3-faults.md) | Fault injection into database operations of three scenarios, two planted defects caught, and the after-commit defect found at the boundary |
| [phase-3-quint.md](phase-3-quint.md) | The Quint model of the queue, its replay against three queues, six findings and the decision |
| [teams-defects.json](teams-defects.json) | Drift, secret and bypass defects injected into Teams, and the `verify` check that reported each |
| [baseline-complexity.json](baseline-complexity.json) | The [complexity budget](../../../tools/evals/README.md#complexity-budget) of the framework and Teams, from the clean commit `7722632` |
| [phase-2-complexity.json](phase-2-complexity.json) | The same budget after Phases 2 and 3, from the clean commit `01dccfd` |

The Phase 1 offline comparison, the defect baseline and the complexity baseline were recorded
from clean commits, so they identify the exact code that produced them. The Phase 0B, 0C and 0D records were taken on a modified tree based on commit
`7362203`; they identify a base only, and the intermediate states they measured were never
committed, so they cannot be rerun. No model has been run yet.

## Defect baseline

The [offline comparison](../../../tools/evals/comparison/README.md) injected nine defects into
a Shirakaba, a Laravel 13 and a Symfony 8 application, each written with its framework's usual
tools, and recorded the earliest stage that reported each one. All three correct applications
passed the twenty-one HTTP cases with no analysis error. The first three were recorded from `9e44dc2`
with the same results; the tenant isolation defects were added in `581bb14` and `63594b6`, and
the rules for SQL reaching a scoped table and for `withoutScope()` in `63594b6` and `4474ab3`;
the missing authorization in `d27f0e5`, after `#[Authorize]` was added; the mail inside a
transaction in `555e917`, after `EffectInTransactionRule`. It was rerun at `ed1ba87`, after
`TenantTableRule`, when only the missing tenant check moved, and at `2894d2c` with the same
results. The handler that loads the task without its policy was added in `6eaf160`, with
`GuardedFieldRule`, and the record is from that commit.

| Defect | Shirakaba | Laravel (Larastan) | Symfony (phpstan-symfony, phpstan-doctrine) |
| --- | --- | --- | --- |
| Missing authentication | Build | Tests | Tests |
| Missing tenant check in raw SQL, a policy or a voter | Analysis | Tests | Tests |
| Write on GET | Analysis | Tests | Tests |
| Missing tenant isolation (required scope, global scope, Doctrine filter) | Analysis | Tests | Tests |
| Tenant isolation switched off | Analysis | Tests | Tests |
| Tenant-owned table read with SQL that has no tenant condition | Analysis | Tests | Tests |
| Authorization declaration removed (`#[Authorize]`, `->can()`, `#[IsGranted]`) | Analysis (build before `6eaf160`) | Tests | Tests |
| Resource loaded by the handler instead of through its policy | Analysis (tests before `6eaf160`) | Tests | Tests |
| Mail sent inside a transaction that rolls back | Analysis | Tests | Tests |

- Laravel and Symfony reported none of the nine before the HTTP tests. Their analysis
  passed every defective copy, and their build steps (`optimize`, `lint:container`) passed too.
- Shirakaba's `RequiredScopeRule` reports a query of a `#[RequiredScope]` entity without the
  scope, `ScopedTableAccessRule` SQL that reaches its table, and `WithoutRequiredScopeRule` a
  `withoutScope()` that switches it off, the last two outside `shirakaba.unscopedPaths`. A tenant
  predicate missing from raw SQL on a table that no scoped entity maps (the projects lookup)
  reached the tests until `ed1ba87`; since then `TenantTableRule` reports it, given
  `shirakaba.tenantColumns` and a schema the analysis reads, for which the comparison's tables
  moved from the probe script into a migration.
- `#[Authorize]` is what loads the resource, so removing it leaves the handler parameter without a
  source and the build fails. A handler rewritten to load the task without the policy reached the
  tests until `CompleteTask` listed the field it changes, `#[Guards('done')]`; `GuardedFieldRule`
  now reports both, since the handler then sets `done` on a task that did not come through the
  policy. In Laravel and Symfony, where route binding loads the model, the two defects are the
  same change.
- "Tests" means the experiment's own cases, which request another tenant's project, call
  without a token and count audit rows. An application without such tests would ship these
  defects; for Laravel and Symfony that covers all three.
- The write on GET failed only the two successful lookups in Laravel and Symfony, where the
  handler ran; Shirakaba's handler wrote before its lookup, so all four lookups failed.

## Teams defects

Phase 2C injects defects into Teams and records the first `bin/app verify` check that reports
each ([teams_defects.py](../../../tools/evals/README.md#defects-in-teams)). The baseline is from
`e5be3c8`; the current record from `6eaf160`, after `Secret`, the schema check in `verify`,
`BypassedAbstractionRule`, `TenantTableRule` with tables owned through a parent, and
`GuardedFieldRule`.

| Defect | Baseline | Now |
| --- | --- | --- |
| None (the correct application) | None, no false alarm | None, no false alarm |
| A configured token in a response | Missed | Analysis (a `Secret` cannot be concatenated) |
| A revealed token in a response | (not injected) | Analysis (`RevealedSecretRule`) |
| A column type that differs from the entity | Missed (SQLite stores the value anyway) | Schema check |
| An entity property without a column | Tests | Schema check |
| A declared response that differs from `openapi.json` | OpenAPI | OpenAPI |
| Configuration read with `getenv()` in a handler | Missed | Analysis (`BypassedAbstractionRule`) |
| A project looked up without its organisation (a table no scoped entity maps) | Tests (measured with `tenantColumns` removed) | Analysis (`TenantTableRule`) |
| Tasks listed without checking their project (tasks belong to an organisation through it) | Tests (measured at `77604d3`) | Analysis (`TenantTableRule`) |
| An order cancelled by a handler that loads it without `CancelOrder` | OpenAPI (measured at `d69ff3e`: the route loses its policy) | Analysis (`GuardedFieldRule`) |

Before the last defect was added, Teams created tasks with `INSERT ... SELECT` on the project and
listed them after `requireProject()`, its only caller; removing the call then also left the
private method unused, which PHPStan reports. Task creation now calls `requireProject()` too, so
the defect is measured as it would occur in an application with several handlers.

Every injected defect is now reported before the tests, and the correct application passes every
check.

## Complexity baseline

Recorded on an arm64 Mac with ten CPUs; timings are medians of five runs.

| Measure | Value |
| --- | --- |
| Framework | 39 packages, 439 source files, 30,561 nonblank lines |
| Public API | 347 types (307 classes, 37 interfaces, 2 enums, 1 trait), 1,145 members |
| External runtime packages required by any package | 13 |
| Teams code | 7 files, 158 lines, plus 1 test file of 30 lines |
| Shirakaba types named by Teams | 26 |
| Packages installed by Teams | 14 Shirakaba and 5 external at runtime; 2 Shirakaba and 27 external for development |
| PHPStan on Teams | 0.60 s with an empty result cache, 0.49 s warm |
| `bin/app verify` on Teams | 0.74 s with an empty result cache, 0.61 s warm |

Teams declares eight Shirakaba packages but installs fourteen: `shirakaba/database-bridge`
requires the ORM, migrations and the query builder, which Teams does not use. That integration
has since moved to `shirakaba/orm-bridge`, and Teams installs eleven; the other three are
`shirakaba/http-message`, `shirakaba/sapi` and `shirakaba/time`, which its packages use.

| Task | Level | Files touched | Created | Lines added | Removed |
| --- | --- | --- | --- | --- | --- |
| `fix-build` | 1 | 1 | 0 | 1 | 1 |
| `greet-endpoint` | 1 | 2 | 1 | 23 | 4 |
| `add-column` | 2 | 4 | 1 | 35 | 4 |
| `atomic-signup` | 2 | 1 | 1 | 17 | 0 |
| `note-entity` | 2 | 5 | 3 | 75 | 8 |
| `welcome-job` | 2 | 5 | 3 | 74 | 8 |
| `authorized-update` | 3 | 1 | 0 | 11 | 0 |
| `tenant-read` | 3 | 1 | 0 | 11 | 0 |

Teams has no resource with all four CRUD operations; `note-entity` (a table, an entity and a
list endpoint) is the nearest measure of the files a new resource needs. Tokens read per task
and the time of PHPStan over the framework itself are not measured yet. There is no earlier
baseline, so this records the state after Phases 0 and 1, not what they added.

## Complexity after Phases 2 and 3

Recorded from `01dccfd` on the same machine, timings again medians of five runs, and compared
with the [baseline](#complexity-baseline).

| Measure | Baseline (`7722632`) | Now (`01dccfd`) |
| --- | --- | --- |
| Framework | 39 packages, 439 files, 30,561 lines | 40 packages, 471 files, 33,482 lines |
| Of which the PHPStan extension | 1,431 lines, 11 public types | 3,563 lines, 19 public types |
| Public API | 347 types, 1,145 members | 365 types, 1,191 members |
| Public API outside the PHPStan extension | 336 types | 346 types |
| External runtime packages | 13 | 13 |
| Teams code | 7 files, 158 lines; a test file of 30 | 20 files, 521 lines; a test file of 82 |
| Shirakaba types named by Teams | 26 | 56 |
| PHPStan on Teams, cold / warm | 0.60 s / 0.49 s | 0.76 s / 0.54 s |
| `bin/app verify` on Teams, cold / warm | 0.74 s / 0.61 s | 0.95 s / 0.70 s |
| Files and lines each eval task changes | | unchanged for all eight baseline tasks |

- Two thirds of the framework's growth (2,132 of 2,921 lines) is the PHPStan extension: the rules
  for tenant tables, guarded fields, effects in transactions, secrets and bypassed APIs.
  Applications install it for development only. Its collectors were public until `01dccfd`, which
  moved them to `Internal` with the extension's other wiring and removed two duplicated helpers,
  so it adds eight public types (rules, which configuration and messages name) rather than
  eighteen.
- Outside it the public API grew by ten types: `Guards`, `Permit`, `Policy` and the
  authentication mechanisms in `shirakaba/auth`, `Transaction`, `Secret` and `Env`, `Inbox`, and
  the split of `shirakaba/orm-bridge`.
- Teams grew with what Phase 2 added to it: orders, payments, roles, two policies, queued mail and
  an idempotent payment. It now names 56 Shirakaba types; the increase follows those features,
  and each comes with a test there.
- Analysis and `verify` on Teams take 0.1 to 0.2 s longer cold, for three times the code and
  twice the rules; warm runs, the usual case while working, changed little.
- The eight tasks of the baseline change exactly the same files and lines as before, so the new
  checks did not make ordinary changes longer to write.

What the increase bought, from the defect records: in the offline comparison, Shirakaba reported
six of seven defects before its tests at `555e917` and reports all nine now, including a missing
tenant check in raw SQL and a resource loaded without its policy; in Teams, one of five injected
defects was reported before the tests at `e5be3c8` and all nine are now. By the
rule in the [roadmap](../../roadmap.md#how-decisions-are-made) the increase is kept: each rule
moved a defect earlier with no false alarm on the correct applications. Tokens read per task, the
remaining measure of the budget, still need model runs.

## Completed phases

### Phase 0A: correctness fixes

- `Entities::update()` and `patch()` check the proposed entity against `ScopeOnInsert::admits()`.
  `RequiredScopeRule` also covers `EntityQuery::forceDelete()`.
- Request-level PostgreSQL settings apply to primary and replica connections and partition query
  cache entries. Nested transactions reject nonzero retry counts.
- `SessionAuthentication` resolves a stored user ID into a request principal. The guides show
  how to read that principal in tenant middleware and reuse a provider key on mail retries.
- The evaluation application exposes `openapi`. The greeting task checks the response schema
  and requires HTTP 400 for missing, empty and overlong query parameters.

### Phase 0B: reproducible evaluations

- The evaluation runner installs package archives and runs commands in disposable offline
  containers. Only the host driver talks to the model endpoint.
- Each task declares its allowed files. Grading restores the original configuration and tests,
  checks a clean copy and reports acceptance and security results separately. Changing a
  protected file or writing outside the allowed paths disqualifies an attempt.
- The runner supports parallel attempts, turn and time limits, usage and cost reporting, and
  failure records in this directory (M §18).
- CI runs reference solutions with and without documentation and rejects three negative
  controls covering analysis, cross-tenant access and weakened checks.

| Level | Tasks |
| --- | --- |
| 1 | Add an endpoint and fix a static analysis error |
| 2 | Add a column, map a related entity, implement a transaction and enqueue a job |
| 3 | Authorize an update and restrict a read to the current tenant |

### Phase 0C: offline measurements

- The HTTP comparison runs ten common cases against Shirakaba, Laravel routing and Symfony
  Routing. The separate Shirakaba experiment detected a GET write during analysis and missing
  authentication and tenant checks in tests.
- The model baseline was deferred; it is the first open item of the roadmap.

### Phase 0D: explicit safety decisions

- `SessionMiddleware` requires a CSRF policy or an explained opt-out (V §1, M §7).
- Worker requests reject database leases without reuse, including replica leases.
- PHPStan checks literal SQL in reads, writes, query fragments and migration definitions.

### Phase 0E: reproducible failures and observation

- Injected clocks and randomizers replay deadlines, UUIDv7 and ULID generation, retry jitter
  and worker pacing. PHPStan flags ambient randomness (F §4).
- Scripted HTTP exchanges share the redirect and timeout policy. HTTP, SMTP, Redis and Mercure
  declare network effects.
- Observers receive transaction boundaries and queue operations, including retries, invalid
  jobs and rejected acknowledgements (V §3, F §7).

### Phase 1: verifiable development

- The [Teams](../../../templates/teams/README.md) reference application installs with Composer and
  exercises organisations, projects and tasks. CI verifies a fresh installation and tests
  weakened analysis and missing access.
- [API naming and migration](../../../packages/docs/design/14-api-naming.md) with a PHPStan naming rule.
- PHPStan-reflected Markdown and JSON catalogues, checked examples, API discovery and
  diagnostic repair pages.
- Explicit route access at build time, in route listings and in OpenAPI. The offline
  comparison caught a missing identity at build time; a missing tenant predicate still
  required an HTTP test.
- [Verification](../../../packages/docs/guide/20-verification.md) with four output formats. Teams CI
  compares verification settings, tests, route access and scopes across Git commits.
- The repetition of the API discovery and repair tasks with inexpensive models moved to the
  model baseline.

### Baseline before Phase 2

- Phases 0 and 1 were committed as `bf95eb1`, and the offline comparison rerun from it gave the
  results recorded on a modified tree.
- The [complexity baseline](#complexity-baseline) was recorded from `7722632`, except tokens read
  per task.
- The three defects of Phase 0C were [injected](#defect-baseline) symmetrically into Laravel and
  Symfony applications with policies, voters, Larastan and phpstan-symfony, from `9e44dc2`.
- The first model baseline was deferred: no model is available. The tasks, including API
  discovery and repair (`discover-pagination`, `repair-query-loop`), and their grading run in CI
  meanwhile.

### Phase 2A: authorization and tenant isolation

- Named authentication mechanisms that refuse conflicting credentials, and
  `#[Authenticated(via: ...)]`.
- Policies, an `#[Authorize]` extractor that loads the resource through one, and `Permit` types
  that only `Permit::check()` creates, with rules for permits whose policy is unknown or
  mismatched (V §1).
- `#[Guards]` on policies and `GuardedFieldRule`: a guarded field changed on an entity that did
  not come through the policy fails analysis. A handler that loads the resource itself moved from
  the tests (offline comparison) and the OpenAPI check (Teams) to analysis, and so did removing
  `#[Authorize]`, which failed the build before.
- SQL and query builder calls on tables of scoped entities, and `withoutScope()` on required
  scopes, are reported outside `shirakaba.unscopedPaths` (V §2).
- `shirakaba.tenantColumns` and `TenantTableRule`: tables with a tenant column in the analysed
  schema, and tables that reach one through foreign keys, must be filtered on it, or on the
  foreign key in code that checks the parent. The missing tenant check of the offline comparison,
  a project lookup without its organisation and tasks listed without their project's check in
  Teams moved from the tests to analysis, with no false alarm on the correct applications.
- Teams orders with roles, whose tests show that a member cannot cancel an order and that
  organisations do not see each other's orders.

Analysis still cannot see a tenant condition compared with the wrong value, a parent checked under
another key or by the caller, inserts into a child table, SQL assembled at run time, a field no
policy guards, a guarded change through raw SQL or another function, and an operation that only
reads.

### Phase 2B: transactions and side effects

- A `Transaction` type: `transaction()` passes its work the `Writer` of that transaction, and one
  used after its transaction ended throws.
- `EffectInTransactionRule`: mail, HTTP, Redis and Mercure calls in a transaction outside
  `afterCommit()` fail analysis. The offline comparison's mail sent in a rolled-back transaction
  fails analysis in Shirakaba and only the tests elsewhere.
- `Inbox::once()`: work runs once per key, committed or rolled back with the caller's writes
  (V §3).
- Teams payments: a repeated `Idempotency-Key` charges once and returns the first answer, and a
  refused payment leaves no payment and no queued mail.

Both guarantees hold for work in the application's database; a payment provider called over the
network needs its own idempotency key.

### Phase 2C: secrets, bypasses and consistency

Measured by the [Teams defects](#teams-defects):

- `Secret` and `Env`, and `RevealedSecretRule` (V §6): a token in a response, missed before, fails
  analysis.
- `BypassedAbstractionRule` (V §5): configuration read with `getenv()` in a handler, missed
  before, fails analysis.
- `SchemaCheck` compares column types by family in `verify` (V §4): a column type that differs
  from the entity, missed on SQLite, and a missing column, found only by the tests, fail the
  schema check.

### Phase 3: models, replays and fault injection

- Five Quint models with replays in `tests/conformance` ([phase-3-quint.md](phase-3-quint.md)):
  the queue contract against the in-memory, database and Redis queues; transactions and
  `afterCommit()`, the transactional outbox and scheduled tasks against SQLite, MySQL and
  PostgreSQL; connection leases and session settings against PostgreSQL. CI checks the models,
  that the committed traces are current, and every behaviour up to six steps with Apalache in a
  non-blocking job.
- Fault injection into every database operation of a request, a job and a scheduled run
  ([phase-3-faults.md](phase-3-faults.md)).
- Defects found and fixed: six in the queues (ordering, lease boundaries, reservations, requeue
  time, tie order, and a job that kills its worker running forever), a failing scheduled task
  that stopped the tasks after it, a failed commit that left a row-level security setting
  believed applied, and a failing `afterCommit()` callback that cancelled the rest. The last
  three are failure handling, which the existing tests did not exercise.
- The trace reader stays in `tests/conformance/Itf.php` rather than a `shirakaba/quint` package
  until something outside the repository replays a model.
