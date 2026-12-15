# Changelog

All packages share one version. Before 1.0 a minor release may change the public API; every
incompatible change is listed under "Changed" or "Removed" with what to do instead
([versions and compatibility](packages/docs/design/01-principles.md#versions-and-compatibility)).

## Unreleased

### Changed

These need changes in applications:

- Every route declares its access: `->public()`, or a parameter that requires a principal such as
  `#[Authenticated]` or `#[Authorize]`. A route without one fails the build.
- `SessionMiddleware` requires a CSRF policy, or an opt-out with the reason.
- In worker runtimes, a request lease of a `Database` without `reuse: true` throws; set it for
  FrankenPHP worker mode, RoadRunner and Swoole.
- A nested `transaction()` that asks for retries throws; only the outermost transaction retries.
- The ORM and migration commands, `shirakaba-migrate` and `EntityFailures` moved from
  `shirakaba/database-bridge` to the new `shirakaba/orm-bridge`. Require it, and register
  `EntityFailures` with `translateFailures()` to keep answering 404 and 409 for missing and stale
  entities.
- Authentication middleware registers the principal with `Authentication::register()` instead of
  `RequestScope::set()`; it answers 400 when another mechanism already registered one. Custom
  mechanisms need the same change.
- `shirakaba/template` depends on `shirakaba/core`, for `Page`.

These change behaviour without changes to code:

- `transaction()` passes its work a `Transaction`, the `Writer` of that transaction; closures that
  take a `Writer` keep working. A `Transaction` used after its transaction ended throws.
  `Writer` is no longer final; its methods are.
- After a commit every `afterCommit()` callback runs, even when an earlier one throws, and
  `transaction()` then throws the first failure. Callbacks may return a value, which is ignored.
- `Schedule::run()` goes on with the other due tasks when one fails, rolling back only that
  task's claim, and throws `ScheduleFailed` with what was pushed and what failed. `schedule:run`
  prints both and exits with 1.
- A due job that already ran `maxAttempts` times is failed instead of reserved again, in every
  queue, so a job that kills its worker no longer runs forever.
- `shirakaba/phpstan` reports more; see "Added". Its collectors moved to the `Internal` namespace,
  which matters only to configurations that registered them by hand.

### Added

- Authorization: a `Policy` per operation, `#[Authorize(Policy::class)]` to receive the resource
  or a `Permit`, `Permit<Resource, Policy>` as proof that the policy ran, and `#[Guards]` for the
  fields an operation changes.
- `#[Authenticated(via: 'name')]` for applications with several authentication mechanisms.
- `Transaction`, and `Inbox::once()` to run work once per key with the caller's writes.
- `Secret` and `Env` for credentials and environment variables read once in the wiring.
- HTML templates that escape by context, with includes and a `Page` response
  (`shirakaba/template`).
- `verify` with text, JSON, SARIF and GitHub annotation output, and checks registered by the
  application, such as `SchemaCheck`, which now also compares column types with entities.
- Injectable monotonic clocks (`MonotonicClock`) and identifier generators (`Ids`), scripted HTTP
  exchanges, and transaction boundaries and queue operations reported to observers.
- `shirakaba/phpstan` rules: literal SQL, ambient randomness, public API naming, SQL and
  `withoutScope()` reaching scoped tables outside `unscopedPaths`, permits whose policy is
  unknown or mismatched, guarded fields changed without their policy, network calls inside
  transactions, revealed secrets, PHP APIs that bypass the framework (`applicationPaths`), and
  tenant tables reached without their tenant column (`tenantColumns`).
- Agent documentation: Markdown and JSON API catalogues, checked examples, API discovery and
  repair pages.
- The Teams reference application as a Composer project template.

### Fixed

- `Entities::update()` and `patch()` check the proposed entity against `ScopeOnInsert::admits()`.
- Request-level PostgreSQL settings apply to replica connections too, and partition the query
  cache.
- `SessionAuthentication` resolves a stored user ID into a request principal.
- The in-memory queue took jobs in another order than the database queue. The Redis queue ended
  leases a moment early, cancelled reservations nobody had taken, requeued expired jobs at the
  wrong time and ordered jobs due together at random.
- A commit that failed left a session setting, such as a row-level security tenant, believed
  applied after the server had undone it.

## 0.1.1 - 2026-11-19

### Fixed

- PostgreSQL notifications under Swoole, and the CI of the runtimes.

### Changed

- Development tooling: PHPStan bleeding edge, dependency and dead code checks, mutation testing,
  PIE and Mago. Nothing changes for applications.

## 0.1.0 - 2026-11-18

The first tagged version, published in the Composer repository on GitHub Pages.
