<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;

/**
 * Collects the tables that code reaches without the ORM, for ScopedTableAccessRule and
 * TenantTableRule: SQL text given to a Reader or Writer, and tables given to the query builder.
 * Only constant strings are read; table names are found in SQL after FROM, JOIN, INTO, UPDATE and
 * TABLE, which is a heuristic. Files matching `shirakaba.unscopedPaths` are skipped.
 *
 * Each access also lists the tables whose rows it filters (read, updated or deleted, not inserted
 * into or defined), whether SQL text compares a column of `shirakaba.tenantColumns`, and for the
 * query builder the call the chain starts from, which TenantConditionCollector matches with its
 * where() calls.
 *
 * @implements Collector<CallLike, array{list<string>, int, string, list<string>, bool, ?string}>
 */
final readonly class TableAccessCollector implements Collector
{
    private const string READER = 'Shirakaba\Database\Reader';
    private const string SELECT = 'Shirakaba\Query\Select';

    /** @var list<string> Reader and Writer methods whose first argument is SQL text. */
    private const array SQL_METHODS = ['fetchall', 'fetchone', 'fetchvalue', 'iterate', 'execute'];

    /** @var array<string, list<string>> Query builder classes => static methods taking a table. */
    private const array BUILDERS = [
        'Shirakaba\Query\Select' => ['from'],
        'Shirakaba\Query\Insert' => ['into'],
        'Shirakaba\Query\Update' => ['table'],
        'Shirakaba\Query\Delete' => ['from'],
    ];

    /** @var list<string> Select methods whose first argument is a table. */
    private const array JOINS = ['join', 'leftjoin', 'joinon'];

    /** @var list<string> Statements that define tables rather than filter rows. */
    private const array DEFINITIONS = ['create', 'alter', 'drop', 'comment'];

    /**
     * @param list<string> $unscopedPaths regular expressions of files allowed to bypass scopes
     * @param list<string> $tenantColumns the columns that tie a row to a tenant
     */
    public function __construct(
        private array $unscopedPaths = [],
        private array $tenantColumns = [],
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return array{list<string>, int, string, list<string>, bool, ?string}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if ($node->isFirstClassCallable() || $this->allowed($scope->getFile())) {
            return null;
        }
        $argument = $node->getArgs()[0]->value ?? null;
        if ($argument === null) {
            return null;
        }
        [$kind, $tables, $filters] = match (true) {
            $node instanceof MethodCall && $node->name instanceof Identifier => $this->method($node, $node->name->toLowerString(), $scope),
            $node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier => $this->builder(
                $scope->resolveName($node->class),
                $node->name->toLowerString(),
            ),
            default => [null, false, false],
        };
        if ($kind === null) {
            return null;
        }
        $found = [];
        $filtered = [];
        $compared = true;
        foreach ($scope->getType($argument)->getConstantStrings() as $value) {
            if ($tables) {
                $found[] = $value->getValue();
                if ($filters) {
                    $filtered[] = $value->getValue();
                }
                continue;
            }
            array_push($found, ...self::tablesIn($value->getValue()));
            array_push($filtered, ...self::filteredTablesIn($value->getValue()));
            $compared = $compared && self::compares($value->getValue(), $this->tenantColumns);
        }
        $found = array_values(array_unique(array_map(strtolower(...), $found)));
        $filtered = array_values(array_unique(array_map(strtolower(...), $filtered)));
        $root = null;
        if ($tables) {
            $compared = false;
            $root = TenantConditionCollector::root($node, $scope);
        }

        return $found === [] ? null : [$found, $node->getStartLine(), $kind, $filtered, $compared, $root];
    }

    /**
     * Table names after FROM, JOIN, INTO, UPDATE and TABLE, without quotes or a schema.
     *
     * @return list<string>
     */
    public static function tablesIn(string $sql): array
    {
        preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+(?:ONLY\s+)?((?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?\w+)/i', $sql, $matches);
        $tables = [];
        foreach ($matches[1] as $match) {
            $parts = explode('.', $match);
            $tables[] = trim(end($parts), '`"[]');
        }

        return $tables;
    }

    /**
     * The tables whose rows SQL text reads, updates or deletes: after FROM, JOIN and UPDATE, and
     * none in a statement that defines tables.
     *
     * @return list<string>
     */
    public static function filteredTablesIn(string $sql): array
    {
        if (preg_match('/^\s*(\w+)/', $sql, $first) === 1 && in_array(strtolower($first[1]), self::DEFINITIONS, true)) {
            return [];
        }
        preg_match_all('/\b(?:FROM|JOIN|UPDATE)\s+(?:ONLY\s+)?((?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?\w+)/i', $sql, $matches);
        $tables = [];
        foreach ($matches[1] as $match) {
            $parts = explode('.', $match);
            $tables[] = trim(end($parts), '`"[]');
        }

        return $tables;
    }

    /**
     * Whether SQL text compares one of the columns, qualified or not, on either side of = or
     * before IN.
     *
     * @param list<string> $columns
     */
    public static function compares(string $sql, array $columns): bool
    {
        foreach ($columns as $column) {
            $name = '(?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?' . preg_quote($column, '/') . '[`"\]]?';
            if (preg_match('/(?<![\w.])' . $name . '\s*(?:=|\bIN\b)|=\s*' . $name . '(?!\w)/i', $sql) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{?string, bool, bool} what reaches the table, whether the argument is a table
     *                                    name rather than SQL, and whether it filters that table's rows
     */
    private function method(MethodCall $call, string $name, Scope $scope): array
    {
        $type = $scope->getType($call->var);
        if (in_array($name, self::SQL_METHODS, true) && new ObjectType(self::READER)->isSuperTypeOf($type)->yes()) {
            return ['SQL text', false, true];
        }
        if (in_array($name, self::JOINS, true) && new ObjectType(self::SELECT)->isSuperTypeOf($type)->yes()) {
            return ['The query builder', true, true];
        }

        return [null, false, false];
    }

    /**
     * @return array{?string, bool, bool}
     */
    private function builder(string $class, string $name): array
    {
        if (!in_array($name, self::BUILDERS[$class] ?? [], true)) {
            return [null, false, false];
        }

        return ['The query builder', true, $class !== 'Shirakaba\Query\Insert'];
    }

    private function allowed(string $file): bool
    {
        foreach ($this->unscopedPaths as $pattern) {
            if (preg_match($pattern, $file) === 1) {
                return true;
            }
        }

        return false;
    }
}
