<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * Collects the fields policies guard with #[Guards], for GuardedFieldRule: the policy, the classes
 * its find() returns and the fields.
 *
 * @implements Collector<InClassNode, array{string, list<string>, list<string>}>
 *
 * @internal
 */
final readonly class GuardCollector implements Collector
{
    private const string POLICY = 'Shirakaba\Auth\Policy';
    private const string GUARDS = 'Shirakaba\Auth\Guards';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return array{string, list<string>, list<string>}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();
        if (!$class->implementsInterface(self::POLICY) || !$class->hasNativeMethod('find')) {
            return null;
        }
        $fields = [];
        foreach ($node->getOriginalNode()->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($scope->resolveName($attribute->name) !== self::GUARDS) {
                    continue;
                }
                foreach ($attribute->args as $argument) {
                    foreach ($scope->getType($argument->value)->getConstantStrings() as $field) {
                        $fields[] = $field->getValue();
                    }
                }
            }
        }
        if ($fields === []) {
            return null;
        }
        // The declared return type, read from the code so it does not depend on loading the class.
        $resources = [];
        $find = $node->getOriginalNode()->getMethod('find');
        $type = $find?->returnType;
        $names = match (true) {
            $type instanceof Name => [$type],
            $type instanceof NullableType && $type->type instanceof Name => [$type->type],
            $type instanceof UnionType => array_values(array_filter($type->types, static fn ($part): bool => $part instanceof Name)),
            default => [],
        };
        foreach ($names as $name) {
            $resolved = $scope->resolveName($name);
            if (!in_array(strtolower($resolved), ['null', 'object', 'self', 'static'], true)) {
                $resources[] = $resolved;
            }
        }

        return [$class->getName(), array_values(array_unique($resources)), array_values(array_unique($fields))];
    }
}
