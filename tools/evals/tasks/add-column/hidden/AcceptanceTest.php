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
        $migrator = \Shirakaba\Migrations\Migrator::for(\App\Schema::migrations($app->database));
        $migrator->rollback();
        self::assertNull($db->fetchValue("SELECT name FROM pragma_table_info('users') WHERE name = 'nickname'"));
        $db->execute("INSERT INTO users (name, email) VALUES ('Ada', 'ada@private.test'), ('Bob', 'bob@private.test')");
        $migrator->migrate();
        self::assertSame(2, $db->fetchValue('SELECT COUNT(*) FROM users WHERE nickname IS NULL'));
        $db->execute("UPDATE users SET nickname = 'Bee' WHERE id = 2");
        self::assertSame('Bee', \Shirakaba\Orm\Entities::get(\App\User::class, 2, $db)->nickname);
        self::assertSame(['id' => 2, 'nickname' => 'Bee'], json_decode((string) $app->client->get('/users/2')->getBody(), true));
        self::assertSame(404, $app->client->get('/users/3')->getStatusCode());
    }
}
