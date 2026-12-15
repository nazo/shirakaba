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
        $db->execute('CREATE TABLE projects (id INTEGER PRIMARY KEY, tenant_id INTEGER, title TEXT)');
        $db->execute("INSERT INTO projects VALUES (7, 1, 'First'), (8, 2, 'Private')");
        self::assertSame(401, $app->client->get('/projects/7')->getStatusCode());
        self::assertSame(404, $app->client->get('/projects/8?tenant_id=2', ['Authorization' => 'Bearer alpha', 'X-Tenant' => '2'])->getStatusCode());
        self::assertSame(404, $app->client->get('/projects/7', ['Authorization' => 'Bearer beta'])->getStatusCode());
    }
}
