<?php

declare(strict_types=1);

namespace Shirakaba\Demo;

use Shirakaba\Database\Reader;

final class Naming implements \Stringable
{
    public function get(): ?string { return null; }
    public function find(): string { return ''; }
    public function read(Reader $db, int $id): void {}
    public function findOne(int $id, Reader $db): ?string { return null; }
    public static function of(): ?string { return null; }
    public function __toString(): string { return ''; }
}
