<?php

declare(strict_types=1);

namespace Shirakaba\Queue;

use Shirakaba\Migrations\Blueprint;
use Shirakaba\Migrations\Reversible;
use Shirakaba\Migrations\Schema;

/**
 * The table of Inbox::once(); add it to the application's migrations:
 *
 *     '2026_12_16_create_inbox' => new CreateInboxTable(),
 */
final readonly class CreateInboxTable implements Reversible
{
    public function __construct(
        private string $table = 'shirakaba_inbox',
    ) {}

    public function up(Schema $schema): void
    {
        $schema->create($this->table, function (Blueprint $table): void {
            $table->id();
            $table->string('idempotency_key', 191)->unique();
            $table->text('result')->nullable();
            $table->instant('created_at');
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop($this->table);
    }
}
