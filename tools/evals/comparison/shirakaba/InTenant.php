<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Orm\EntityQuery;
use Shirakaba\Orm\Scope;
use Shirakaba\Orm\ScopeOnInsert;

final readonly class InTenant implements Scope, ScopeOnInsert
{
    public function __construct(
        private int $tenantId,
    ) {}

    public function apply(EntityQuery $query): EntityQuery
    {
        return $query->where('tenantId', '=', $this->tenantId);
    }

    public function admits(object $entity): bool
    {
        return $entity instanceof Task && $entity->tenantId === $this->tenantId;
    }
}
