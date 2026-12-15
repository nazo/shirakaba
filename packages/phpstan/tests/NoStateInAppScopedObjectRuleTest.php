<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\Internal\PackageSource;
use Shirakaba\PHPStan\NoStateInAppScopedObjectRule;

/**
 * @extends RuleTestCase<NoStateInAppScopedObjectRule>
 */
final class NoStateInAppScopedObjectRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.appScopedState.md';

    protected function getRule(): Rule
    {
        return new NoStateInAppScopedObjectRule(new PackageSource(['#/packages/[^/]+/src/#']));
    }

    public function testReportsPropertyWritesOutsideTheConstructor(): void
    {
        $message = 'Demo\StatefulMiddleware lives for the whole application; writing to its properties after construction leaks state between requests (design/03-runtimes-and-scopes.md).';

        $this->analyse([__DIR__ . '/data/packages/demo/src/StatefulMiddleware.php'], [
            [$message, 28, self::TIP],
            [$message, 29, self::TIP],
            [$message, 30, self::TIP],
        ]);
    }

    public function testIgnoresObjectsThatAreNotAppScoped(): void
    {
        $this->analyse([__DIR__ . '/data/packages/demo/src/SharedState.php'], []);
    }
}
