# Teams

Teams uses PHP 8.5 and PDO SQLite. Install it with development dependencies from the Shirakaba
repository, as `dev-main` until a tagged version includes it.

```sh
composer create-project --repository=https://nazo.github.io/shirakaba/ --add-repository --stability=dev shirakaba/teams teams dev-main
cd teams
php bin/app setup
php bin/app verify
```

From a framework checkout with its development dependencies installed,
`python3 -B tools/evals/teams.py` creates a temporary project from local archives instead, runs
setup twice and checks the local build and the CI comparison against temporary Git commits.

For local HTTP requests set NORTH_TOKEN, SOUTH_TOKEN and NORTH_ADMIN_TOKEN to distinct
nonempty secrets (`public/index.php` reads them with `Env` into `Secret`s and stops when one is
missing) and run `php -S 127.0.0.1:8080 public/index.php`. GET /health is public.
Supply the organisation's bearer token for GET /projects and GET or POST
/projects/{id}/tasks. North owns project 1 (Docs), South owns project 2 (Design).
POST accepts a JSON object such as `{"title":"Review the guide"}`.

Orders show the recommended structure for tenant data and authorization. `Order` is an
entity with `#[RequiredScope(InOrganisation::class)]`, so every query names the organisation.
Members list and create their organisation's orders with GET and POST /orders. Only an
administrator (NORTH_ADMIN_TOKEN) cancels one, with POST /orders/{id}/cancel: the handler takes
`#[Authorize(CancelOrder::class)] Permit $permit` and passes it to `Orders::cancel()`, which cannot
be called without that permit. Another organisation's order answers 404, and a member's request
403. `src/Setup.php` creates the tables with SQL, so `phpstan.neon` lists it in `unscopedPaths`.
`phpstan.neon` also names `organisation` in `tenantColumns`, so SQL on projects, which no scoped
entity maps, and on tasks, which belong to an organisation through their project, must filter on
it or check the project first, as `requireProject()` does. `CancelOrder` and `PayOrder` list
`status` in `#[Guards]`, so only code that went through one of them changes an order's status.

Members pay an open order with POST /orders/{id}/pay, a JSON body such as `{"amount":1200}` and
an `Idempotency-Key` header. `Payments::pay()` takes the request's `Transaction`: the payment, the
order's new status and the queued confirmation mail commit together, and a refused payment (above
`Payments::LIMIT`) leaves none of them. `Inbox::once()` runs it once per organisation and key, so a
repeated request gets the first answer and charges nothing. Mail goes through the database queue;
`Wiring::jobs()` registers a `NullMailer`, which a real deployment replaces with an `SmtpTransport`.

The included GitHub Actions workflow verifies the app and compares committed tests,
analysis settings, route access and scope checks with the previous revision. To compare
two commits locally, run `php tools/compare.php origin/main HEAD` after fetching main.
See vendor/shirakaba/docs/guide/20-verification.md for details. The seeded identities are for local development.
