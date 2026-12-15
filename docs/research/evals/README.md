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

The Phase 1 offline comparison was recorded from a clean commit, so it identifies the exact code
that produced it. The Phase 0B, 0C and 0D records were taken on a modified tree based on commit
`7362203`; they identify a base only, and the intermediate states they measured were never
committed, so they cannot be rerun. No model has been run yet.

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
