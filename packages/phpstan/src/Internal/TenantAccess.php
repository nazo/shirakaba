<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

/**
 * One query TableAccessCollector found, with the function or closure around it and, for the query
 * builder, the columns its chain filters with where().
 *
 * @internal
 */
final readonly class TenantAccess
{
    /**
     * @param list<string> $filtered tables whose rows it filters
     * @param list<string> $sql its SQL text, empty for the query builder
     * @param list<string> $conditions columns the query builder chain compares
     */
    public function __construct(
        public string $file,
        public int $line,
        public string $kind,
        public array $filtered,
        public array $sql,
        public ?string $root,
        public array $conditions,
        public string $function,
    ) {}

    /**
     * Whether it compares one of the columns: in every SQL text it may run, or in a where() of its
     * query builder chain.
     *
     * @param list<string> $columns
     */
    public function compares(array $columns): bool
    {
        if ($columns === []) {
            return false;
        }
        if ($this->root !== null) {
            return array_intersect($this->conditions, $columns) !== [];
        }
        foreach ($this->sql as $sql) {
            if (!\Shirakaba\PHPStan\TableAccessCollector::compares($sql, $columns)) {
                return false;
            }
        }

        return $this->sql !== [];
    }
}
