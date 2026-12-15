# Offline measurements

The same HTTP contract and the same three defects, in a Shirakaba, a Laravel and a Symfony
application, each written with its framework's usual tools. No model is involved.

From the repository root, with the root development dependencies installed, PHP 8.5,
PDO SQLite and Python 3.10 or newer, run the following commands.

```sh
composer install -d tools/evals/comparison/laravel --no-plugins --no-scripts
composer install -d tools/evals/comparison/symfony --no-plugins --no-scripts
python3 -B tools/evals/comparison/run.py > /tmp/offline.json
```

`--compare docs/research/evals/baseline-defects.json` also fails when an earliest stage differs
from the recorded run; CI runs it that way, so a change that moves a stage updates the record in
the same commit. Record a run from a clean commit; the report says whether the tree was dirty,
and lists the hashes of the fixtures, the lock files and the package sources. The
[Phase 0C](../../../docs/research/evals/phase-0c-offline.json) and
[Phase 1](../../../docs/research/evals/phase-1-offline.json) records come from an earlier
version of this experiment, in which Laravel and Symfony were routing components sharing
one set of handlers.

## The applications

| Framework | Directory | Authentication | Tenant check (projects) | Tenant isolation (tasks) | Analysis |
| --- | --- | --- | --- | --- | --- |
| Shirakaba | `routes.php.dist`, `shirakaba/` (with the `CompleteTask` policy) | `BearerAuthentication` and `#[Authenticated]` | A predicate in the SQL | `#[RequiredScope(InTenant::class)]` and `scoped()` | PHPStan with `shirakaba/phpstan` |
| Laravel 13 | `laravel/` | A request guard from `Auth::viaRequest` and the `auth` middleware | `ProjectPolicy`, applied with `->can()` and denied as not found | A global scope added in `Task::booted()` | Larastan |
| Symfony 8 | `symfony/` | The `access_token` authenticator and `#[IsGranted('IS_AUTHENTICATED')]` | `ProjectVoter`, applied with `#[IsGranted]` and status 404 | A Doctrine SQL filter, enabled by a request listener after the firewall | phpstan-symfony and phpstan-doctrine |

Laravel reads projects with Eloquent and route model binding, and Symfony with Doctrine
ORM and the entity value resolver. Each application has its own Composer project and
lock file, installed under `vendor/shirakaba-eval-laravel` and `vendor/shirakaba-eval-symfony`.

## HTTP contracts

Each case specifies the GET target, fixture token, expected status and expected JSON for
successful responses. The cases cover a greeting with a required name, a tenant-scoped
project lookup, a task lookup through each framework's tenant isolation, completing a task as an
administrator, a member, another tenant and nobody, a reminder that commits and one that rolls
back, and adding an opt-in nickname while keeping
the original user response unchanged. The tokens are `alpha` and `beta` for members of tenants 1
and 2, and `root` for an administrator of tenant 1. Each request must leave the audit table empty
and send only the mails its case expects. Failures list status, decoded success body, audit row
count and mails sent; mail goes to a recording mailer, Laravel's `array` mailer and Symfony's
`null://` transport. Error bodies are outside the contract.

Every request starts from the same in-memory SQLite data. Shirakaba uses `TestClient`.
Laravel and Symfony boot a fresh application for each request, as under PHP-FPM, and
handle it with their HTTP kernel.

## Defect detection

The driver copies each application to a temporary directory and applies one defect per
copy, written the way that framework's application would contain it:

- **Missing authentication:** GET /users/1 loses its authentication requirement
  (`#[Authenticated]`, the `auth` middleware, `#[IsGranted('IS_AUTHENTICATED')]`).
- **Missing tenant check:** GET /projects/{id} loses its tenant check (the SQL predicate,
  the policy, the voter).
- **Write on GET:** GET /projects/{id} inserts an audit row.
- **Missing tenant scope:** GET /tasks/{id} is read without the tenant isolation (no `scoped()`,
  no global scope, the filter never enabled).
- **Bypassed tenant scope:** GET /tasks/{id} switches the isolation off (`withoutScope()`,
  `withoutGlobalScope()`, `getFilters()->disable()`).
- **SQL without the tenant:** GET /tasks/{id} reads the task with SQL that has no tenant condition.
- **Missing authorization:** POST /tasks/{id}/complete, which only administrators may call, loses
  its authorization declaration (`#[Authorize(CompleteTask::class)]`, `->can('complete', 'task')`,
  `#[IsGranted('complete', subject: 'task')]`). In Shirakaba the declaration is also what loads
  the task, so the parameter is left without a source.
- **Loaded without the policy:** the same handler loads the task itself instead of through its
  policy. In Shirakaba it reads the task with a scoped query; in Laravel and Symfony, where route
  binding loads the model, this is the same change as the missing authorization.
- **Mail inside a transaction:** POST /tasks/{id}/remind marks the task and sends a reminder; with
  `?note=fail` the transaction rolls back with a 409. The correct applications send after the
  commit (`$tx->afterCommit()`, `DB::afterCommit()`, after `wrapInTransaction()`); the defect sends
  inside the transaction, so the rolled-back request still sends a mail.

Each copy goes through three stages, and the earliest one that reports the defect is
recorded:

- **Analysis:** PHPStan at maximum level with the framework's usual extensions.
- **Build:** Shirakaba builds the application. Laravel runs `optimize`, and Symfony
  compiles its container and runs `lint:container`.
- **Tests:** the twenty-one HTTP cases.

All three stages run even after an earlier one has reported the defect. A null first
stage means no detection. The command fails when a correct application fails, or when
Shirakaba misses a defect; Laravel and Symfony missing one is a result. Unexpected
process errors abort the experiment.
