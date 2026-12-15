# Explicit safety decisions

The starting checkout already included the required CSRF argument, worker flag and
lease check, and literal SQL on Reader, Writer and Sql::raw. Both runs used a modified
tree based on 7362203. The comparison measures the additional migration checks and
the removal of a redundant lease check. It cannot isolate the effect of introducing
the three original policies. No models were run.

## Focused checks

| Input | Starting checkout | Final checkout |
| --- | --- | --- |
| Session middleware without a CSRF argument | PHPStan rejected | PHPStan rejected |
| Explicit policy or explained opt-out | Accepted | Accepted |
| Dynamic SQL in four Reader methods, Writer::execute and Sql::raw | 6 rejected | 6 rejected |
| Dynamic migration statement, expression index, custom type or default | 4 accepted | 4 rejected |
| Literal SQL and the corresponding bound values | Accepted | Accepted |

The [fixture](../../../tests/conformance/safety.php.dist) marks only expected diagnostics.
The conformance test compares every line and identifier, including the absence of errors
on the safe calls. The worker tests exercise the runtime decision separately. The primary
can open with reuse enabled, but a replica without reuse must fail before its connector runs.
The same database bridge permits non-worker access without reuse. The session tests cover
an empty explanation, a protected POST and a POST with an explicit opt-out.

## Isolated comparison with the base commit

The same fixture against the original class signatures accepted the call without a
CSRF policy and all ten dynamic SQL arguments. The two new explicit CSRF calls failed
because the old constructor expected a cookie name as its second argument. With the
original RequestDatabase and the current worker scope, both worker tests failed. In
particular, the non-reusable primary returned HTTP 200 instead of 500.

To isolate those contracts, run the following from the root. Only the named classes
come from the base commit. The session support types and test harness stay current.
The final PHPUnit command is expected to fail for the old implementation.

```sh
tmp=$(mktemp -d)
root=$PWD
phpbin=$(php -r 'echo PHP_BINARY;')
for file in database/src/Reader database/src/Writer query/src/Sql session/src/SessionMiddleware \
    database-bridge/src/RequestDatabase migrations/src/Schema migrations/src/Blueprint \
    migrations/src/Column migrations/src/Index
do
    git show "7362203:packages/$file.php" > "$tmp/${file##*/}.php"
done
cp tests/conformance/safety.php.dist "$tmp/calls.php"
cp packages/session/src/SessionStore.php packages/session/src/CsrfProtection.php packages/session/src/WithoutCsrf.php "$tmp"
printf 'parameters:\n    level: max\n    scanDirectories: [.]\n' > "$tmp/old.neon"
(cd "$tmp" && "$phpbin" "$root/vendor/phpstan/phpstan/phpstan.phar" analyse -c old.neon calls.php)
php vendor/bin/phpunit --bootstrap "$tmp/RequestDatabase.php" packages/database-bridge/tests/MultipleDatabasesTest.php --filter Worker
```

## Reference tasks

Run from the repository root with the development dependencies and Docker available.

```sh
vendor/bin/phpunit tests/conformance/SafetyContractsTest.php packages/session/tests/SessionTest.php packages/database-bridge/tests/MultipleDatabasesTest.php
php tools/evals/bin/run --reference --variant=both --controls --out=/tmp/shirakaba-reference
```

The [before](phase-0d-before.json) and [after](phase-0d-after.json) reports contain one
reference solution per task with and without documentation. These tasks use ordinary
request scopes and do not configure cookie sessions. They check compatibility with
existing code. The focused tests above exercise the worker and CSRF policies directly.

Both runs passed all 16 cases and rejected all three negative controls. The reports
matched after excluding elapsed seconds. Repeating the [offline comparison](phase-0c-offline.json)
also produced the same HTTP outcomes and defect detection stages.
