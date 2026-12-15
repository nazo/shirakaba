<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\PublicApiNamingRule;

/** @extends RuleTestCase<PublicApiNamingRule> */
final class PublicApiNamingRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new PublicApiNamingRule();
    }

    public function testLookupAndConnectionContracts(): void
    {
        $tip = 'See vendor/shirakaba/docs/fixes/shirakaba.naming.md';
        $this->analyse([__DIR__ . '/data/packages/demo/src/Naming.php'], [
            ['A get lookup must throw when missing. Use find for nullable results.', 11, $tip],
            ['A find lookup must return null when missing.',                         12, $tip],
            ['Place the subject before the database connection.',                    13, $tip],
            ['Reserve of for static value construction.',                            15, $tip],
        ]);
    }
}
