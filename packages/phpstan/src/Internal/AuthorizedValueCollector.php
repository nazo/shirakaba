<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Collects the variables that hold a resource some policy allowed, for GuardedFieldRule: parameters
 * with #[Authorize(Policy::class)], and variables assigned the resource of a Permit
 * (`$order = $permit->resource`). Each entry is the line where the variable gets the value, its
 * name and the policies.
 *
 * @implements Collector<Node, list<array{int, string, list<string>}>>
 *
 * @internal
 */
final readonly class AuthorizedValueCollector implements Collector
{
    private const string AUTHORIZE = 'Shirakaba\Auth\Authorize';
    private const string PERMIT = 'Shirakaba\Auth\Permit';

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<array{int, string, list<string>}>|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if ($node instanceof FunctionLike) {
            $found = [];
            foreach ($node->getParams() as $parameter) {
                $policy = self::authorizedBy($parameter, $scope);
                if ($policy !== null && $parameter->var instanceof Variable && is_string($parameter->var->name)) {
                    $found[] = [$parameter->getStartLine(), $parameter->var->name, [$policy]];
                }
            }

            return $found === [] ? null : $found;
        }
        if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
            $policies = self::resourcePolicies($node->expr, $scope);

            return $policies === null ? null : [[$node->getStartLine(), $node->var->name, $policies]];
        }

        return null;
    }

    /**
     * The policies of a Permit whose resource an expression reads (`$permit->resource`), or null.
     *
     * @return list<string>|null
     */
    public static function resourcePolicies(Node\Expr $expression, Scope $scope): ?array
    {
        if (!$expression instanceof PropertyFetch || !$expression->name instanceof Identifier || $expression->name->toString() !== 'resource') {
            return null;
        }

        return self::policies($scope->getType($expression->var));
    }

    /**
     * The policy classes of a Permit type, or null for a type that is not a Permit.
     *
     * @return list<string>|null
     */
    public static function policies(Type $type): ?array
    {
        if (!new ObjectType(self::PERMIT)->isSuperTypeOf($type)->yes()) {
            return null;
        }

        return $type->getTemplateType(self::PERMIT, 'TPolicy')->getObjectClassNames();
    }

    private static function authorizedBy(Param $parameter, Scope $scope): ?string
    {
        foreach ($parameter->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $argument = $attribute->args[0]->value ?? null;
                if ($argument === null || $scope->resolveName($attribute->name) !== self::AUTHORIZE) {
                    continue;
                }
                $values = $scope->getType($argument)->getConstantStrings();
                if (count($values) === 1) {
                    return ltrim($values[0]->getValue(), '\\');
                }
            }
        }

        return null;
    }
}
