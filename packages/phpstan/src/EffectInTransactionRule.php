<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports network calls made inside a database transaction (design/08-database.md): a rollback
 * cannot take back a mail or an HTTP request, and the transaction holds its locks while it waits.
 * A call is a network call when its method is tagged `@phpstan-impure io.network...` (the mailer,
 * the HTTP client, Redis, Mercure), is PSR-18's sendRequest(), or is mail() or a curl function.
 * Code is inside a transaction in the work passed to Writer::transaction() and in functions that
 * take a Transaction, except in callbacks passed to afterCommit(). Calls made through other
 * functions are not followed.
 *
 * @implements Rule<CallLike>
 */
final readonly class EffectInTransactionRule implements Rule
{
    private const string WRITER = 'Shirakaba\Database\Writer';
    private const string TRANSACTION = 'Shirakaba\Database\Transaction';
    private const string PSR_CLIENT = 'Psr\Http\Client\ClientInterface';

    /** @var list<string> */
    private const array FUNCTIONS = ['mail', 'curl_exec', 'curl_multi_exec', 'fsockopen', 'stream_socket_client'];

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
        $effect = $this->effect($node, $scope);
        if ($effect === null || !$this->inTransaction($scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s makes a network call inside a database transaction: a rollback cannot take it back, and the transaction waits on it. Run it in $tx->afterCommit(...), or queue it with the transaction\'s writer.',
                $effect,
            ))
                ->identifier('shirakaba.effectInTransaction')
                ->tip('See vendor/shirakaba/docs/fixes/shirakaba.effectInTransaction.md')
                ->build(),
        ];
    }

    private function inTransaction(Scope $scope): bool
    {
        // Innermost first: a callback passed to afterCommit() runs after the commit.
        foreach (array_reverse($scope->getFunctionCallStack()) as $call) {
            if (!$call instanceof MethodReflection || $call->getDeclaringClass()->getName() !== self::WRITER) {
                continue;
            }
            if ($call->getName() === 'afterCommit') {
                return false;
            }
            if ($call->getName() === 'transaction') {
                return true;
            }
        }
        $transaction = new ObjectType(self::TRANSACTION);
        $functions = [$scope->getAnonymousFunctionReflection(), $scope->getFunction()];
        foreach ($functions as $function) {
            foreach ($function?->getParameters() ?? [] as $parameter) {
                if ($transaction->isSuperTypeOf($parameter->getType())->yes()) {
                    return true;
                }
            }
        }

        return false;
    }

    private function effect(CallLike $call, Scope $scope): ?string
    {
        if ($call instanceof FuncCall) {
            $name = $call->name instanceof Name ? strtolower($call->name->toString()) : null;

            return $name !== null && in_array(ltrim($name, '\\'), self::FUNCTIONS, true) ? ltrim($name, '\\') . '()' : null;
        }
        $method = match (true) {
            ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->name instanceof Identifier => $scope->getMethodReflection(
                $scope->getType($call->var),
                $call->name->toString(),
            ),
            $call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier => $this->staticMethod(
                $scope->resolveName($call->class),
                $call->name->toString(),
                $scope,
            ),
            default => null,
        };
        if ($method === null) {
            return null;
        }
        $class = $method->getDeclaringClass();
        $label = $class->getName() . '::' . $method->getName() . '()';
        if ($method->getName() === 'sendRequest' && ($class->getName() === self::PSR_CLIENT || $class->implementsInterface(self::PSR_CLIENT))) {
            return $label;
        }

        return preg_match('/@phpstan-impure[^\n]*\bio\.network\b/', $method->getDocComment() ?? '') === 1 ? $label : null;
    }

    private function staticMethod(string $class, string $name, Scope $scope): ?ExtendedMethodReflection
    {
        if (!$this->reflectionProvider->hasClass($class)) {
            return null;
        }
        $reflection = $this->reflectionProvider->getClass($class);

        return $reflection->hasMethod($name) ? $reflection->getMethod($name, $scope) : null;
    }
}
