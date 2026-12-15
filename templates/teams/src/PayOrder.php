<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\Guards;
use Shirakaba\Auth\Policy;
use Shirakaba\Core\Scope\RequestScope;
use Shirakaba\Database\Database;
use Shirakaba\DatabaseBridge\RequestDatabase;
use Shirakaba\Orm\Entities;

/**
 * Orders of the member's organisation; any of its members pays them.
 */
#[Guards('status')]
final readonly class PayOrder implements Policy
{
    public function find(string $key, object $principal, RequestScope $scope): ?Order
    {
        if (!$principal instanceof Member || preg_match('/^[1-9][0-9]*$/D', $key) !== 1) {
            return null;
        }
        $db = RequestDatabase::reader($scope->get(Database::class), $scope);

        return Entities::find(Order::class, (int) $key, $db, [new InOrganisation($principal->organisation)]);
    }

    public function allows(object $principal, object $resource): bool
    {
        return $principal instanceof Member && $resource instanceof Order && $resource->organisation === $principal->organisation;
    }
}
