<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Guards;

use Shirakaba\Auth\Guards;
use Shirakaba\Auth\Policy;
use Shirakaba\Core\Scope\RequestScope;

#[Guards('status')]
final readonly class CancelOrder implements Policy
{
    public function find(string $key, object $principal, RequestScope $scope): ?Order
    {
        return null;
    }

    public function allows(object $principal, object $resource): bool
    {
        return true;
    }
}
