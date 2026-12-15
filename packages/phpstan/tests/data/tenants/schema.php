<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Tenants;

use Shirakaba\Database\Writer;
use Shirakaba\Migrations\Blueprint;
use Shirakaba\Migrations\Schema;

function schema(Schema $schema, Writer $writer): void
{
    $schema->create('projects', static function (Blueprint $table): void {
        $table->id();
        $table->integer('organisation_id');
        $table->string('title');
    });
    $schema->create('audit', static fn (Blueprint $table) => $table->id());
    $writer->execute('CREATE TABLE IF NOT EXISTS notes (id INTEGER PRIMARY KEY, organisation_id INTEGER NOT NULL REFERENCES organisations(id), body TEXT, CHECK (length(body) < 100))');
    $writer->execute('ALTER TABLE labels ADD COLUMN organisation_id INTEGER');
    $writer->execute('CREATE TABLE boards (id INTEGER PRIMARY KEY, organisation_id INTEGER NOT NULL)');
}
