<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Reports a Permit whose policy is unknown passed to a parameter that requires the permit of one
 * policy (design/09-security.md). PHPStan accepts a Permit without type arguments wherever any
 * Permit<...> is expected, so without this rule a permit from one check would open a service that
 * requires another.
 *
 * @implements Rule<CallLike>
 */
final readonly class PermitArgumentRule implements Rule
{
    private const string PERMIT = 'Shirakaba\Auth\Permit';
    private const string POLICY = 'Shirakaba\Auth\Policy';

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isFirstClassCallable()) {
            return [];
        }
        $acceptor = $this->acceptor($node, $scope);
        if ($acceptor === null) {
            return [];
        }
        $parameters = $acceptor->getParameters();
        $errors = [];
        foreach ($node->getArgs() as $position => $argument) {
            if ($argument->unpack) {
                continue;
            }
            $parameter = null;
            foreach ($parameters as $index => $candidate) {
                if (
                    $argument->name === null
                        ? $index === $position
                            || $candidate->isVariadic()
                            && $index < $position
                        : $candidate->getName() === $argument->name->toString()
                ) {
                    $parameter = $candidate;
                }
            }
            if ($parameter === null) {
                continue;
            }
            $required = self::policies($parameter->getType());
            if ($required === null || $required === [] || $required === [self::POLICY]) {
                continue;
            }
            $given = self::policies($scope->getType($argument->value));
            if ($given === null || $given !== [] && $given !== [self::POLICY]) {
                continue;
            }
            $policy = implode(', ', $required);
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Argument $%s requires a permit of %s, but this permit does not say which policy allowed it; take it from #[Authorize(...)] on a method or function with @param Permit<Resource, Policy>, or from Permit::check().',
                $parameter->getName(),
                $policy,
            ))
                ->identifier('shirakaba.permitArgument')
                ->tip('See vendor/shirakaba/docs/fixes/shirakaba.permitArgument.md')
                ->line($argument->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * The policy classes of a Permit type, or null for a type that is not a Permit.
     *
     * @return list<string>|null
     */
    private static function policies(Type $type): ?array
    {
        if (!new ObjectType(self::PERMIT)->isSuperTypeOf($type)->yes()) {
            return null;
        }

        return $type->getTemplateType(self::PERMIT, 'TPolicy')->getObjectClassNames();
    }

    private function acceptor(CallLike $call, Scope $scope): ?ParametersAcceptor
    {
        $variants = match (true) {
            $call instanceof MethodCall && $call->name instanceof Identifier => $scope
                ->getMethodReflection($scope->getType($call->var), $call->name->toString())
                ?->getVariants(),
            $call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier => $this->method(
                $scope->resolveName($call->class),
                $call->name->toString(),
                $scope,
            ),
            $call instanceof New_ && $call->class instanceof Name => $this->method($scope->resolveName($call->class), '__construct', $scope),
            $call instanceof FuncCall && $call->name instanceof Name && $this->reflectionProvider->hasFunction($call->name, $scope) => $this->reflectionProvider
                ->getFunction($call->name, $scope)
                ->getVariants(),
            default => null,
        };

        return $variants === null || $variants === [] ? null : ParametersAcceptorSelector::selectFromArgs($scope, $call->getArgs(), $variants);
    }

    /**
     * @return list<ParametersAcceptor>|null
     */
    private function method(string $class, string $name, Scope $scope): ?array
    {
        if (!$this->reflectionProvider->hasClass($class)) {
            return null;
        }
        $reflection = $this->reflectionProvider->getClass($class);

        return $reflection->hasMethod($name) ? $reflection->getMethod($name, $scope)->getVariants() : null;
    }
}
