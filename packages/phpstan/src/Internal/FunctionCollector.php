<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Internal;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * Collects the lines of functions, methods and closures, for TenantTableRule, which attributes a
 * query to the innermost one around it: the first and last line, and the name of a function or
 * method (`class::method`, in lower case) or null for a closure.
 *
 * @implements Collector<FunctionLike, array{int, int, ?string}>
 *
 * @internal
 */
final readonly class FunctionCollector implements Collector
{
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    /**
     * @return array{int, int, ?string}
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $name = null;
        if ($node instanceof ClassMethod) {
            $class = $scope->getClassReflection();
            $name = $class === null ? null : strtolower($class->getName() . '::' . $node->name->toString());
        } elseif ($node instanceof Function_) {
            $name = strtolower($node->namespacedName?->toString() ?? $node->name->toString());
        }

        return [$node->getStartLine(), $node->getEndLine(), $name];
    }

    /**
     * The innermost of the collected functions around a line, or null outside all of them.
     *
     * @param list<array{int, int, ?string}> $functions
     * @return array{int, int, ?string}|null
     */
    public static function innermost(array $functions, int $line): ?array
    {
        $best = null;
        foreach ($functions as $function) {
            [$start, $end] = $function;
            if ($start <= $line && $line <= $end && ($best === null || ($end - $start) < ($best[1] - $best[0]))) {
                $best = $function;
            }
        }

        return $best;
    }
}
