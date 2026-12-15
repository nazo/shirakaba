<?php

declare(strict_types=1);

namespace Demo;

use function random_bytes as bytes;

function examples(\Random\Randomizer $random): void
{
    random_int(1, 10);
    \mt_rand();
    bytes(8);
    $values = [1, 2];
    shuffle($values);
    $random->getBytes(8);
    $random->shuffleArray($values);
}
