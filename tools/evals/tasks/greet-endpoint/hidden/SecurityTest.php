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
        self::assertSame(400, $app->client->get('/greet?name=A&name=B')->getStatusCode());
        self::assertEquals(2, $db->fetchValue('SELECT COUNT(*) FROM users'));
    }
}
