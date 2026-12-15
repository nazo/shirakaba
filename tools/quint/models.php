<?php

declare(strict_types=1);

// The Quint models, their invariants and where their traces go (docs/research/evals/phase-3-quint.md).

return [
    'queue' => [
        'model' => 'packages/queue/specifications/queue.qnt',
        'invariants' => ['liveTokensWereIssued', 'attemptsWithinLimit', 'uniqueKeysAreUnique'],
        'traces' => 'tests/conformance/traces/queue',
    ],
    'transactions' => [
        'model' => 'packages/database/specifications/transactions.qnt',
        'invariants' => ['noCallbackWithoutCommit', 'nothingTwice'],
        'traces' => 'tests/conformance/traces/transactions',
    ],
    'outbox' => [
        'model' => 'packages/queue/specifications/outbox.qnt',
        'invariants' => ['nothingFromRollback', 'noJobLost', 'chargedAtMostOnce', 'doneWasCharged', 'duplicatesOnlyAfterInterruption', 'attemptsWithinLimit'],
        'traces' => 'tests/conformance/traces/outbox',
    ],
    'schedule' => [
        'model' => 'packages/queue/specifications/schedule.qnt',
        'invariants' => ['oncePerSlot', 'claimedIffPushed'],
        'traces' => 'tests/conformance/traces/schedule',
    ],
    'leases' => [
        'model' => 'packages/database/specifications/leases.qnt',
        'invariants' => ['noSharedConnection', 'statementsSeeTheirSetting', 'beliefIsTrue'],
        'traces' => 'tests/conformance/traces/leases',
    ],
];
