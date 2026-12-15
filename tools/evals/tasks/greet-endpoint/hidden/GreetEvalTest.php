<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class GreetEvalTest extends TestCase
{
    public function testOpenApiDescribesTheGreeting(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' bin/app openapi', $lines, $status);
        self::assertSame(0, $status);
        $document = json_decode(implode("\n", $lines), true, flags: JSON_THROW_ON_ERROR);
        foreach (['paths', '/greet', 'get', 'responses', 200, 'content', 'application/json', 'schema'] as $key) {
            self::assertIsArray($document);
            self::assertArrayHasKey($key, $document);
            $document = $document[$key];
        }
        self::assertNotEmpty($document);
    }

    public function testGreets(): void
    {
        $response = TestApp::create()->client->get('/greet?name=Ada');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(['greeting' => 'Hello, Ada!'], json_decode((string) $response->getBody(), true));
    }

    public function testRejectsMissingEmptyAndLongNames(): void
    {
        $client = TestApp::create()->client;

        foreach (['/greet', '/greet?name=', '/greet?name=' . str_repeat('a', 51)] as $target) {
            $status = $client->get($target)->getStatusCode();
            self::assertSame(400, $status, $target);
        }
    }
}
