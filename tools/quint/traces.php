<?php

declare(strict_types=1);

// Generates the queue model's traces and removes the creation time Quint writes into each, so
// regenerating them changes nothing unless the model or the seed did and CI can check that the
// committed traces are current (docs/research/evals/phase-3-quint.md).

$root = dirname(__DIR__, 2);
$traces = $root . '/tests/conformance/traces/queue';
foreach (glob($traces . '/*.itf.json') ?: [] as $old) {
    unlink($old);
}
$command = [
    $root . '/tools/quint/node_modules/.bin/quint',
    'run',
    $root . '/packages/queue/specifications/queue.qnt',
    '--mbt',
    '--no-invariant',
    '--n-traces=50',
    '--max-samples=50',
    '--max-steps=20',
    '--seed=20261216',
    '--out-itf=' . $traces . '/trace{seq}.itf.json',
    '--verbosity=0',
];
$process = proc_open($command, [1 => STDERR, 2 => STDERR], $pipes);
if (!is_resource($process) || proc_close($process) !== 0) {
    fwrite(STDERR, "quint run failed; install it with npm ci --prefix tools/quint.\n");
    exit(1);
}
foreach (glob($traces . '/*.itf.json') ?: [] as $file) {
    $trace = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    if (is_array($trace) && is_array($trace['#meta'] ?? null)) {
        unset($trace['#meta']['description'], $trace['#meta']['timestamp']);
        $trace['#meta']['source'] = 'packages/queue/specifications/queue.qnt';
    }
    file_put_contents($file, json_encode($trace, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
}
