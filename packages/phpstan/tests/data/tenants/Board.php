<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Tenants;

use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\RequiredScope;
use Shirakaba\Orm\Attribute\Table;
use Shirakaba\PHPStan\Tests\Scopes\InOrganization;

#[Table('boards')]
#[RequiredScope(InOrganization::class)]
final readonly class Board
{
    public function __construct(
        public int $organisationId,
        #[Id] public int $id,
    ) {}
}
