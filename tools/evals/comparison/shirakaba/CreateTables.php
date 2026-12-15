<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Migrations\Blueprint;
use Shirakaba\Migrations\Migration;
use Shirakaba\Migrations\Schema;

/**
 * The comparison's tables. Projects and tasks belong to a tenant through tenant_id, which the
 * analysis reads from here (shirakaba.tenantColumns).
 */
final readonly class CreateTables implements Migration
{
    public function up(Schema $schema): void
    {
        $schema->create('projects', static function (Blueprint $table): void {
            $table->integer('id');
            $table->integer('tenant_id');
            $table->text('title');
        });
        $schema->create('tasks', static function (Blueprint $table): void {
            $table->integer('id');
            $table->integer('tenant_id');
            $table->text('title');
            $table->boolean('done')->default(false);
            $table->boolean('reminded')->default(false);
        });
        $schema->create('audit', static function (Blueprint $table): void {
            $table->integer('id');
        });
    }
}
