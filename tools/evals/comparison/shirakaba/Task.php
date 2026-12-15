<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\RequiredScope;
use Shirakaba\Orm\Attribute\Table;

#[Table('tasks')]
#[RequiredScope(InTenant::class)]
final readonly class Task
{
    public function __construct(
        public int $tenantId,
        public string $title,
        #[Id] public int $id,
        public bool $done = false,
        public bool $reminded = false,
    ) {}
}
