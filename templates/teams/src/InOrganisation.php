<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Orm\EntityQuery;
use Shirakaba\Orm\Scope;
use Shirakaba\Orm\ScopeOnInsert;

final readonly class InOrganisation implements Scope, ScopeOnInsert
{
    public function __construct(
        private int $organisation,
    ) {}

    public function apply(EntityQuery $query): EntityQuery
    {
        return $query->where('organisation', '=', $this->organisation);
    }

    public function admits(object $entity): bool
    {
        return ($entity instanceof Order || $entity instanceof Payment) && $entity->organisation === $this->organisation;
    }
}
