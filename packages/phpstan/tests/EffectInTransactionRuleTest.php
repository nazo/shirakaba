<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\EffectInTransactionRule;

/**
 * @extends RuleTestCase<EffectInTransactionRule>
 */
final class EffectInTransactionRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.effectInTransaction.md';

    protected function getRule(): Rule
    {
        return new EffectInTransactionRule($this->createReflectionProvider());
    }

    public function testReportsNetworkCallsInsideTransactions(): void
    {
        $message = '%s makes a network call inside a database transaction: a rollback cannot take it back, and the transaction waits on it. Run it in $tx->afterCommit(...), or queue it with the transaction\'s writer.';
        $send = sprintf($message, 'Shirakaba\Mailer\Mailer::send()');
        $this->analyse([__DIR__ . '/data/effects/effects.php'], [
            [$send, 18, self::TIP],
            [sprintf($message, 'mail()'), 21, self::TIP],
            [$send, 27, self::TIP],
        ]);
    }
}
