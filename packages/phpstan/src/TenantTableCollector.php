<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;

/**
 * Collects the tables that have a column of `shirakaba.tenantColumns`, for TenantTableRule, from
 * the schema the analysed code defines: migrations (`$schema->create('projects', fn (Blueprint
 * $table) => $table->integer('organisation'))`, or alter()) and SQL text that creates a table or
 * adds a column. Unscoped paths are read too, since that is where tables are often created.
 *
 * @implements Collector<MethodCall, array{string, list<string>}>
 */
final readonly class TenantTableCollector implements Collector
{
    private const string SCHEMA = 'Shirakaba\Migrations\Schema';
    private const string READER = 'Shirakaba\Database\Reader';

    /**
     * @param list<string> $tenantColumns the columns that tie a row to a tenant
     */
    public function __construct(
        private array $tenantColumns = [],
    ) {}

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return array{string, list<string>}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if ($this->tenantColumns === [] || !$node->name instanceof Identifier || $node->isFirstClassCallable()) {
            return null;
        }
        $name = $node->name->toLowerString();
        $type = $scope->getType($node->var);
        $arguments = $node->getArgs();
        $first = $arguments[0]->value ?? null;
        if ($first === null) {
            return null;
        }
        $strings = $scope->getType($first)->getConstantStrings();
        if (in_array($name, ['create', 'alter'], true) && new ObjectType(self::SCHEMA)->isSuperTypeOf($type)->yes()) {
            $define = $arguments[1]->value ?? null;
            if (count($strings) !== 1 || !($define instanceof Closure || $define instanceof ArrowFunction)) {
                return null;
            }
            $columns = $this->columnsIn($define);

            return $columns === [] ? null : [strtolower($strings[0]->getValue()), $columns];
        }
        $sql =
            $name === 'sql' && new ObjectType(self::SCHEMA)->isSuperTypeOf($type)->yes()
            || in_array($name, ['execute', 'fetchall', 'fetchone', 'fetchvalue', 'iterate'], true) && new ObjectType(self::READER)->isSuperTypeOf($type)->yes();
        if (!$sql) {
            return null;
        }
        foreach ($strings as $string) {
            $found = $this->definedIn($string->getValue());
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The tenant column of the table SQL text creates or adds a column to, if it has one.
     *
     * @return array{string, list<string>}|null
     */
    public function definedIn(string $sql): ?array
    {
        $table = '(?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?(\w+)[`"\]]?';
        if (preg_match('/^\s*CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' . $table . '\s*\((.*)\)/is', $sql, $match) === 1) {
            $names = [];
            foreach (self::topLevel($match[2]) as $definition) {
                if (preg_match('/^\s*[`"\[]?(\w+)/', $definition, $word) === 1) {
                    $names[] = strtolower($word[1]);
                }
            }
        } elseif (preg_match('/^\s*ALTER\s+TABLE\s+' . $table . '\s+ADD\s+(?:COLUMN\s+)?[`"\[]?(\w+)/is', $sql, $match) === 1) {
            $names = [strtolower($match[2])];
        } else {
            return null;
        }
        $columns = array_values(array_intersect(array_map(strtolower(...), $this->tenantColumns), $names));

        return $columns === [] ? null : [strtolower($match[1]), $columns];
    }

    /**
     * Column names given as the first argument of calls in a migration's definition.
     *
     * @return list<string>
     */
    private function columnsIn(Closure|ArrowFunction $define): array
    {
        $tenant = array_map(strtolower(...), $this->tenantColumns);
        $columns = [];
        foreach (new NodeFinder()->findInstanceOf($define, MethodCall::class) as $call) {
            $argument = $call->getArgs()[0]->value ?? null;
            if ($argument instanceof String_ && in_array(strtolower($argument->value), $tenant, true)) {
                $columns[] = strtolower($argument->value);
            }
        }

        return array_values(array_unique($columns));
    }

    /**
     * Splits a table's definitions at commas outside parentheses.
     *
     * @return list<string>
     */
    private static function topLevel(string $definitions): array
    {
        $parts = [];
        $depth = 0;
        $current = '';
        foreach (str_split($definitions) as $character) {
            if ($character === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $depth += match ($character) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $current .= $character;
        }
        $parts[] = $current;

        return $parts;
    }
}
