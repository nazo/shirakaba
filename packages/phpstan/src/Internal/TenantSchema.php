<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

/**
 * The tenant tables TenantTableCollector found, and the tables that reference them through
 * foreign keys, directly or through other tables (design/08-database.md).
 *
 * @internal
 */
final readonly class TenantSchema
{
    /** @var array<string, list<string>> table => tenant columns */
    private array $columns;

    /** @var array<string, list<array{string, string}>> table => foreign keys to tables that belong to a tenant */
    private array $parents;

    /**
     * @param array<string, list<array{string, list<string>, list<array{string, string}>}>> $collected
     */
    public function __construct(array $collected)
    {
        $columns = [];
        $references = [];
        foreach ($collected as $entries) {
            foreach ($entries as [$table, $tenantColumns, $keys]) {
                if ($tenantColumns !== []) {
                    $columns[$table] = array_values(array_unique([...($columns[$table] ?? []), ...$tenantColumns]));
                }
                foreach ($keys as $key) {
                    $references[$table][] = $key;
                }
            }
        }
        $parents = [];
        do {
            $changed = false;
            foreach ($references as $table => $keys) {
                if (isset($columns[$table])) {
                    continue;
                }
                foreach ($keys as [$column, $parent]) {
                    if ((isset($columns[$parent]) || isset($parents[$parent])) && !in_array([$column, $parent], $parents[$table] ?? [], true)) {
                        $parents[$table][] = [$column, $parent];
                        $changed = true;
                    }
                }
            }
        } while ($changed);
        $this->columns = $columns;
        $this->parents = $parents;
    }

    public function any(): bool
    {
        return $this->columns !== [];
    }

    public function belongsToTenant(string $table): bool
    {
        return isset($this->columns[$table]) || isset($this->parents[$table]);
    }

    /**
     * @return list<string>
     */
    public function columnsOf(string $table): array
    {
        return $this->columns[$table] ?? [];
    }

    /**
     * Every tenant column of every tenant table.
     *
     * @return list<string>
     */
    public function allColumns(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->columns))));
    }

    /**
     * Foreign keys through which a table without a tenant column belongs to a tenant: the column
     * and the referenced table.
     *
     * @return list<array{string, string}>
     */
    public function parentsOf(string $table): array
    {
        return $this->parents[$table] ?? [];
    }
}
