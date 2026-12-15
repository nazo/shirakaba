<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports tenant tables reached without a tenant condition (design/08-database.md). A tenant
 * table has a column of `shirakaba.tenantColumns` in the schema the analysed code defines. When
 * an entity with #[RequiredScope] maps it, ScopedTableAccessRule covers it; otherwise this rule
 * reports SQL text that filters its rows without comparing the tenant column, query builder
 * chains that do so without where() on it, and an entity that maps it without #[RequiredScope].
 * Paths in `shirakaba.unscopedPaths` may reach tenant tables freely.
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
        $tenant = [];
        foreach ($node->get(TenantTableCollector::class) as $collected) {
            foreach ($collected as [$table, $columns]) {
                $tenant[$table] = array_values(array_unique([...($tenant[$table] ?? []), ...$columns]));
            }
        }
        if ($tenant === []) {
            return [];
        }
        $errors = [];
        $scoped = [];
        foreach ($node->get(EntityTableCollector::class) as $file => $collected) {
            foreach ($collected as [$table, $class, $scopes, $line]) {
                $table = strtolower($table);
                if ($scopes !== []) {
                    $scoped[$table] = true;
                } elseif (isset($tenant[$table])) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s maps the tenant table %s (column %s) without #[RequiredScope], so its queries are not limited to a tenant; add #[RequiredScope] with a scope on that column.',
                        $class,
                        $table,
                        implode(', ', $tenant[$table]),
                    ))
                        ->identifier('shirakaba.tenantTable')
                        ->tip('See vendor/shirakaba/docs/fixes/shirakaba.tenantTable.md')
                        ->file($file)
                        ->line($line)
                        ->build();
                }
            }
        }
        $conditioned = [];
        foreach ($node->get(TenantConditionCollector::class) as $roots) {
            foreach ($roots as $root) {
                $conditioned[$root] = true;
            }
        }
        foreach ($node->get(TableAccessCollector::class) as $file => $accesses) {
            foreach ($accesses as [, $line, $kind, $filtered, $compared, $root]) {
                foreach ($filtered as $table) {
                    if (!isset($tenant[$table]) || isset($scoped[$table]) || $compared || $root !== null && isset($conditioned[$root])) {
                        continue;
                    }
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        $root === null && $kind === 'SQL text'
                            ? '%s reaches the tenant table %s without comparing its tenant column %s, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.'
                            : '%s reaches the tenant table %s without where() on its tenant column %s in the same chain, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.',
                        $kind,
                        $table,
                        implode(', ', $tenant[$table]),
                    ))
                        ->identifier('shirakaba.tenantTable')
                        ->tip('See vendor/shirakaba/docs/fixes/shirakaba.tenantTable.md')
                        ->file($file)
                        ->line($line)
                        ->build();
                }
            }
        }

        return $errors;
    }
}
