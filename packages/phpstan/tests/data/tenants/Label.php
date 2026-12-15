<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Tenants;

use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\Table;

#[Table('labels')]
final readonly class Label
{
    public function __construct(
        public int $organisationId,
        #[Id] public int $id,
    ) {}
}
