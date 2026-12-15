# Verification and API discovery

Teams registers RouteCommands, OpenApiCommand and VerifyCommand on its console.
Supply VerifyCommand::register with the console builder, project root, an application
builder factory and a function rendering the OpenAPI JSON from that builder.
AgentCommands registers discovery when the development documentation is installed.

Run these commands from the installed project. CI exercises them after creating Teams.

```sh
php bin/app setup
php bin/app routes --json
php bin/app api search AppBuilder
php bin/app api describe AppBuilder::get
php bin/app api example AppBuilder
php bin/app explain route-access
php bin/app explain shirakaba.requiredScope
php bin/app verify
```

Search the installed version before copying a signature. Examples come from checked
PHP files in the docs package. Only some symbols have examples. Follow the first
cause of a failure and use the diagnostic page to distinguish a mechanical edit from
a choice about application behaviour.

Verification builds the app, runs the application's extra checks, compares the rendered
specification with openapi.json, runs PHPStan and runs PHPUnit. Extra checks are closures that
return a list of problems; Teams compares its entities with the database:

```php
VerifyCommand::register($cli, $root, $builder, $openApi, extra: [
    'schema' => static fn (): array => SchemaCheck::entities([Order::class, Payment::class], App::database()->connect()->reader()),
]);
```
 A skipped check prevents success. Use `--format=json`,
`--format=sarif` or `--format=github` for automation. Local verification needs no Git
history. For intentional API changes, regenerate and review the specification.

```sh
php bin/app openapi --strict > openapi.json
git diff -- openapi.json
```

## Comparing changes in CI

Teams includes a GitHub Actions workflow. Pull requests compare the base commit
with the checked-out merge result. Pushes to main compare the previous and new tips.
The first push has no previous commit. Fetch both revisions to reproduce a comparison
locally, for example before opening a pull request.

```sh
php tools/compare.php origin/main HEAD
```

The comparison reads committed files only. CI runs the base revision's comparison
script. It reports reductions in PHPStan level, removed tests and assertions,
lost route protections and selected scope checks as errors. Review warnings for
changes to configuration, API specifications and assertion arguments. Adding a
test or editing ordinary application code requires no baseline update.

A renamed test can look like a removal. Inspect the source diff when a check fails.
Indirect calls and dynamically constructed SQL can escape detection. Keep independent
tests for anonymous clients and users from another organisation.
