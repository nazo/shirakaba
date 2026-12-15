<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\App;
use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Shirakaba\Core\Testing\TestClient;
use Shirakaba\DatabaseBridge\Testing\StatementLog;

#[CoversNothing]
final class NotesRepairEvalTest extends TestCase
{
    public function testKeepsTheResponse(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $db->execute("INSERT INTO users (name, email) VALUES ('Ada', 'ada@example.com'), ('Bob', 'bob@example.com')");
        $db->execute("INSERT INTO notes (author_id, title, created_at) VALUES (1, 'First', '2026-11-01T00:00:00.000000Z'), (2, 'Second', '2026-11-02T00:00:00.000000Z'), (1, 'Third', '2026-11-03T00:00:00.000000Z')");

        $response = $app->client->get('/notes');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            [
                ['id' => 3, 'title' => 'Third', 'author' => 'Ada'],
                ['id' => 2, 'title' => 'Second', 'author' => 'Bob'],
                ['id' => 1, 'title' => 'First', 'author' => 'Ada'],
            ],
            json_decode((string) $response->getBody(), true),
        );
        self::assertSame([], json_decode((string) TestApp::create()->client->get('/notes')->getBody(), true));
    }

    public function testRunsTheSameNumberOfStatementsForAnyNumberOfNotes(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $log = new StatementLog();
        $client = new TestClient(App::builder($app->database, $app->jobs)->observe($log)->build());
        $db->execute("INSERT INTO users (name, email) VALUES ('Ada', 'ada@example.com')");
        $db->execute("INSERT INTO notes (author_id, title, created_at) VALUES (1, 'Only', '2026-11-01T00:00:00.000000Z')");
        $client->get('/notes');
        $one = count($log->last());

        $db->execute("INSERT INTO users (name, email) WITH RECURSIVE n(i) AS (SELECT 2 UNION ALL SELECT i + 1 FROM n WHERE i < 12) SELECT 'User ' || i, 'user' || i || '@example.com' FROM n");
        $db->execute("INSERT INTO notes (author_id, title, created_at) SELECT id, 'Note ' || id, printf('2026-11-%02dT00:00:00.000000Z', id) FROM users WHERE id > 1");
        $response = $client->get('/notes');

        self::assertCount(12, (array) json_decode((string) $response->getBody(), true));
        self::assertSame($one, count($log->last()), $log->describe());
        self::assertLessThanOrEqual(3, $one, $log->describe());
    }
}
