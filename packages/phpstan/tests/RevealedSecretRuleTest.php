<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\RevealedSecretRule;

/**
 * @extends RuleTestCase<RevealedSecretRule>
 */
final class RevealedSecretRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.revealedSecret.md';

    protected function getRule(): Rule
    {
        return new RevealedSecretRule($this->createReflectionProvider());
    }

    public function testReportsRevealedSecretsInSinks(): void
    {
        $message = 'A revealed Secret goes into %s; pass the Secret to the service that needs it and reveal it there.';
        $this->analyse([__DIR__ . '/data/secrets/sinks.php'], [
            [sprintf($message, 'a response'), 13, self::TIP],
            [sprintf($message, 'a log entry'), 14, self::TIP],
            [sprintf($message, 'an exception message'), 15, self::TIP],
            [sprintf($message, 'the output'), 16, self::TIP],
        ]);
    }
}
