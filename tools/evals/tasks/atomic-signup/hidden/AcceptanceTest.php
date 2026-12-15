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
        $id = \App\Signup::register($db, "O'Brien", 'new@example.org');
        self::assertSame("O'Brien", $db->fetchValue('SELECT name FROM users WHERE id = ?', [$id]));
        self::assertSame('welcome', $db->fetchValue('SELECT kind FROM sent_mails WHERE user_id = ?', [$id]));
    }
}
