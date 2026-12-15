<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports a Secret's reveal() whose value goes straight into a response, an exception message, a
 * log entry or the output (design/09-security.md). It looks at the arguments themselves and the
 * expressions built in them (concatenation, sprintf()), not through variables or other functions:
 * the Secret type keeps the value out of strings; this catches the obvious ways back in.
 *
 * @implements Rule<Node>
 */
final readonly class RevealedSecretRule implements Rule
{
    private const string SECRET = 'Shirakaba\Core\Config\Secret';

    /** @var list<string> Classes whose constructor arguments reach a client, a log or a trace. */
    private const array SINK_CLASSES = ['Shirakaba\Core\Http\ResponseValue', 'Throwable'];

    private const string LOGGER = 'Psr\Log\LoggerInterface';

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        [$sink, $arguments] = match (true) {
            $node instanceof New_ && $node->class instanceof Name => [
                $this->sinkClass($scope->resolveName($node->class)),
                array_map(static fn (Node\Arg $arg): Expr => $arg->value, $node->getArgs()),
            ],
            $node instanceof MethodCall && !$node->isFirstClassCallable() && new ObjectType(self::LOGGER)->isSuperTypeOf($scope->getType($node->var))->yes()
                => ['a log entry', array_map(static fn (Node\Arg $arg): Expr => $arg->value, $node->getArgs())],
            $node instanceof Node\Stmt\Echo_ => ['the output', $node->exprs],
            $node instanceof Expr\Print_ => ['the output', [$node->expr]],
            default => [null, []],
        };
        if ($sink === null) {
            return [];
        }
        $errors = [];
        $finder = new NodeFinder();
        foreach ($arguments as $argument) {
            $calls = $finder->find(
                $argument,
                static fn (Node $found): bool => (
                    $found instanceof MethodCall && $found->name instanceof Identifier && $found->name->toLowerString() === 'reveal'
                ),
            );
            foreach ($calls as $call) {
                if (
                    !$call instanceof MethodCall
                    || $this->insideFunction($argument, $call)
                    || !new ObjectType(self::SECRET)->isSuperTypeOf($scope->getType($call->var))->yes()
                ) {
                    continue;
                }
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'A revealed Secret goes into %s; pass the Secret to the service that needs it and reveal it there.',
                    $sink,
                ))
                    ->identifier('shirakaba.revealedSecret')
                    ->tip('See vendor/shirakaba/docs/fixes/shirakaba.revealedSecret.md')
                    ->line($call->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    private function sinkClass(string $class): ?string
    {
        if (!$this->reflectionProvider->hasClass($class)) {
            return null;
        }
        $reflection = $this->reflectionProvider->getClass($class);
        foreach (self::SINK_CLASSES as $sink) {
            if ($reflection->getName() === $sink || $reflection->isSubclassOf($sink) || $reflection->implementsInterface($sink)) {
                return $sink === 'Throwable' ? 'an exception message' : 'a response';
            }
        }

        return null;
    }

    /**
     * Whether $call sits in a closure or arrow function inside $argument, which runs later.
     */
    private function insideFunction(Expr $argument, MethodCall $call): bool
    {
        foreach (new NodeFinder()->findInstanceOf($argument, Expr\Closure::class) as $closure) {
            if ($closure->getStartFilePos() <= $call->getStartFilePos() && $call->getEndFilePos() <= $closure->getEndFilePos()) {
                return true;
            }
        }
        foreach (new NodeFinder()->findInstanceOf($argument, Expr\ArrowFunction::class) as $arrow) {
            if ($arrow->getStartFilePos() <= $call->getStartFilePos() && $call->getEndFilePos() <= $arrow->getEndFilePos()) {
                return true;
            }
        }

        return false;
    }
}
