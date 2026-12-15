<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * Collects the fields `Entities::change()` and `Entities::patch()` set, for GuardedFieldRule: the
 * line, the entity classes, the fields (constant keys of the changes), and what proves a policy
 * allowed it: for change(), the variable the entity is read from or the policies of the Permit
 * whose resource it is; for patch(), the policies of the permits in scope.
 *
 * @implements Collector<StaticCall, array{int, list<string>, list<string>, ?string, list<string>}>
 *
 * @internal
 */
final readonly class GuardedChangeCollector implements Collector
{
    private const string ENTITIES = 'Shirakaba\Orm\Entities';

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    /**
     * @return array{int, list<string>, list<string>, ?string, list<string>}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if (!$node->class instanceof Name || !$node->name instanceof Identifier || $scope->resolveName($node->class) !== self::ENTITIES) {
            return null;
        }
        $name = $node->name->toLowerString();
        $arguments = $node->getArgs();
        if ($name === 'change') {
            $entity = $arguments[0]->value ?? null;
            $changes = $arguments[1]->value ?? null;
            if ($entity === null || $changes === null) {
                return null;
            }
            $classes = $scope->getType($entity)->getObjectClassNames();
            $variable = $entity instanceof Variable && is_string($entity->name) ? $entity->name : null;
            $policies = AuthorizedValueCollector::resourcePolicies($entity, $scope) ?? [];
        } elseif ($name === 'patch') {
            $class = $arguments[0]->value ?? null;
            $changes = $arguments[2]->value ?? null;
            if ($class === null || $changes === null) {
                return null;
            }
            $classes = array_map(static fn ($value): string => $value->getValue(), $scope->getType($class)->getConstantStrings());
            $variable = null;
            $policies = [];
            foreach ($scope->getDefinedVariables() as $defined) {
                array_push($policies, ...AuthorizedValueCollector::policies($scope->getVariableType($defined)) ?? []);
            }
        } else {
            return null;
        }
        $fields = [];
        foreach ($scope->getType($changes)->getConstantArrays() as $array) {
            foreach ($array->getKeyTypes() as $key) {
                foreach ($key->getConstantStrings() as $field) {
                    $fields[] = $field->getValue();
                }
            }
        }
        if ($classes === [] || $fields === []) {
            return null;
        }

        return [$node->getStartLine(), $classes, array_values(array_unique($fields)), $variable, array_values(array_unique($policies))];
    }
}
