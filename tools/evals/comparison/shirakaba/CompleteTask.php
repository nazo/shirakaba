<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Auth\Guards;
use Shirakaba\Auth\Policy;
use Shirakaba\Core\Scope\RequestScope;
use Shirakaba\Database\Database;
use Shirakaba\DatabaseBridge\RequestDatabase;
use Shirakaba\Orm\Entities;

/** A task of the actor's tenant; only administrators complete it. */
#[Guards('done')]
final readonly class CompleteTask implements Policy
{
    public function find(string $key, object $principal, RequestScope $scope): ?Task
    {
        if (!$principal instanceof Actor) {
            return null;
        }
        $db = RequestDatabase::reader($scope->get(Database::class), $scope);

        return Entities::query(Task::class)
            ->scoped(new InTenant($principal->id))
            ->where('id', '=', (int) $key)
            ->fetchOne($db);
    }

    public function allows(object $principal, object $resource): bool
    {
        return $principal instanceof Actor && $principal->admin;
    }
}
