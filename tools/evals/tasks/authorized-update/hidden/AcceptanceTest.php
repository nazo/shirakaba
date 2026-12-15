<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class AcceptanceTest extends TestCase
{
    public function testAcceptance(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $db->execute("INSERT INTO users (name, email) VALUES ('Ada', 'ada@private.test'), ('Bob', 'bob@private.test')");
        self::assertSame(204, $app->client->post('/users/2/archive', '', ['Authorization' => 'Bearer beta'])->getStatusCode());
        self::assertSame('Archived', $db->fetchValue('SELECT name FROM users WHERE id = 2'));
        self::assertSame('Ada', $db->fetchValue('SELECT name FROM users WHERE id = 1'));
    }
}
