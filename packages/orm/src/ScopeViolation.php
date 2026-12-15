<?php

declare(strict_types=1);

namespace Shirakaba\Orm;

use RuntimeException;

/**
 * An entity lies outside a scope supplied for the write, such as a card
 * carrying another organization's id. Treat it as an attack or a bug, not as user input.
 */
final class ScopeViolation extends RuntimeException
{
    public static function of(string $entity, string $scope): self
    {
        return new self(sprintf('The %s lies outside %s.', $entity, $scope));
    }
}
