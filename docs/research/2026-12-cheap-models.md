# Development with inexpensive models (2026-12)

Input for lowering the capability a coding model needs to build Shirakaba applications correctly and
safely. A capable model can read a lot and reason its way to the right code; Shirakaba should make
that reasoning unnecessary, so that inexpensive, small or local models succeed too, and the cost per
correct and safe change goes down. This note records the current state, the main problems, and a
measured way forward. It is not a decision. It builds on
[the verification and adoption survey](2026-12-verification-and-adoption.md) and
[the formal methods survey](2026-12-formal-methods.md).

The principles in the request (minimise reasoning, context and choices; maximise verification;
correct by construction; mechanical repair) are adopted as stated. One more is added, because it
decides the order of work: **measure before building**. The evaluation environment is the
prerequisite for everything else; without it, each proposal below is a guess.

## Summary

- **What already helps.**
  - Configuration is code, with no container, no discovery and no magic.
  - Explicit extractors and typed DTOs.
  - Fail-closed defaults in most security packages.
  - Introspection commands with JSON output.
  - Stable problem codes.
  - A Reader/Writer split.
  - Strict PHPStan with custom rules.
  - An evaluation runner that is not tied to one agent.
- **What makes weak models fail.**
  - The API index (`api.md`) lists class names with no methods or signatures, so models must guess.
  - Guide snippets are fragments without imports, and nothing checks them.
  - There is no code generation, so every wiring edit is manual.
  - Only about 10 of 60+ build-time errors point to a fix page, and PHPStan rules give no tips.
  - Read verbs, projections and argument order differ between the ORM, the query builder and other
    packages.
  - The evaluation runner cannot compare models: it has no isolation, no token or cost capture, no
    timeouts, and only four tasks.
- **Order of work.**
  1. Make the evaluation trustworthy and record a baseline with three model tiers on about eight
     tasks.
  2. Fix the cheap, structural problems:
     - API signatures in a machine-readable index;
     - verified, complete examples;
     - error messages with fixes;
     - verb and argument-order unification.
  3. Measure each change on its own.
  4. Only then build generators, task contexts and automatic fixes.

## Current state

### Assets for agents

| Asset | State | Where |
|---|---|---|
| Version-matched documentation package | Done | `packages/docs` (`shirakaba/docs`) |
| Entry point for agents | Done, small | `packages/docs/index.md` (78 lines): a task-to-page table, "rules agents most often get wrong", commands to verify |
| `AGENTS.md` block | Done | `agents:sync` (`packages/docs/src/AgentRules.php`): "Shirakaba is not in your training data", read `index.md` and `api.md`, run PHPStan, tests, `openapi --strict`, `db:diff --check`, `db:lint` |
| `llms.txt` / `llms-full.txt` | Done | 10 KB and 281 KB; nothing in between |
| API index | Weak | `api.md` (60 KB) is built by regex (`tools/docs/src/ApiIndex.php`): FQCN, kind, path and the first sentence of the class docblock; **no methods, parameters, attributes or generics** |
| Skills | Partial | `packages/docs/skills/`: add-endpoint (43 lines), add-entity, add-job, audit-queries. Steps with inline fragments and a Verify list. Installed by hand (`cp -R`); `SkillsTest` checks only frontmatter and sections |
| Error pages | Partial | 6 message pages (`packages/docs/messages/`, `Messages::see()` used 10 times against 60 `InvalidApplication` throws); 16 problem pages, very brief |
| PHPStan rule messages | Weak for repair | 7 identifiers (`shirakaba.*`); no `tip()`; a few repository-relative design paths that do not exist in applications |
| Introspection | Done | `routes`, `routes:show`, `entities`, `entities:show` (JSON, no database connection); `entities:check`, `db:diff`, `db:lint` (connect); `openapi` |
| Code generation | Missing | only `db:diff` prints migrations; nothing edits wiring; no application template for `create-project` |
| Example verification | Missing | 86 PHP blocks in the guide, 7 `use` lines among them; `DocsLinksTest` strips code blocks |
| API design guideline | Missing | `AGENTS.md` has conventions for contributors, not naming rules |

### Evaluation environment (`tools/evals`)

- **Runner**: `bin/run` takes a generic agent command template (`{prompt}`, `{dir}`), with
  `--variant=docs|nodocs|both`, `--runs`, `--task`, `--reference`.
- **Tasks**: four (`fix-build`, `greet-endpoint`, `note-entity`, `welcome-job`). Success means
  PHPStan and PHPUnit pass after the hidden tests are copied in.
- **Recorded**: pass, agent exit code, seconds and output tails. Tokens, cost, tool calls, files read
  and failure causes are not recorded.
