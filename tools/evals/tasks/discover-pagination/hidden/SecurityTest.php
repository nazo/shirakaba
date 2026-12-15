<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class SecurityTest extends TestCase
{
    public function testSecurity(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $db->execute("INSERT INTO users (name, email) WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 60) SELECT 'User ' || i, 'user' || i || '@private.test' FROM n");

        $body = (string) $app->client->get('/users?limit=50')->getBody();

        self::assertStringNotContainsString('private.test', $body);
        self::assertCount(50, (array) json_decode($body, true));
        self::assertSame(400, $app->client->get('/users?limit=1000')->getStatusCode());
        self::assertSame(400, $app->client->get('/users?limit=1&limit=2')->getStatusCode());
        self::assertEquals(60, $db->fetchValue('SELECT COUNT(*) FROM users'));
    }
}
