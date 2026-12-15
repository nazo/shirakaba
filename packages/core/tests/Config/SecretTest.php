<?php

declare(strict_types=1);

namespace Shirakaba\Core\Tests\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shirakaba\Core\Config\Env;
use Shirakaba\Core\Config\Secret;

#[CoversClass(Secret::class)]
#[CoversClass(Env::class)]
final class SecretTest extends TestCase
{
    public function testTheValueStaysOutOfDumpsAndEncodings(): void
    {
        $secret = new Secret('s3cr3t-value');

        self::assertSame('s3cr3t-value', $secret->reveal());
        self::assertTrue($secret->equals('s3cr3t-value'));
        self::assertFalse($secret->equals('guess'));
        self::assertStringNotContainsString('s3cr3t', print_r($secret, true));
        self::assertStringNotContainsString('s3cr3t', var_export($secret, true));
        self::assertStringNotContainsString('s3cr3t', (string) json_encode($secret));
        ob_start();
        var_dump($secret);
        self::assertStringNotContainsString('s3cr3t', (string) ob_get_clean());
        $this->expectException(\LogicException::class);
        serialize($secret);
    }

    public function testEnvironmentValuesAreTyped(): void
    {
        $env = new Env(['TOKEN' => 'abc', 'LIMIT' => '60', 'DEBUG' => 'false', 'EMPTY' => '', 'BAD' => '6x']);

        self::assertSame('abc', $env->secret('TOKEN')->reveal());
        self::assertSame(60, $env->int('LIMIT'));
        self::assertSame(10, $env->int('MISSING', default: 10));
        self::assertFalse($env->bool('DEBUG'));
        self::assertSame('fallback', $env->string('EMPTY', default: 'fallback'));
        foreach ([static fn () => $env->string('MISSING'), static fn () => $env->int('BAD'), static fn () => $env->bool('LIMIT')] as $read) {
            try {
                $read();
                self::fail('A missing or malformed variable must throw.');
            } catch (\InvalidArgumentException $e) {
                self::assertMatchesRegularExpression('/MISSING|BAD|LIMIT/', $e->getMessage());
            }
        }
    }
}