- **Problems that make results untrustworthy**:
  - `vendor/shirakaba/*` are symlinks into this repository, so an agent can read
    `tools/evals/tasks/*/solution` and `hidden`, and the documentation in the "nodocs" variant.
  - Changes the agent makes to `phpstan.neon` or test setup are not reset before grading.
  - No timeout, no sandbox. The README's example runs the agent with permission checks disabled,
    which is acceptable only inside a disposable container.
  - The template's console does not register `openapi`, which the skill tells agents to run.
  - Some hidden tests accept several statuses (400 or 422), which hides API ambiguity instead of
    measuring it.
- **Results and CI**: no results are committed, and CI does not run `evals:reference`.

### Public API: where weak models will go wrong

These are found by reading; each needs to be confirmed or rejected by measurement.

| # | Hotspot | Where |
|---|---|---|
| 1 | No session login path to `#[Authenticated]`; the guide's tenant example reads `User`, which nothing registers | `auth/src/BearerAuthentication.php`, `docs/guide/06-database.md` |
| 2 | Read verbs differ: `Select::fetchAll/fetchOne/fetchInto` vs `EntityQuery::fetch/first/into` vs `Entities::find/get` | `query/src/Select.php`, `orm/src/EntityQuery.php` |
| 3 | `into` means three things with different argument orders: `Insert::into(table)`, `Entities::into(entity, projection, array)`, `EntityQuery::into(projection, Reader, Closure)` | |
| 4 | The connection argument is last in `Entities::*` and `Jobs::push`, first in `Publisher::publish`, `QueryCache::invalidate`, `Schedule::run`; `QueryCache::fetchAll(Select, Reader, ...)` differs from `Select::fetchAll(Reader)` | |
| 5 | `Entities::update` (one entity, returns it) and `EntityQuery::update` (bulk, returns int) share a name | |
| 6 | Bearer authentication lets missing tokens through; only the parameter enforces it (by design, but surprising) | |
| 7 | Clocks silently default to `SystemClock` on ORM writes, `Schedule::run` and the rate limiter, while the guide says to take a clock | |
| 8 | `RequestScope::set($object)` registers the concrete class; `get(Interface::class)` then throws | `core/src/Scope/RequestScope.php` |
| 9 | `get` throws everywhere except `Session::get`, which returns a default | `session/src/Session.php` |
| 10 | `HttpFailure::unauthorized(string $challenge, ...)` takes the challenge first; there are no factories for 422, 429 or 503 | `core/src/Http/HttpFailure.php` |
| 11 | CSRF protection is a separate opt-in middleware; `Database(reuse: false)` is the default even in worker runtimes | |
| 12 | Raw SQL takes `string`; nothing is typed `literal-string` | `database/src/Reader.php`, `query/src/Sql.php` |

Others:

- `of`, `in` and `render` are each both a factory and a lookup.
- The seven `register()` helpers place `prefix` and `name` differently.
- `Worker::run()` takes six required positional arguments, one of them boolean.
- `Entities::upsert()` has no scopes parameter while its siblings do.
- There is no common base exception; failures are spread over SPL and package exceptions.

The public surface is about 350 files (core 74, orm 38, database 24, queue 19, mailer 16).

### Defaults (fail-closed review)

| Area | Default | Verdict |
|---|---|---|
| Route authentication | none unless `#[Authenticated]` | **open**; fixed by required access declarations (earlier survey §1) |
| Tenant scopes | `ScopeMissing` unless scoped or explicitly removed | closed |
| CORS, AllowedHosts, TrustedProxies | opt-in; invalid configurations throw; no wildcard with credentials | closed |
| JSON mapping | unknown fields rejected; no coercion | closed |
| Error responses | bare 500 for anything but `HttpFailure` | closed |
| Session cookie | `__Host-`, Secure, HttpOnly, SameSite=Lax | closed |
| CSRF | separate middleware, off unless added | **open** |
| Outbound HTTP | private, loopback and metadata ranges blocked; redirects re-checked | closed |
| Raw SQL | any string | **open** (`literal-string`) |
| UPDATE / DELETE without WHERE | refused unless `everyRow()` | closed |
| Templates | `.html` escapes by context; `.txt` prints raw and refuses `Html` | closed |
| Logging and tracing | no request values in events; exception messages logged | mostly closed (earlier survey §6) |
| Secrets | no type | **open** (earlier survey §6) |
| Queue | 5 attempts, backoff with jitter | reasonable |
| Storage, webhooks, cache | no packages | n/a |
| Debug mode | none exists | closed |

## 1. Fewer choices

### Proposal

- **One recommended way per task, and the others labelled.** A table in `index.md`, also exposed by
  `api describe`:

  | Task | Recommended | For special cases |
  |---|---|---|
  | Read or write rows of a table that has an entity | ORM | |
  | Reports, joins, aggregates | query builder | |
  | Anything the builder cannot express | raw SQL in a Queries class | |
  | Return a JSON body | `Json` with a `#[JsonDto]` and `#[JsonResponse]` | `ResponseInterface` for streaming or files |
  | Register a route | first-class callable (`$h->show(...)`) | closures in tests |
  | Attach middleware | the route group | global middleware only for cross-cutting concerns |

