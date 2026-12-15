<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Json\JsonDto;

#[JsonDto]
final readonly class NewPayment
{
    public function __construct(
        public int $amount,
    ) {}
}
