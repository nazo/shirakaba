<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Orm\Attribute\Generated;
use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\RequiredScope;
use Shirakaba\Orm\Attribute\Table;

/**
 * An order belongs to one organisation; every query names it (InOrganisation).
 */
#[Table('orders')]
#[RequiredScope(InOrganisation::class)]
final readonly class Order
{
    public function __construct(
        public int $organisation,
        public string $title,
        public string $status = 'open',
        #[Id, Generated] public ?int $id = null,
    ) {}
}
