<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Collects calls whose target is known without types, for TenantTableRule, which follows them to
 * find where a query's parent row was checked: `self::`, `static::` and `Class::` methods,
 * `$this->` methods and functions. The line and the target, named as FunctionCollector names it.
 *
 * @implements Collector<CallLike, array{int, string}>
 *
 * @internal
 */
final readonly class CallCollector implements Collector
{
    public function __construct(
        private ReflectionProvider $reflection,
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return array{int, string}|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        $target = null;
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            $target = $scope->resolveName($node->class) . '::' . $node->name->toString();
        } elseif (
            $node instanceof MethodCall
            && $node->var instanceof Variable
            && $node->var->name === 'this'
            && $node->name instanceof Identifier
            && $scope->getClassReflection() !== null
        ) {
            $target = $scope->getClassReflection()->getName() . '::' . $node->name->toString();
        } elseif ($node instanceof FuncCall && $node->name instanceof Name) {
            // A function PHPStan cannot load is named as PHP would look it up first.
            $target = $this->reflection->hasFunction($node->name, $scope)
                ? $this->reflection->getFunction($node->name, $scope)->getName()
                : ($node->name->isUnqualified() && $scope->getNamespace() !== null ? $scope->getNamespace() . '\\' : '') . $node->name->toString();
        }

        return $target === null ? null : [$node->getStartLine(), strtolower($target)];
    }
}
