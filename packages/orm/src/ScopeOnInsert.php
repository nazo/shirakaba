<?php

declare(strict_types=1);

namespace Shirakaba\Orm;

/**
 * A Scope that can also tell whether an entity belongs inside it on insert,
 * update or patch, so a write cannot forge the tenant:
 *
 *     final readonly class InOrganization implements Scope, ScopeOnInsert
 *     {
 *         public function __construct(private string $organizationId) {}
 *         public function apply(EntityQuery $query): EntityQuery { return $query->where('organizationId', '=', $this->organizationId); }
 *         public function admits(object $entity): bool { return $entity->organizationId === $this->organizationId; }
 *     }
 */
interface ScopeOnInsert
{
    public function admits(object $entity): bool;
}
