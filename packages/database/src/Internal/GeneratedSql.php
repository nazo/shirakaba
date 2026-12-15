<?php

declare(strict_types=1);

namespace Shirakaba\Database\Internal;

/**
 * SQL emitted by a compiler after validating identifiers and separating values.
 * @internal
 */
final readonly class GeneratedSql implements \Stringable
{
    public function __construct(private string $text) {}

    public function __toString(): string
    {
        return $this->text;
    }
}
