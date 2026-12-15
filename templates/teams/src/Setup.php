<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Database\Database;
use Shirakaba\Database\Writer;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Queue\CreateInboxTable;
use Shirakaba\Queue\CreateJobsTable;

/**
 * Creates the tables and the two organisations. It writes tables of scoped entities with SQL, so
 * phpstan.neon lists this file in shirakaba.unscopedPaths. The queue's and the inbox's tables come
 * from their migrations.
 */
final readonly class Setup
{
    public static function run(Database $database): void
    {
        $connection = $database->connect();
        new Migrator($connection, [
            '2026_12_16_000000_create_jobs' => new CreateJobsTable(),
            '2026_12_16_000001_create_inbox' => new CreateInboxTable(),
        ])->migrate();
        $db = $connection->writer();
        $db->transaction(static function (Writer $db): void {
            $db->execute('CREATE TABLE IF NOT EXISTS organisations (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
            $db->execute('CREATE TABLE IF NOT EXISTS projects (id INTEGER PRIMARY KEY, organisation INTEGER NOT NULL REFERENCES organisations(id), name TEXT NOT NULL)');
            $db->execute('CREATE TABLE IF NOT EXISTS tasks (id INTEGER PRIMARY KEY, project INTEGER NOT NULL REFERENCES projects(id), title TEXT NOT NULL)');
            $db->execute("CREATE TABLE IF NOT EXISTS orders (id INTEGER PRIMARY KEY, organisation INTEGER NOT NULL REFERENCES organisations(id), title TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open')");
            $db->execute('CREATE TABLE IF NOT EXISTS payments (id INTEGER PRIMARY KEY, organisation INTEGER NOT NULL REFERENCES organisations(id), order_id INTEGER NOT NULL REFERENCES orders(id), amount INTEGER NOT NULL)');
            $db->execute("INSERT OR IGNORE INTO organisations VALUES (1, 'North'), (2, 'South')");
            $db->execute("INSERT OR IGNORE INTO projects VALUES (1, 1, 'Docs'), (2, 2, 'Design')");
        });
    }
}
