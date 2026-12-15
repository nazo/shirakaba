<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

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
 * Collects, for TenantTableRule, the tables that have a column of `shirakaba.tenantColumns` and
 * the foreign keys of every table, from the schema the analysed code defines: migrations
 * (`$schema->create('projects', fn (Blueprint $table) => $table->integer('organisation'))`, or
 * alter(), with `$table->foreign('project')->references('projects')`) and SQL text that creates a
 * table or adds a column (`project INTEGER REFERENCES projects(id)`, `FOREIGN KEY (project)
 * REFERENCES projects`). Unscoped paths are read too, since that is where tables are often created.
 *
 * Each entry is a table, its tenant columns and its foreign keys as column and referenced table.
 *
 * @implements Collector<MethodCall, array{string, list<string>, list<array{string, string}>}>
 *
 * @internal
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
     * @return array{string, list<string>, list<array{string, string}>}|null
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
            $references = self::referencesIn($define);

            return $columns === [] && $references === [] ? null : [strtolower($strings[0]->getValue()), $columns, $references];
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
     * The table SQL text creates or adds a column to, with its tenant columns and foreign keys, if
     * it has either.
     *
     * @return array{string, list<string>, list<array{string, string}>}|null
     */
    public function definedIn(string $sql): ?array
    {
        $table = '(?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?(\w+)[`"\]]?';
        if (preg_match('/^\s*CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' . $table . '\s*\((.*)\)/is', $sql, $match) === 1) {
            $definitions = self::topLevel($match[2]);
        } elseif (preg_match('/^\s*ALTER\s+TABLE\s+' . $table . '\s+ADD\s+(?:COLUMN\s+)?(.*)$/is', $sql, $match) === 1) {
            $definitions = [$match[2]];
        } else {
            return null;
        }
        $names = [];
        $references = [];
        $target = 'REFERENCES\s+' . $table;
        foreach ($definitions as $definition) {
            if (preg_match('/^\s*(?:CONSTRAINT\s+\w+\s+)?FOREIGN\s+KEY\s*\(\s*[`"\[]?(\w+)[`"\]]?\s*\)\s*' . $target . '/is', $definition, $key) === 1) {
                $references[] = [strtolower($key[1]), strtolower($key[2])];
                continue;
            }
            if (preg_match('/^\s*[`"\[]?(\w+)/', $definition, $word) !== 1) {
                continue;
            }
            $names[] = strtolower($word[1]);
            if (preg_match('/\b' . $target . '/is', $definition, $key) === 1) {
                $references[] = [strtolower($word[1]), strtolower($key[1])];
            }
        }
        $columns = array_values(array_intersect(array_map(strtolower(...), $this->tenantColumns), $names));

        return $columns === [] && $references === [] ? null : [strtolower($match[1]), $columns, $references];
    }

    /**
     * Foreign keys declared in a migration's definition: `$table->foreign('project')->references('projects')`.
     *
     * @return list<array{string, string}>
     */
    private static function referencesIn(Closure|ArrowFunction $define): array
    {
        $references = [];
        foreach (new NodeFinder()->findInstanceOf($define, MethodCall::class) as $call) {
            $table = $call->getArgs()[0]->value ?? null;
            $foreign = $call->var;
            $column = $foreign instanceof MethodCall ? $foreign->getArgs()[0]->value ?? null : null;
            if (
                $call->name instanceof Identifier
                && $call->name->toLowerString() === 'references'
                && $foreign instanceof MethodCall
                && $foreign->name instanceof Identifier
                && $foreign->name->toLowerString() === 'foreign'
                && $table instanceof String_
                && $column instanceof String_
            ) {
                $references[] = [strtolower($column->value), strtolower($table->value)];
            }
        }

        return $references;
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