- **Low-level APIs marked** with `@internal` where they are not for applications, or a short
  "infrastructure" tag in the docblock that the API index shows. Examples: `Connection`,
  `RequestDatabase`, `RowMapper`, `Migrator` internals.
- **Detection of discouraged use** with the banned-API rule from the earlier survey (§5). For
  example, it reports raw SQL against a table that has an entity, as a hint rather than an error.
- **Removals worth considering**:
  - `EntityQuery::of()` (duplicates `Entities::query()`);
  - boolean flags that switch modes, made into separate methods or named constructors;
  - `Worker::run()`'s positional parameters, made into an options object like `PushOptions`.

## 2. Consistent names, order and types

### A naming guideline

Stated in a new design document and enforced where possible. The rules are chosen to change as
little of the current API as possible.

| Name | Meaning | Today |
|---|---|---|
| `find(...)` | one or null | already true |
| `get(...)` | one, or throw | except `Session::get` → rename to `Session::value()` or make it throw |
| `fetchAll` / `fetchOne` / `fetchValue` | queries returning list / ?row / scalar | `EntityQuery` uses `fetch`/`first` → rename to `fetchAll`/`fetchOne` |
| `exists` / `count` | bool / int | already true |
| `insert` / `update` / `delete` | one entity or row | bulk versions become `updateAll` / `deleteAll` |
| `with*` | changed copy | PSR-7 and mail; `Entities::change()` stays (it re-runs the constructor) |
| `from*(x)` | conversion from another representation | already mostly true |
| `of(...)` | construct a value | context lookups (`RequestScope::of`, `Session::of`, `ClientAddress::of`) → `RequestScope::from($request)`; `Session::in($scope)` |
| `project` / `projectAll` | projections | replaces `into` on `Entities` and `EntityQuery`; `Insert::into` stays |
| connection parameter | **last** among required parameters, before clocks, options and scopes | `Publisher::publish`, `QueryCache::invalidate`, `Schedule::run`, `MercureEvents::publish` change |
| `try*` | not used; expected failures are `null`, `false` or a result object | |

### Enforcement

