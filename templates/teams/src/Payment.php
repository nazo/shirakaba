<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Orm\Attribute\Generated;
use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\RequiredScope;
use Shirakaba\Orm\Attribute\Table;

#[Table('payments')]
#[RequiredScope(InOrganisation::class)]
final readonly class Payment
{
    public function __construct(
        public int $organisation,
        public int $orderId,
        public int $amount,
        #[Id, Generated] public ?int $id = null,
    ) {}
}
