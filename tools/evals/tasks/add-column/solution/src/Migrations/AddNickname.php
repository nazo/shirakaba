<?php

declare(strict_types=1);

namespace App\Migrations;

use Shirakaba\Migrations\Blueprint;
use Shirakaba\Migrations\Reversible;
use Shirakaba\Migrations\Schema;

final readonly class AddNickname implements Reversible
{
    public function up(Schema $schema): void
    {
        $schema->alter('users', static function (Blueprint $table): void {
            $table->string('nickname', 50)->nullable();
        });
    }

    public function down(Schema $schema): void
    {
        $schema->alter('users', static function (Blueprint $table): void {
            $table->dropColumn('nickname');
        });
    }
}
