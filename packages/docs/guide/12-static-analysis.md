# Static analysis

Shirakaba is written for PHPStan at level `max`, and applications benefit from the same.

```sh
composer require --dev phpstan/phpstan shirakaba/phpstan
```

```neon
includes:
    - vendor/shirakaba/phpstan/extension.neon

parameters:
    level: max
    paths: [src, app.php]
    shirakaba:
        longRunningPaths: ['#/src/#']
        clockPaths: ['#/src/#']
        reportQueriesInLoops: true
```

`shirakaba/phpstan` reports:

- direct calls to random functions in `longRunningPaths`. Inject a `Random\Randomizer`
  so tests can replay the same sequence with a seeded engine.
- static properties, `global` and static variables in `longRunningPaths`, which would
  leak between requests under worker runtimes;
- middleware, handlers, extractors and resolvers that write to their own properties after
  construction;
- GET and HEAD handlers that take a database `Writer`, or a class built from one;
- in `clockPaths`, reads of the wall clock (`time()`, `date()` without a timestamp,
  `new DateTimeImmutable()`) outside a PSR-20 clock. Take a `Psr\Clock\ClockInterface`
  instead: `Shirakaba\Time\SystemClock` in production (always UTC), `FrozenClock` in tests;
- ORM calls checked against entity mappings (with `shirakaba/orm` installed): unknown
  properties in `where()`, `orderBy()`, `after()` and `Entities::patch()`, values of the
  wrong type for a property, unknown relations in `with()` and `whereHas()`, and
  projections passed to `into()` that do not match the relations requested in the same
  chain. Names may be spread from a constant array, as in `with(...self::RELATIONS)`;
  when a name is only known at run time, the projection is not checked;
- with `reportQueriesInLoops`, database calls inside loops, the usual shape of an N+1
  query;
- queries of a `#[RequiredScope]` entity without the scope, and, outside `unscopedPaths`, SQL
  text or query builder calls that reach its table and `withoutScope()` switching the scope off;
- with `tenantColumns`, tables that have such a column in the analysed migrations or
  `CREATE TABLE` statements and no scoped entity: SQL and query builder chains that filter their
  rows without comparing the column, and entities that map them without `#[RequiredScope]`; for
  tables that reference them through foreign keys, queries that neither compare a tenant column
  nor filter on the foreign key in a function that checks the parent;
- network calls (mail, HTTP, Redis, Mercure) made directly inside a database transaction, outside
  `afterCommit()`;
- a `Secret`'s `reveal()` passed straight into a response, an exception, a log call or `echo`;
- in `applicationPaths` outside `wiringPaths`, PHP APIs that bypass the framework: `getenv()`,
  superglobals, `header()` and cookies, PHP sessions, curl, `mail()`, `new PDO` and `exit`, each
  with what to use instead. `allowedApis` lists exceptions an application accepts;
- permits whose policy is unknown passed where a permit of one policy is required, and
  `#[Authorize]` permits whose `@param` names another policy or that sit in a closure ([multi-tenant applications](06-database.md#multi-tenant-applications));
- fields a policy lists in `#[Guards]` changed with `Entities::change()` or `patch()` on an entity
  that did not come through that policy ([authorization](07-authentication-and-sessions.md)).

It also types query results: `Select::from('tasks')->columns('id', 'title')->fetchAll($db)`
is `list<array{id: mixed, title: mixed}>` when the query is built in one chain with literal
column names (and `column($expression, 'alias')`), so a misspelt key is reported. Values stay
`mixed`, since the database decides their types; read them with checks or with `fetchInto()`.

Because applications are assembled in plain PHP, PHPStan also checks wiring, option types
and handler signatures that configuration files would hide.
