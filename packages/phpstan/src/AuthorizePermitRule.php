<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports an #[Authorize(SomePolicy::class)] Permit parameter whose declared type names another
 * policy, or none (design/09-security.md). The handler's @param is what PHPStan trusts when the
 * permit reaches a service that takes Permit<Order, CancelOrder>, so it must be the policy the
 * attribute runs. PHPStan reads no @param on closures and arrow functions, so a Permit parameter
 * there is reported too: make such a handler a method or a function.
 *
 * @implements Rule<FunctionLike>
 */
final readonly class AuthorizePermitRule implements Rule
{
    private const string AUTHORIZE = 'Shirakaba\Auth\Authorize';
    private const string PERMIT = 'Shirakaba\Auth\Permit';

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $closure = $node instanceof Node\Expr\Closure || $node instanceof Node\Expr\ArrowFunction;
        $reflected = $closure ? [] : $this->parameters($node, $scope);
        $errors = [];
        foreach ($node->getParams() as $index => $parameter) {
            $policy = $this->policy($parameter, $scope);
            if ($policy === null || !$parameter->var instanceof Node\Expr\Variable || !is_string($parameter->var->name)) {
                continue;
            }
            $name = $parameter->var->name;
            $type = $closure
                ? $scope->getFunctionType($parameter->type, false, false)
                : ($reflected[$index] ?? null)?->getType();
            if ($type === null || !new ObjectType(self::PERMIT)->isSuperTypeOf($type)->yes()) {
                continue;
            }
            $declared = $type->getTemplateType(self::PERMIT, 'TPolicy')->getObjectClassNames();
            if (!$closure && $declared === [$policy]) {
                continue;
            }
            $separator = strrpos($policy, '\\');
            $short = $separator === false ? $policy : substr($policy, $separator + 1);
            $errors[] = RuleErrorBuilder::message(
                $closure
                    ? sprintf(
                        '#[Authorize(%s::class)] gives $%s a permit, but a closure cannot declare its type, so services would accept it as a permit of any policy; make the handler a method or a function with @param Permit<Resource, %s>.',
                        $short,
                        $name,
                        $short,
                    )
                    : sprintf(
                        '#[Authorize(%s::class)] gives $%s a permit of %s, but its type names %s; declare it as Permit<Resource, %s> in its @param.',
                        $short,
                        $name,
                        $policy,
                        $declared === [] ? 'no policy' : implode(', ', $declared),
                        $short,
                    ),
            )
                ->identifier('shirakaba.authorizePermit')
                ->tip('See vendor/shirakaba/docs/fixes/shirakaba.authorizePermit.md')
                ->line($parameter->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * The parameters of a method or function as PHPStan reads them, @param types included.
     *
     * @return list<ParameterReflection>
     */
    private function parameters(FunctionLike $node, Scope $scope): array
    {
        if ($node instanceof Node\Stmt\ClassMethod) {
            $class = $scope->getClassReflection();
            $name = $node->name->toString();

            $variants = $class !== null && $class->hasNativeMethod($name) ? $class->getNativeMethod($name)->getVariants() : [];

            return count($variants) === 1 ? array_values($variants[0]->getParameters()) : [];
        }
        if ($node instanceof Node\Stmt\Function_ && $node->namespacedName !== null && $this->reflectionProvider->hasFunction($node->namespacedName, null)) {
            $variants = $this->reflectionProvider->getFunction($node->namespacedName, null)->getVariants();

            return count($variants) === 1 ? array_values($variants[0]->getParameters()) : [];
        }

        return [];
    }

    private function policy(Node\Param $parameter, Scope $scope): ?string
    {
        foreach ($parameter->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($scope->resolveName($attribute->name) !== self::AUTHORIZE) {
                    continue;
                }
                $argument = null;
                foreach ($attribute->args as $position => $arg) {
                    if ($arg->name === null && $position === 0 || $arg->name?->toString() === 'policy') {
                        $argument = $arg->value;
                    }
                }
                $values = $argument === null ? [] : $scope->getType($argument)->getConstantStrings();

                return count($values) === 1 ? ltrim($values[0]->getValue(), '\\') : null;
            }
        }

        return null;
    }
}
