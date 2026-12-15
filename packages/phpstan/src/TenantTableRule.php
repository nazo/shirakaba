<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Shirakaba\PHPStan\Internal\CallCollector;
use Shirakaba\PHPStan\Internal\EntityTableCollector;
use Shirakaba\PHPStan\Internal\FunctionCollector;
use Shirakaba\PHPStan\Internal\TableAccessCollector;
use Shirakaba\PHPStan\Internal\TenantAccess;
use Shirakaba\PHPStan\Internal\TenantConditionCollector;
use Shirakaba\PHPStan\Internal\TenantQueries;
use Shirakaba\PHPStan\Internal\TenantSchema;
use Shirakaba\PHPStan\Internal\TenantTableCollector;

/**
 * Reports tenant tables reached without a tenant condition (design/08-database.md).
 *
 * A tenant table has a column of `shirakaba.tenantColumns` in the schema the analysed code
 * defines; a table that references one through a foreign key, directly or through other tables,
 * belongs to a tenant through it. When an entity with #[RequiredScope] maps the table,
 * ScopedTableAccessRule covers it. Otherwise SQL text and query builder chains that filter its rows
 * must compare a tenant column, or, for a table that belongs to a tenant through a parent, filter
 * on the foreign key while the same function or closure, or a method or function it calls, reads
 * the parent with such a condition. Entities that map a tenant table without #[RequiredScope] are
 * reported too. Paths in `shirakaba.unscopedPaths` may reach tenant tables freely.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class TenantTableRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $schema = new TenantSchema($node->get(TenantTableCollector::class));
        if (!$schema->any()) {
            return [];
        }
        $errors = [];
        $scoped = [];
        foreach ($node->get(EntityTableCollector::class) as $file => $collected) {
            foreach ($collected as [$table, $class, $scopes, $line]) {
                $table = strtolower($table);
                if ($scopes !== []) {
                    $scoped[$table] = true;
                } elseif ($schema->columnsOf($table) !== []) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s maps the tenant table %s (column %s) without #[RequiredScope], so its queries are not limited to a tenant; add #[RequiredScope] with a scope on that column.',
                        $class,
                        $table,
                        implode(', ', $schema->columnsOf($table)),
                    ))
                        ->identifier('shirakaba.tenantTable')
                        ->tip('See vendor/shirakaba/docs/fixes/shirakaba.tenantTable.md')
                        ->file($file)
                        ->line($line)
                        ->build();
                }
            }
        }
        $queries = new TenantQueries(
            $schema,
            $node->get(FunctionCollector::class),
            $node->get(CallCollector::class),
            $node->get(TableAccessCollector::class),
            $node->get(TenantConditionCollector::class),
        );
        foreach ($queries->accesses() as $access) {
            foreach ($access->filtered as $table) {
                if (isset($scoped[$table]) || !$schema->belongsToTenant($table) || $queries->limits($access, $table)) {
                    continue;
                }
                $errors[] = RuleErrorBuilder::message(self::message($schema, $access, $table))
                    ->identifier('shirakaba.tenantTable')
                    ->tip('See vendor/shirakaba/docs/fixes/shirakaba.tenantTable.md')
                    ->file($access->file)
                    ->line($access->line)
                    ->build();
            }
        }

        return $errors;
    }

    private static function message(TenantSchema $schema, TenantAccess $access, string $table): string
    {
        $builder = $access->root !== null;
        $columns = $schema->columnsOf($table);
        if ($columns !== []) {
            return sprintf(
                '%s reaches the tenant table %s without %s its tenant column %s%s, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.',
                $access->kind,
                $table,
                $builder ? 'where() on' : 'comparing',
                implode(', ', $columns),
                $builder ? ' in the same chain' : '',
            );
        }
        $parents = array_map(
            static fn (array $parent): string => sprintf('%s.%s → %s', $table, $parent[0], $parent[1]),
            $schema->parentsOf($table),
        );

        return sprintf(
            '%s reaches the table %s, which belongs to a tenant through %s, without a tenant condition, so it can return or change rows of every tenant; compare a tenant column %s, filter on the foreign key in code that also reads the parent row with a tenant condition, or allow this path in shirakaba.unscopedPaths.',
            $access->kind,
            $table,
            implode(' or ', $parents),
            $builder ? 'with where() in the same chain' : 'in the same statement',
        );
    }
}
