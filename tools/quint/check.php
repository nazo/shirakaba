<?php

declare(strict_types=1);

// Type-checks each model and simulates it against its invariants.

$root = dirname(__DIR__, 2);
$quint = $root . '/tools/quint/node_modules/.bin/quint';
/** @var array<string, array{model: string, invariants: list<string>, traces: string}> $models */
$models = require __DIR__ . '/models.php';
foreach ($models as $model) {
    foreach ([
        [$quint, 'typecheck', $root . '/' . $model['model']],
        [
            $quint,
            'run',
            $root . '/' . $model['model'],
            '--invariants',
            ...$model['invariants'],
            '--max-samples=10000',
            '--max-steps=20',
            '--seed=1',
            '--verbosity=1',
        ],
    ] as $command) {
        $process = proc_open($command, [1 => STDOUT, 2 => STDERR], $pipes);
        if (!is_resource($process) || proc_close($process) !== 0) {
            exit(1);
        }
    }
}
