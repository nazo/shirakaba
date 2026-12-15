<?php

declare(strict_types=1);

use Shirakaba\Database\Database;
use Shirakaba\Query\Insert;
use Shirakaba\Query\Select;

$connection = new Database(static fn (): PDO => PDO::connect('sqlite::memory:'))->connect();
$connection->writer()->execute('CREATE TABLE projects (id INTEGER PRIMARY KEY, title TEXT)');
Insert::into('projects')->values(['id' => 7, 'title' => 'Docs'])->execute($connection->writer());
$row = Select::from('projects')->where('id', '=', 7)->fetchOne($connection->reader());
if (($row['title'] ?? null) !== 'Docs') {
    throw new RuntimeException('Project lookup failed.');
}
