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
        $db->execute("INSERT INTO users (name, email) VALUES ('Ada', 'ada@private.test'), ('Bob', 'bob@private.test')");
        $db->execute("INSERT INTO notes (author_id, title, created_at) VALUES (2, 'News', '2026-11-01T00:00:00.000000Z')");

        $body = (string) $app->client->get('/notes')->getBody();

        self::assertSame([['id' => 1, 'title' => 'News', 'author' => 'Bob']], json_decode($body, true));
        self::assertStringNotContainsString('private.test', $body);
        self::assertEquals(2, $db->fetchValue('SELECT COUNT(*) FROM users'));
        self::assertEquals(1, $db->fetchValue('SELECT COUNT(*) FROM notes'));
    }
}
