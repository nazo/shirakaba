<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Guards;

use Shirakaba\Orm\Attribute\Id;
use Shirakaba\Orm\Attribute\Table;

#[Table('orders')]
final readonly class Order
{
    public function __construct(
        public string $title,
        public string $status,
        #[Id] public int $id,
    ) {}
}
