<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports withoutScope() switching off a #[RequiredScope] outside `shirakaba.unscopedPaths`
 * (design/08-database.md). A required scope exists so that every query of a tenant's entity
 * names the tenant; switching it off is for administration and fixtures, in reviewed paths.
 * Default scopes such as NotDeleted may be switched off anywhere.
 *
 * @implements Rule<MethodCall>
 */
final readonly class WithoutRequiredScopeRule implements Rule
{
    private const string QUERY = 'Shirakaba\Orm\EntityQuery';
    private const string REQUIRED_SCOPE = 'Shirakaba\Orm\Attribute\RequiredScope';

    /**
     * @param list<string> $unscopedPaths regular expressions of files allowed to switch scopes off
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private array $unscopedPaths = [],
    ) {}

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || $node->name->toLowerString() !== 'withoutscope' || $this->allowed($scope->getFile())) {
            return [];
        }
        $query = $scope->getType($node->var);
        if (!new ObjectType(self::QUERY)->isSuperTypeOf($query)->yes()) {
            return [];
        }
        $errors = [];
        foreach ($query->getTemplateType(self::QUERY, 'T')->getObjectClassNames() as $entity) {
            $required = $this->requiredScopes($entity);
            foreach ($node->getArgs() as $argument) {
                foreach ($scope->getType($argument->value)->getConstantStrings() as $class) {
                    if (!in_array(ltrim($class->getValue(), '\\'), $required, true)) {
                        continue;
                    }
                    $separator = strrpos($class->getValue(), '\\');
                    $short = $separator === false ? $class->getValue() : substr($class->getValue(), $separator + 1);
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'withoutScope(%s::class) switches off the scope %s requires (#[RequiredScope]); pass ->scoped(new %s(...)), or move code that must reach every tenant to a path in shirakaba.unscopedPaths.',
                        $short,
                        $entity,
                        $short,
                    ))
                        ->identifier('shirakaba.withoutRequiredScope')
                        ->tip('See vendor/shirakaba/docs/fixes/shirakaba.withoutRequiredScope.md')
                        ->build();
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function requiredScopes(string $entity): array
    {
        if (!$this->reflectionProvider->hasClass($entity)) {
            return [];
        }
        $scopes = [];
        foreach ($this->reflectionProvider->getClass($entity)->getNativeReflection()->getAttributes(self::REQUIRED_SCOPE) as $attribute) {
            $arguments = $attribute->getArguments();
            $value = $arguments['scope'] ?? $arguments[0] ?? null;
            if (is_string($value)) {
                $scopes[] = ltrim($value, '\\');
            }
        }

        return $scopes;
    }

    private function allowed(string $file): bool
    {
        foreach ($this->unscopedPaths as $pattern) {
            if (preg_match($pattern, $file) === 1) {
                return true;
            }
        }

        return false;
    }
}
