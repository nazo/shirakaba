<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

/**
 * The queries of the analysed code grouped by the function or closure around them, with the calls
 * between functions, to decide whether a query is limited to a tenant (design/08-database.md).
 *
 * @internal
 */
final class TenantQueries
{
    /** @var list<TenantAccess> */
    private array $accesses = [];

    /** @var array<string, list<TenantAccess>> function => its queries */
    private array $byFunction = [];

    /** @var array<string, list<string>> function => functions it calls */
    private array $calls = [];

    /** @var array<string, bool> "function table" => whether it reads the table with a tenant condition */
    private array $checked = [];

    /**
     * @param array<string, list<array{int, int, ?string}>> $functions
     * @param array<string, list<array{int, string}>> $calls
     * @param array<string, list<array{list<string>, int, string, list<string>, list<string>, ?string}>> $accesses
     * @param array<string, list<array{string, string}>> $conditions
     */
    public function __construct(
        private readonly TenantSchema $schema,
        array $functions,
        array $calls,
        array $accesses,
        array $conditions,
    ) {
        $columns = [];
        foreach ($conditions as $entries) {
            foreach ($entries as [$root, $column]) {
                $columns[$root][] = $column;
            }
        }
        foreach ($calls as $file => $entries) {
            foreach ($entries as [$line, $target]) {
                $this->calls[self::around($functions[$file] ?? [], $file, $line)][] = $target;
            }
        }
        foreach ($accesses as $file => $entries) {
            foreach ($entries as [, $line, $kind, $filtered, $sql, $root]) {
                $access = new TenantAccess(
                    $file,
                    $line,
                    $kind,
                    $filtered,
                    $sql,
                    $root,
                    $root === null ? [] : $columns[$root] ?? [],
                    self::around($functions[$file] ?? [], $file, $line),
                );
                $this->accesses[] = $access;
                $this->byFunction[$access->function][] = $access;
            }
        }
    }

    /**
     * @return list<TenantAccess>
     */
    public function accesses(): array
    {
        return $this->accesses;
    }

    /**
     * Whether a query limits a table's rows to a tenant: it compares a tenant column, or the table
     * belongs to a tenant through a parent, the query compares the foreign key, and its function
     * or one it calls reads the parent with a tenant condition.
     */
    public function limits(TenantAccess $access, string $table): bool
    {
        if ($access->compares($this->schema->allColumns())) {
            return true;
        }
        foreach ($this->schema->parentsOf($table) as [$column, $parent]) {
            if ($access->compares([$column]) && $this->checks($access->function, $parent)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a function, or one it calls, reads a table with a tenant condition.
     */
    private function checks(string $function, string $table): bool
    {
        $key = $function . ' ' . $table;
        if (isset($this->checked[$key])) {
            return $this->checked[$key];
        }
        // Assumed false while it is being decided, which ends cycles of calls and foreign keys.
        $this->checked[$key] = false;
        $pending = [$function];
        $seen = [$function => true];
        while ($pending !== []) {
            $current = array_pop($pending);
            foreach ($this->byFunction[$current] ?? [] as $access) {
                if (in_array($table, $access->filtered, true) && $this->limits($access, $table)) {
                    return $this->checked[$key] = true;
                }
            }
            foreach ($this->calls[$current] ?? [] as $target) {
                if (!isset($seen[$target])) {
                    $seen[$target] = true;
                    $pending[] = $target;
                }
            }
        }

        return false;
    }

    /**
     * The innermost function or closure around a line: a named one by its name, a closure by its
     * file and first line, and code outside any by its file.
     *
     * @param list<array{int, int, ?string}> $functions
     */
    private static function around(array $functions, string $file, int $line): string
    {
        $best = null;
        foreach ($functions as $function) {
            [$start, $end] = $function;
            if ($start <= $line && $line <= $end && ($best === null || ($end - $start) < ($best[1] - $best[0]))) {
                $best = $function;
            }
        }
        if ($best === null) {
            return $file;
        }

        return $best[2] ?? $file . ':' . $best[0];
    }
}
