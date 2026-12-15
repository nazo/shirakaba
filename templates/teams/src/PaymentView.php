<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Json\JsonDto;

#[JsonDto]
final readonly class PaymentView
{
    public function __construct(
        public int $order,
        public int $amount,
        public string $status,
    ) {}
}
