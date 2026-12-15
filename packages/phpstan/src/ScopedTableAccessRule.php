<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Shirakaba\PHPStan\Internal\EntityTableCollector;
use Shirakaba\PHPStan\Internal\TableAccessCollector;

/**
 * Reports SQL text and query builder calls that reach the table of an entity with a
 * #[RequiredScope] (design/08-database.md). The ORM applies the scope; SQL and the query builder
 * do not, so a tenant predicate forgotten there leaks rows that no check sees. Paths in
 * `shirakaba.unscopedPaths` may do it on purpose, such as administration or test fixtures.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class ScopedTableAccessRule implements Rule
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
        $entities = [];
        foreach ($node->get(EntityTableCollector::class) as $collected) {
            foreach ($collected as [$table, $class, $scopes]) {
                if ($scopes !== []) {
                    $entities[strtolower($table)] = [$class, $scopes];
                }
            }
        }
        $errors = [];
        foreach ($node->get(TableAccessCollector::class) as $file => $accesses) {
            foreach ($accesses as [$tables, $line, $kind]) {
                foreach ($tables as $table) {
                    if (!isset($entities[$table])) {
                        continue;
                    }
                    [$class, $scopes] = $entities[$table];
                    $separator = strrpos($class, '\\');
                    $short = $separator === false ? $class : substr($class, $separator + 1);
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s reaches the table %s of %s, which requires the scope %s (#[RequiredScope]) that only the ORM applies; query it with Entities::query(%s::class)->scoped(...), or allow this path in shirakaba.unscopedPaths.',
                        $kind,
                        $table,
                        $class,
                        implode(', ', $scopes),
                        $short,
                    ))
                        ->identifier('shirakaba.scopedTable')
                        ->tip('See vendor/shirakaba/docs/fixes/shirakaba.scopedTable.md')
                        ->file($file)
                        ->line($line)
                        ->build();
                }
            }
        }

        return $errors;
    }
}
