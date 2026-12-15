<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * Collects the tables of entities, for ScopedTableAccessRule and TenantTableRule: the table, the
 * entity class, the classes of its #[RequiredScope]s (none for an entity without one) and the
 * line of the class.
 *
 * @implements Collector<InClassNode, array{string, string, list<string>, int}>
 *
 * @internal
 */
final readonly class EntityTableCollector implements Collector
{
    private const string TABLE = 'Shirakaba\Orm\Attribute\Table';
    private const string REQUIRED_SCOPE = 'Shirakaba\Orm\Attribute\RequiredScope';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return array{string, string, list<string>, int}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        $table = null;
        $scopes = [];
        foreach ($node->getOriginalNode()->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $name = $scope->resolveName($attribute->name);
                $argument = $attribute->args[0]->value ?? null;
                if ($argument === null) {
                    continue;
                }
                $values = $scope->getType($argument)->getConstantStrings();
                if (count($values) !== 1) {
                    continue;
                }
                if ($name === self::TABLE) {
                    $table = $values[0]->getValue();
                } elseif ($name === self::REQUIRED_SCOPE) {
                    $scopes[] = $values[0]->getValue();
                }
            }
        }

        return $table === null ? null : [$table, $node->getClassReflection()->getName(), $scopes, $node->getStartLine()];
    }
}
