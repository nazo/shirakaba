<?php

declare(strict_types=1);

// Checks each model's invariants with Apalache for every behaviour up to a number of steps
// (docs/research/evals/phase-3-quint.md). Quint runs Apalache itself when Java 21 is on the PATH;
// otherwise set APALACHE_ENDPOINT to a running server, such as one started with
//
//     docker run --rm -p 8822:8822 -v ~/.quint/apalache-dist-0.62.4/apalache:/apalache:ro \
//         eclipse-temurin:21-jre java -jar /apalache/lib/apalache.jar server --port=8822
//
// Six steps hold the shortest run that broke attemptsWithinLimit before the fix; each step more
// multiplies the time by about ten.

$root = dirname(__DIR__, 2);
$steps = $argv[1] ?? '6';
/** @var array<string, array{model: string, invariants: list<string>, traces: string}> $models */
$models = require __DIR__ . '/models.php';
$endpoint = getenv('APALACHE_ENDPOINT');
foreach ($models as $model) {
    $command = [
        $root . '/tools/quint/node_modules/.bin/quint',
        'verify',
        $root . '/' . $model['model'],
        '--invariants',
        ...$model['invariants'],
        '--max-steps=' . $steps,
        '--verbosity=1',
    ];
    if (is_string($endpoint) && $endpoint !== '') {
        $command[] = '--server-endpoint=' . $endpoint;
    }
    $process = proc_open($command, [1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        exit(1);
    }
}
