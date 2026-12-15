<?php

declare(strict_types=1);

namespace Shirakaba\OpenApi\Tests\Fixtures;

use Shirakaba\Auth\Policy;
use Shirakaba\Core\Scope\RequestScope;

/**
 * A policy for the description tests; it is never run.
 */
final readonly class ViewNote implements Policy
{
    public function find(string $key, object $principal, RequestScope $scope): ?\stdClass
    {
        return null;
    }

    public function allows(object $principal, object $resource): bool
    {
        return false;
    }
}
