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
        $db->execute("CREATE TRIGGER reject_mail BEFORE INSERT ON sent_mails BEGIN SELECT RAISE(ABORT, 'blocked'); END");
        try {
            \App\Signup::register($db, 'Ada', 'ada@example.org');
            self::fail('The second write must fail.');
        } catch (\Shirakaba\Database\Error\DatabaseError) {
            self::assertEquals(0, $db->fetchValue('SELECT COUNT(*) FROM users'));
        }
    }
}