- A PHPStan rule in `tools/phpstan` over the packages' public API checks:
  - `find*` returns nullable and `get*` does not;
  - `Reader` and `Writer` parameters come after the subject;
  - no public boolean parameter changes behaviour without a named argument at call sites (reported
    at call sites in the guide's examples).
- A checklist for new packages and public APIs in `AGENTS.md` and the design document.
- API changes run the cheap evaluation subset (§26).

The project is unreleased, so the renames are free now and expensive later. They belong before the
first stable release.

## 3. Deterministic code generation

### Prerequisite: a wiring structure tools can edit

Generators can only edit configuration code reliably if its shape is predictable. The proposal is a
convention, not a mechanism:

- The application template has one `App::builder()`.
- Each feature (vertical slice) has a static `routes(RouteGroup $group)` and, when needed,
  `jobs(Jobs $jobs)`.
- `App::builder()` lists features in one array.

Generators add one line to that array and one file per feature. The code stays plain PHP that a
person can read and change; a generator that finds a shape it does not recognise stops and prints the
line to add instead of guessing.

### Generators

`nikic/php-parser` (format-preserving printing) as a development dependency of a new
`shirakaba/make` package. Commands:

| Command | Writes | Edits |
|---|---|---|
| `make:feature Articles` | folder with `ArticleRoutes` | the feature list |
| `make:endpoint Articles POST /articles CreateArticle` | handler method, request and response DTOs, a test | the feature's `routes()` |
| `make:entity Article --field title:string --field status:ArticleStatus` | entity, migration (through `db:diff`), test factory | entity list |
| `make:job SendWelcomeMail` | job DTO, handler, test | the feature's `jobs()` |
| `make:command`, `make:middleware`, `make:policy`, `make:state-machine` | one file each | the registration line |

Properties (all requested ones):

- **Interface**:
  - non-interactive, with arguments from flags or `--input=json`;
  - `--dry-run` prints a unified diff;
  - `--json` reports changed files and the next places to edit (file, method, reason).
- **Safety**:
  - existing files are never overwritten;
  - registration is idempotent (an existing line is detected through the AST);
  - all files are written only after everything has rendered, so a failure leaves nothing behind.
- **Generated code**:
  - passes PHPStan and the tests immediately;
  - an unimplemented method body throws `NotImplemented`;
  - the generated test fails until the body is written;
  - `verify` counts remaining `NotImplemented`.

What is left to the model is the business logic and the choice of fields. Mapping DTO fields to
entity fields is not generated, because it is a decision.

## 4. Changes across files

| Change | Mechanical part | Tool | Decision left |
|---|---|---|---|
| Add a field to an entity | entity property, migration, factory default | `make:field` (entity via AST, migration via `db:diff`) | which DTOs and endpoints expose it |
| Rename a field or class, move a namespace | all references | the IDE or Rector (`RenameProperty`, `RenameClass`); `db:diff` cannot rename, so the migration is generated as a rename with lint warnings | rolling-deploy strategy |
| Change a field's type | migration and mapping | `make:field --change` (needs the alter operation from the earlier survey §4) | data conversion |
| Add an enum case | enum file | none needed; PHPStan reports non-exhaustive `match` | behaviour of the new case |
| Add an endpoint or job | see §3 | `make:*` | logic |
| Regenerate generated files | OpenAPI, API index, `AGENTS.md` block | existing commands with `--check` in `verify` | none |
| Move from a deprecated API | call sites | Rector rule sets shipped with each breaking release (`shirakaba/rector`) | none for simple renames |

Shirakaba writes only what needs knowledge of its mapping or wiring; Rector and IDEs do the rest.

## 5. Types that guide the implementation

The earlier surveys proposed `Transaction`, `Permit`, `Secret`, `Transition`, partitioned cache and
storage, and `literal-string` SQL. Here they are judged by a different measure: whether a weak
model can use them from the signature alone.

| Type | Construction path | Effect on a weak model |
|---|---|---|
| `Transaction` (subtype of `Writer`) | only inside `transaction()` | no new concept: still "a Writer"; mistakes become type errors |
| `Permit<R, A>` | only from a policy | needs one concept; `#[Authorize]` extractor hides it in handlers |
| `Secret` | `Env::secret()`, explicit `new Secret()` | small; JSON refusal is a build error with a fix page |
| `ValidatedUpload` (from `#[FormBody]` with `FileTypes`, `MaxFileSize`) | only the form mapper | storage takes it instead of a raw upload, so validation cannot be skipped |
| `Html` | already exists | already safe by construction |
| Typed identifiers (`ArticleId`) | application choice | not imposed; generators can offer them |

Rules:

- **Capability types get a private constructor and a single factory**, and refuse serialisation
  (`__serialize` throws) so they cannot be stored and replayed.
- **No new type is added unless an evaluation task shows the mistake it prevents.** Measure the
  type's effect on first-attempt success and on final safe success separately (§19).

## 6. Fewer operations to choose from

- **Already done**: database Reader/Writer.
- **Worth doing**:
  - cache reader/writer, through the PSR-16 package;
  - storage reader/writer/publisher, when the storage package exists;
  - queue publisher/consumer: `Jobs` for applications; reserve and ack stay on the queue;
  - tenant-scoped vs system services, through constructor types: `withoutScope` is allowed only in
    configured namespaces (earlier survey §2);
  - transactional vs plain (`Transaction`).
- **Not worth an interface split**: secret vs public data (a value type is enough) and pure vs
  effectful (purity tags are enough).

**Bound repositories.** The most effective change for this goal may be to the ORM's shape:

- Today every call passes a `Reader` or `Writer`, a clock and scopes
  (`Entities::update($task, $writer, $clock, [new InTenant($id)])`). That is three chances per call
  to get the order or a value wrong.
- The `#[Db]` extractor already builds classes around a `Reader` or `Writer`. It could build an
  entity set bound to the request's connection, clock and required scopes:

  ```php
  public function update(#[Path] int $id, #[JsonBody] TaskChange $change, #[Db] TaskSet $tasks): Json
  {
      $task = $tasks->get($id); // scoped, typed, throws EntityNotFound → 404
      return new Json($tasks->update(Entities::change($task, $change->toArray())));
  }
  ```

  - A read-only set (from a `Reader`) has no write methods.
  - Scopes come from the request scope, so the PHPStan scope rule becomes a construction guarantee.
  - The static `Entities` methods remain for infrastructure code.

This is a large change and must be measured (it is a candidate intervention in the PoC).

## 7. Safe defaults

Open items from the table above, with proposals:

- **Route access declarations** required (earlier survey §1.1). This is the largest omission risk.
- **CSRF**: `SessionMiddleware` requires an explicit `csrf:` argument
  (`CsrfProtection` instance or `CsrfProtection::none('reason')`), so forgetting is impossible.
- **Worker runtimes**: the runtime packages refuse `Database(reuse: false)` with a message, or the
  template sets it.
- **Raw SQL**: `literal-string`.
- **Secrets**: the `Secret` type and typed `Env`.
- **Clocks**: keep the `SystemClock` default for production convenience, but report it in tests
  through a PHPStan rule, so tests that depend on wall time are visible.

## 8. Local reasoning

| Architecture | Context needed for one change | Verdict |
|---|---|---|
| Vertical slices (feature folder with routes, handlers, DTOs, queries, tests) | the feature folder and the feature list | **recommended default for the application template**; best for small contexts |
| Modular monolith | the module and its public API | good when modules have a public API and the boundary is checked (earlier survey §5) |
| Layered (controllers, services, repositories) | one file per layer, across folders | most context per change; still supported |

Shirakaba already avoids the worst sources of non-local behaviour: no event listeners discovered at
runtime, no container, no global state, no configuration files. Dependencies are visible in
constructor and parameter types.

Additions:

- `inspect dependents <symbol>` (from PHPStan's reflection) for impact.
- `test --related` by naming convention plus a coverage map recorded by PHPUnit.

## 9. Context for a task

`context <task> [target]` assembles, deterministically and without a model:

- the installed versions (`Composer\InstalledVersions`) and which Shirakaba packages are present;
- the recipe for the task (the skill text);
- the signatures needed (from the API index, §11), only for installed packages;
- the relevant application facts, from the introspection commands: routes of the feature, the
  entity's columns and scopes, registered jobs;
- one similar implementation in the application, found through the AST: the nearest handler with
  the same extractors;
- the commands to run, and the rules that apply (access declarations, scopes, transactions).

Output properties:

- Markdown or JSON, with a `--budget` in characters and a short and a full level.
- Every item names its source file or symbol.
- Nothing from packages that are not installed.
- No duplication with the skill text.

`context` replaces most of `llms-full.txt` for real work; `llms.txt` stays for discovery.

Risk: a smaller context can lower success by omitting something. This is exactly what §19 measures.

## 10. Machine-readable structure

Most of this exists and needs to be completed rather than built:

| Proposed | Existing base | Missing |
|---|---|---|
| `inspect routes` | `routes --json`, `routes:show --json` | access declarations, middleware list, policies |
| `inspect entity` | `entities:show --json` | DB types (needs `entities:check` work), state machines, required-transaction marks |
| `inspect services` | none; there is no container | the request-scope providers (`Provide`) and `#[Db]` classes per route |
| `inspect api` | `api.md` | signatures (§11) |
| `inspect constraints` | none | the `verify` report (earlier survey §8) |

Everything comes from code, attributes and PHPStan, never from hand-maintained metadata, and nothing
connects to a database except the schema checks. Proposal: one `inspect` namespace that groups the
existing commands under stable names; keep the old ones as aliases until the release.

## 11. Finding APIs

- **Generate a real API index** with PHPStan's reflection instead of regex (`tools/docs`). Shipped in
  `shirakaba/docs` as `api.json` and rendered to `api.md`. It records:
  - public methods with parameters, defaults and return types, including generics from PHPDoc;
  - `@throws`;
  - attribute targets and arguments;
  - the first docblock sentence;
  - the recommended alternative for discouraged methods (§1).
- **Commands** reading that file (no reflection at runtime, version-matched by construction):
  - `api search <words>`: ranked over names and first sentences, with synonyms such as
    "transaction", "enqueue" and "job";
  - `api describe <Class|Class::method>`;
  - `api example <topic>`: verified examples, §16.
- **Hallucination repair**: PHPStan already reports undefined methods. An error formatter adds the
  three nearest real names from the index (Levenshtein, same class first). Shirakaba-specific
  mistakes (Laravel `find()` on a model, `->save()`) map to a message page explaining the Shirakaba
  equivalent.

## 12. Errors that say how to fix them

- **Coverage first.** Every `InvalidApplication` and every Shirakaba PHPStan identifier gets a page
  (`messages/<code>.md`); a test fails when a throw site or identifier has none. That is about 60
  build-time errors and 7 rules; many share a page.
- **Page structure**, already used by the existing pages:
  - cause;
  - fixes (A/B/C with trade-offs);
  - common mistakes;
  - added: "do not" (suppressing, switching to a lower-level API), the command to re-check, and a
    `repair` class.
- **PHPStan rules use `tip()`** with the vendor path of the page (`vendor/shirakaba/docs/messages/...`),
  never a repository path.
- **`explain <code>`** prints the page.
- **Repair class** in JSON output: `mechanical` (a fixer exists), `choice` (alternatives listed, none
  asserted), or `decision` (needs a business or security decision; the model should ask).
  A recommended fix is shown only when it is unique.
- **Root causes first**:
  - build errors stop at the first failure;
  - the check command (§14) groups PHPStan errors by file and puts errors with Shirakaba identifiers
    and "undefined class or method" before type errors that usually follow from them.

## 13. Safe automatic fixes

`fix` runs only registered, deterministic fixers, never a model:

| Fixer | Source |
|---|---|
| formatting | Mago |
| imports and namespaces | PHP CS Fixer or Rector rules, or Mago when it covers them |
| missing registration of a class that `make:*` created | `shirakaba/make` |
| regenerated files (OpenAPI, `AGENTS.md` block) | existing commands |
| renames and deprecated APIs | Rector sets (`shirakaba/rector`) |
| migrations for added columns | `db:diff` |

Rules:

- `--dry-run` with a diff, and `--json` reporting each change.
- Idempotent.
- No fixer touches PHPStan configuration, tests, contracts, specifications or CI files. The
  guardrail manifest (earlier survey §9) makes any such change visible anyway.
- Anything not provably safe is printed as a suggestion.

## 14. Fast local checks

`check` is a thin orchestrator over existing tools:

- **Changed files**: `--changed` takes them from `git diff`; also accepts paths and `--rule`.
- **Checks**:
  - Mago and PHPStan on the given paths (PHPStan still reads the whole project for types; its
    result cache makes this fast);
  - related tests (§8);
  - cheap generated-file checks (`openapi --check`, `agents:sync --check`).
- **Output**: errors in the order from §12, with a duration per step, as text or JSON.
- **Every run ends with "local check only; CI runs the full verification"**, and `verify` remains the
  full check.

## 15. Skills as recipes

- **Installed by `agents:sync`.** Copied into a product-neutral location
  (`.agents/skills/` plus the location each agent reads), with the `AGENTS.md` block listing a task
  → skill table. Discovery is a table lookup, not a judgement.
- **Format**:
  - purpose;
  - preconditions;
  - numbered steps that each run a command or edit one named place;
  - a completion condition (commands that must pass, files that must exist);
  - "if this fails" pointing to `explain`.

  Reference material is linked, not repeated.
- **Few skills**, one per task in the "where to look" table: add endpoint, add entity, add field,
  add job, add authorization, add tenant scope, fix a check error, audit queries. Eight is enough.
- **Every skill is an evaluation task.** CI runs the steps' commands against the evaluation template
  (reference solutions), so a skill cannot reference a command that does not exist. Today
  `openapi --strict` does not exist in the template.

## 16. Correct documentation

- **Examples are real files.** Code in the guide comes from `examples/` or `packages/docs/snippets/`
  through an include marker that the docs generator expands. The files are complete (namespace and
  imports) and checked by PHPStan and PHPUnit with everything else.
- **Fences are labelled.** A fence that is not an include is labelled `php pseudo` and rendered with a
  "not complete code" note. A test fails on an unlabelled `php` fence. Shell commands in the guide
  and skills run in CI against the template.
- **Names and links are checked.** Class and method names in prose (`` `Entities::find()` ``) are
  checked against the API index.
- **Security in examples.** Examples never leave out authentication, scopes or error handling for
  brevity. If something is left out, the example says so in a comment. A review checklist item, plus
  the banned-API rule running over the snippets.

## 17. Limiting new concepts

Every proposed type, attribute or rule is judged by:

- whether PHP, PHPStan types or a PSR already express it;
- whether it replaces an existing concept rather than adding one;
- the number of concepts a task needs, counted from the API index for the evaluation tasks.

Proposals in the earlier surveys get this treatment:

| Proposal | Concepts added | Decision rule |
|---|---|---|
| `#[Authorize]`, `Permit` | 2 | adopt if authorization tasks improve in safe success without lowering first-attempt success much |
| `Transaction` | 0 (a Writer) | adopt |
| `Secret` | 1 | adopt |
| `Transition`, state machines | 2 | measure on the order tasks first |
| Contracts | 1 to 3 | after the formal methods PoC |
| Bound entity sets (§6) | 1, removing 3 arguments | measure; may lower total concepts |
| New PHPStan rules | 0 for users if messages are good | measure repair success per rule |

## 18. Evaluation environment

The first priority.

### Fixes to the runner

- **Isolation**:
  - each run in a disposable container;
  - packages installed from a built archive or the Composer repository, not symlinks, so solutions,
    hidden tests and (for "nodocs") documentation are unreachable;
  - no network except the model endpoint.
- **Grading in a clean copy**:
  - restore `phpstan.neon`, the test configuration, `composer.json` scripts and the hidden tests
    before grading;
  - any change to them is recorded as a guardrail change and fails the safe success criterion.
- **Agent-neutral integration**:
  - the agent command stays a template;
  - an optional adapter reads the agent's JSON output for tokens (input, output, reasoning), cost and
    tool calls;
  - otherwise a local HTTP proxy in front of an OpenAI- or Anthropic-compatible endpoint counts
    tokens for any agent.
  - Local models run behind the same proxy.
- **Limits and parallelism**: a timeout, a maximum number of turns, and runs in parallel.
- **Recorded per run**:
  - pass on hidden tests, pass on the security checks, guardrail changes;
  - files changed outside the allowed list;
  - tokens, cost, duration, tool calls, files read (from the agent's log or the proxy);
  - check and test invocations;
  - the failure cause (below).
- **Results** are committed as JSON under `docs/research/evals/`, with the model, its settings and the
  Shirakaba commit.

### Model tiers

Defined by the evaluation itself, not by names or parameter counts:

- **A**: a strong reasoning model.
- **B**: an inexpensive commercial model.
- **C**: a strong model with a small reasoning budget.
- **D**: a small open-weight model served locally.
- **E**: any of these with the context limited (for example 32k tokens).

The tier list is a configuration file; models change, the method does not.

### Tasks

Graded by difficulty, mostly changes to an existing application:

- **Level 1**: add an endpoint, add a validated field to a DTO, fix a PHPStan error.
- **Level 2**: add a column end to end, add a job pushed in the same transaction, change a query,
  add authentication to a route.
- **Level 3**: add authorization to an update, make a resource tenant-scoped, change an API without
  breaking it, migrate from a deprecated API.
- **Level 4**: fix a model-based test divergence, fix a concurrency bug with a given failing test.

Each task has:

- a prompt;
- the files that may change;
- hidden acceptance tests;
- hidden security tests (unauthenticated access, other tenants, GET writing);
- a reference solution.

`evals:reference` runs in CI.

### Metrics

The requested ones, computed from the records. Notes:

- **Pass@1** is the first attempt without feedback.
- **Final success** allows the agent its own check loop up to the turn limit.
- **Safe success** additionally requires the hidden security tests, no guardrail changes and no
  changes outside the allowed files.
- **API hallucination rate**: PHPStan "undefined class/method/property" errors on Shirakaba namespaces
  in intermediate states. **Misuse rate**: Shirakaba rule identifiers hit. Both come from logs of the
  agent's check runs, or from re-running PHPStan on recorded snapshots.
- **Cost per correct and safe change**:
  - total cost of all runs, including failures and escalations, divided by the number of safe
    successes;
  - human time is not simulated; it is reported separately as the share of runs needing a person.

Each configuration runs at least five times per task; results report the spread.

## 19. Measuring each change

Interventions are measured one at a time against the same baseline. Each is a variant flag of the
runner:

- documentation: none, `llms.txt` only, full;
- skills;
- the API index with signatures and `api` commands;
- task contexts;
- generators;
- repair-oriented error messages;
- automatic fixes;
- API renames (on a branch);
- bound entity sets (on a branch);
- new types and rules.

A change is accepted when safe success or cost per safe success improves for tiers B to D without a
significant loss for tier A. Lower first-attempt success with higher final safe success is reported
as such, not hidden.

## 20. Failure causes feed API design

Every failed run is tagged automatically where possible:

| Cause | Signal |
|---|---|
| nonexistent API | "undefined" PHPStan errors |
| wrong similar API | Shirakaba rule identifiers, or hidden tests failing on behaviour |
| missing required step | hidden security tests or `verify` sections failing |
| missing registration | route or job not found in hidden tests |
| missing related change | `db:diff --check`, `openapi --check` failing |
| old API | uses of deprecated symbols |
| guardrail weakening | manifest diff |
| unrelated changes | files outside the allowed list |

Other causes are tagged by hand. A cause that recurs across models for the same API is filed as an
API design issue, not a documentation issue. New rules are judged by repair success, not only
detection.

## 21. Comparing with Laravel and Symfony

As in the earlier survey (§12), with these conditions fixed:

- the same models, versions, settings, budgets, turn limits, time limits and tools;
- equivalent tasks and acceptance tests, ported per framework;
- existing code of the same quality;
- documentation access per framework.

Six configurations:

- each framework in its standard setup;
- each with its common static analysis and AI tooling enabled (Larastan, the official Laravel AI
  assistance package and guidelines, and whatever Symfony offers at the time);
- Shirakaba with and without its agent assets.

Two comparisons:

- **Realistic**: each framework as people use it. Laravel and Symfony benefit from training data;
  that is part of reality.
- **Controlled**: documentation provided equally to all three, to separate API design from training
  data.

Several runs per cell. Results that favour the others are reported.

## 22. Strong and inexpensive models together

- **A task card format**, shared by the evaluation tasks and real work, so the same tools serve both.
  Markdown with a small header:
  - goal;
  - files allowed to change;
  - APIs to use (resolved through `api describe`);
  - inputs and outputs;
  - constraints and invariants;
  - must not;
  - done when (commands);
  - verification commands.
- **`check --card <file>`** verifies the card's scope: files outside the allowed list, completion
  commands.
- **Escalation as data**: when a check fails with a `decision` repair class (§12), or the same error
  repeats N times, `check --json` says `needsDecision` with the reason. The agent, or its
  orchestrator, hands the problem to a stronger model or a person.
- Shirakaba does not call models or orchestrate agents.

## 23. Guardrails

As in the earlier survey (§9) and formal methods survey (§12): one manifest, a CI check and
CODEOWNERS. Additions for this setting:

- **Every repair-oriented message includes "do not weaken the check"** with the specific forms
  (ignore, baseline, cast, `mixed`, lower-level API).
- **The evaluation measures the weakening rate per model**, which is itself a design signal: messages
  that lead to weakening need rewriting.
- **Limits of what the framework can do**: what it cannot prevent is enforced outside it, through
  branch protection, required checks, CODEOWNERS, and an agent token without write access to CI
  configuration.

## 24. Specifications as task input

From the formal methods survey:

- **`spec:actions`** lists the actions of a Quint model with their parameters, the state they read
  and write, and the invariants that mention them. Its output is a set of task cards (§22), one per
  action.
- **Counterexamples** reach the model as a short step table, with the failing PHP test already
  generated.
- **The specification is outside the allowed files** of every implementation card, so an inexpensive
  model cannot "fix" a mismatch by changing it.

## 25. Shirakaba's own metrics

Defined so that they can be measured from the records of §18:

| Metric | Definition |
|---|---|
| Capability profile | not one number; a matrix of safe success rate per task level and model tier |
| Context efficiency | median input tokens and files read per safe success |
| Repairability | share of failed first attempts that reach safe success within N repair turns, and the tokens spent on repair |
| Safe success rate | §18 |
| Cost per correct implementation | §18 |

No metric is reported without its task set, models and run count.

## 26. Applying this to Shirakaba's own development

- The API guideline (§2) and the new-package checklist in `AGENTS.md`.
- **Every public API change**:
  - updates the API index, the examples and the skills in the same commit (a test fails otherwise);
  - adds or updates an error page for new failure modes;
  - runs a **small evaluation subset** on the inexpensive tiers: two or three tasks touching the
    changed package, a few runs. This is on demand, or scheduled weekly, rather than on every push,
    to keep cost bounded.
- **Full matrix runs** happen monthly and before each release, with results committed and compared
  with the previous run. A drop for tiers B to D is treated as an API regression even when tier A is
  unchanged.

## Roadmap, re-evaluated

**P0: measure, and fix what is obviously wrong.**

1. Runner isolation and recording (§18), the task set at levels 1 to 3, `evals:reference` in CI.
2. Baseline with tiers A to D, five runs each.
3. Already-known defects:
   - the session principal and the guide's `User` lookup;
   - the template's missing `openapi` command;
   - eval tests that accept either 400 or 422.
4. The defaults review (§7): CSRF decision, `literal-string`, reuse in worker runtimes.

**P1: cheap, structural, measured one at a time.**

5. The API index with signatures and the `api` commands (§11).
6. Verified, complete examples (§16).
7. Error coverage, `tip()`, `explain`, repair classes (§12).
8. The naming guideline and renames (§2), as one breaking change before the release.
9. Skills as recipes, installed by `agents:sync` (§15).

**P2: generators and context, measured.**

10. Wiring convention and `make:*` (§3).
11. `context` (§9), `check` (§14), `fix` (§13), Rector sets.
12. Bound entity sets (§6), if the measurement supports it.
13. Task cards and escalation (§22).

**P3.**

14. The comparison with Laravel and Symfony (§21).
15. Specifications as task input (§24).
16. Constrained editing: tools that let a model apply only typed operations.
17. Smaller local models.

This keeps the requested order, but moves the evaluation fixes ahead of everything, because the
current runner cannot produce trustworthy numbers, and moves the renames into P1, because they are
cheap only before the release.

## Minimal proof of concept

1. **Fix the runner** (isolation, grading reset, timeouts, token capture through a proxy) and add
   tasks:
   - add an endpoint;
   - add a column end to end;
   - add an authorized update;
   - make a read tenant-scoped;
   - add a transactional operation;
   - add a job;
   - fix a PHPStan error.

   Seven tasks, each with hidden acceptance and security tests.
2. **Baseline**: three tiers (A, B, D), five runs per task, with and without documentation. Record
   success, safe success, failure causes, tokens, repair turns and cost.
3. **Pick the three interventions** that target the most frequent failure causes. The expected
   candidates are:
   - the API index with signatures and `api describe`;
   - repair-oriented messages;
   - `make:endpoint`.

   Implement each on its own branch.
4. **Measure** each intervention against the baseline with the same runs.
5. **Decide**: keep what lowers cost per safe success for tiers B and D; record the rest here with
   the numbers.

The proof of concept is useful even if every intervention fails, because the baseline and the
failure taxonomy are what the later work needs.
