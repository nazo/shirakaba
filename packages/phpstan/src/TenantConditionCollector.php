<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * Collects where() and whereIn() calls on a column of `shirakaba.tenantColumns`, for
 * TenantTableRule: the query builder call their chain starts from, which TableAccessCollector
 * records with the table. A condition only counts in the same expression as the table, such as
 * `Select::from('projects')->where('organisation', '=', $id)`; one added to a query kept in a
 * variable is not seen.
 *
 * @implements Collector<MethodCall, string>
 */
final readonly class TenantConditionCollector implements Collector
{
    /** @var list<string> */
    private const array CONDITIONS = ['where', 'wherein'];

    /** @var list<string> */
    private const array BUILDERS = ['Shirakaba\Query\Select', 'Shirakaba\Query\Update', 'Shirakaba\Query\Delete'];

    /**
     * @param list<string> $tenantColumns the columns that tie a row to a tenant
     */
    public function __construct(
        private array $tenantColumns = [],
    ) {}

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): ?string
    {
        if (!$node->name instanceof Identifier || !in_array($node->name->toLowerString(), self::CONDITIONS, true)) {
            return null;
        }
        $argument = $node->getArgs()[0]->value ?? null;
        if ($argument === null) {
            return null;
        }
        foreach ($scope->getType($argument)->getConstantStrings() as $value) {
            $parts = explode('.', $value->getValue());
            if (in_array(strtolower(end($parts)), array_map(strtolower(...), $this->tenantColumns), true)) {
                return self::root($node, $scope);
            }
        }

        return null;
    }

    /**
     * The query builder call a chain of method calls starts from, such as `Select::from(...)`, as
     * the file and position of that call; null when the chain starts elsewhere.
     */
    public static function root(Expr $call, Scope $scope): ?string
    {
        while ($call instanceof MethodCall) {
            $call = $call->var;
        }
        if (!$call instanceof StaticCall || !$call->class instanceof Name || !in_array($scope->resolveName($call->class), self::BUILDERS, true)) {
            return null;
        }

        return $scope->getFile() . ':' . $call->getStartFilePos();
    }
}
