<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<ClassMethod> */
final readonly class PublicApiNamingRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $scope->getClassReflection();
        if (
            !$node->isPublic()
            || $class === null
            || !str_starts_with($class->getName(), 'Shirakaba\\')
            || str_contains($class->getName(), '\\Internal\\')
            || str_contains($class->getName(), '\\Tests\\')
            || str_contains($node->getDocComment()?->getText() ?? '', '@internal')
            || $class->isInternal()
        ) {
            return [];
        }
        $name = $node->name->toString();
        $type = $node->returnType;
        $nullable =
            $type instanceof Node\NullableType
            || $type instanceof Node\UnionType
            && array_any($type->types, static fn ($t): bool => $t instanceof Node\Identifier && $t->toLowerString() === 'null');
        $problem = null;
        if (preg_match('/^find(?:[A-Z]|$)/', $name) === 1 && !$nullable) {
            $problem = 'A find lookup must return null when missing.';
        }
        if (
            preg_match('/^get(?:[A-Z]|$)/', $name) === 1
            && $nullable
            && !array_any($class->getInterfaces(), static fn ($interface): bool => $interface->hasNativeMethod($name))
        ) {
            $problem = 'A get lookup must throw when missing. Use find for nullable results.';
        }
        if ($name === 'of' && (!$node->isStatic() || !$type instanceof Node\Name)) {
            $problem = 'Reserve of for static value construction.';
        }
        $connection = false;
        foreach ($node->params as $parameter) {
            if (
                $parameter->type instanceof Node\Name
                && in_array($parameter->type->toString(), ['Shirakaba\\Database\\Reader', 'Shirakaba\\Database\\Writer'], true)
            ) {
                $connection = true;
            } elseif (
                $connection
                && $parameter->default === null
                && !$parameter->variadic
                && $parameter->var instanceof Node\Expr\Variable
                && !in_array($parameter->var->name, ['clock', 'options', 'ttl'], true)
            ) {
                $problem = 'Place the subject before the database connection.';
            }
        }
        if ($class->getName() === 'Shirakaba\\Orm\\EntityQuery' && in_array($name, ['fetch', 'first', 'into', 'update', 'delete', 'forceDelete'], true)) {
            $problem = 'Use fetchAll, fetchOne, projectAll or an explicit bulk write name.';
        }
        if ($problem === null) {
            return [];
        }
        return [RuleErrorBuilder::message($problem)->identifier('shirakaba.naming')->tip('See vendor/shirakaba/docs/fixes/shirakaba.naming.md')->build()];
    }
}
