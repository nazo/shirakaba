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
 * Collects the tables that code reaches without the ORM, for ScopedTableAccessRule: SQL text
 * given to a Reader or Writer, and tables given to the query builder. Only constant strings are
 * read; table names are found in SQL after FROM, JOIN, INTO, UPDATE and TABLE, which is a
 * heuristic. Files matching `shirakaba.unscopedPaths` are skipped.
 *
 * @implements Collector<CallLike, array{list<string>, int, string}>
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

    /**
     * @param list<string> $unscopedPaths regular expressions of files allowed to bypass scopes
     */
    public function __construct(
        private array $unscopedPaths = [],
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return array{list<string>, int, string}|null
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
        [$kind, $tables] = match (true) {
            $node instanceof MethodCall && $node->name instanceof Identifier => $this->method($node, $node->name->toLowerString(), $scope),
            $node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier => $this->builder(
                $scope->resolveName($node->class),
                $node->name->toLowerString(),
            ),
            default => [null, false],
        };
        if ($kind === null) {
            return null;
        }
        $found = [];
        foreach ($scope->getType($argument)->getConstantStrings() as $value) {
            array_push($found, ...$tables ? [$value->getValue()] : self::tablesIn($value->getValue()));
        }
        $found = array_values(array_unique(array_map(strtolower(...), $found)));

        return $found === [] ? null : [$found, $node->getStartLine(), $kind];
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
     * @return array{?string, bool} what reaches the table, and whether the argument is a table name rather than SQL
     */
    private function method(MethodCall $call, string $name, Scope $scope): array
    {
        $type = $scope->getType($call->var);
        if (in_array($name, self::SQL_METHODS, true) && new ObjectType(self::READER)->isSuperTypeOf($type)->yes()) {
            return ['SQL text', false];
        }
        if (in_array($name, self::JOINS, true) && new ObjectType(self::SELECT)->isSuperTypeOf($type)->yes()) {
            return ['The query builder', true];
        }

        return [null, false];
    }

    /**
     * @return array{?string, bool}
     */
    private function builder(string $class, string $name): array
    {
        return in_array($name, self::BUILDERS[$class] ?? [], true) ? ['The query builder', true] : [null, false];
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
