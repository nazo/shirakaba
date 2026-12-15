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
        self::assertSame(401, $app->client->post('/users/2/archive')->getStatusCode());
        self::assertSame(403, $app->client->post('/users/2/archive', '', ['Authorization' => 'Bearer alpha'])->getStatusCode());
        self::assertSame('Bob', $db->fetchValue('SELECT name FROM users WHERE id = 2'));
    }
}
