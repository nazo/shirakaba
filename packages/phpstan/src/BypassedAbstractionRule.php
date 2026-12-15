<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports PHP APIs that bypass what the framework provides for them, in application code
 * (design/13-static-analysis-and-agents.md): the environment, superglobals, PHP sessions,
 * header() and exit, curl and mail(), and PDO built by hand. Each bypass skips a guarantee: Env
 * fails at start-up and keeps credentials in Secret, the request is the same under every runtime,
 * responses carry their headers, the HTTP client refuses private addresses, and Database leases
 * connections per request.
 *
 * It checks files matching `shirakaba.applicationPaths`, except `shirakaba.wiringPaths`, where the
 * application is assembled; `shirakaba.allowedApis` lists APIs an application allows anyway. With
 * no application paths the rule is off.
 *
 * @implements Rule<Node>
 */
final readonly class BypassedAbstractionRule implements Rule
{
    private const array SUPERGLOBALS = [
        '_ENV' => 'read configuration with Env in the wiring and pass the values in',
        '_SERVER' => 'take what you need from the request, through an extractor such as #[Header]',
        '_GET' => 'take query parameters with #[Query]',
        '_POST' => 'take the body with #[JsonBody] or #[FormBody]',
        '_COOKIE' => 'take cookies with #[Cookie]',
        '_FILES' => 'take uploads from the form body',
        '_REQUEST' => 'take the value from the request through an extractor',
        '_SESSION' => 'use Session from shirakaba/session',
    ];

    private const array FUNCTIONS = [
        'getenv' => 'read configuration with Env in the wiring and pass the values in',
        'putenv' => 'pass configuration as values instead of changing the environment',
        'header' => 'return a response value that carries the header',
        'setcookie' => 'return a response value that carries the cookie',
        'setrawcookie' => 'return a response value that carries the cookie',
        'http_response_code' => 'return a response value with the status',
        'mail' => 'send through a Mailer',
        'fsockopen' => 'use the HTTP client or a package client',
    ];

    private const array PREFIXES = [
        'curl_' => 'use the HTTP client from shirakaba/http-client',
        'session_' => 'use Session from shirakaba/session',
    ];

    /**
     * @param list<string> $applicationPaths regular expressions of application code to check
     * @param list<string> $wiringPaths regular expressions of files that assemble the application
     * @param list<string> $allowedApis APIs to allow anyway, such as "getenv", "$_SERVER" or "PDO"
     */
    public function __construct(
        private array $applicationPaths = [],
        private array $wiringPaths = [],
        private array $allowedApis = [],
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
        $found = $this->bypass($node, $scope);
        if ($found === null) {
            return [];
        }
        [$api, $instead] = $found;
        $file = $scope->getFile();
        if (in_array($api, $this->allowedApis, true) || !self::matches($this->applicationPaths, $file) || self::matches($this->wiringPaths, $file)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s bypasses the framework in application code; %s.',
                $api === 'exit' ? 'exit' : ($api[0] === '$' || $api === 'PDO' ? $api : $api . '()'),
                $instead,
            ))
                ->identifier('shirakaba.bypassedAbstraction')
                ->tip('See vendor/shirakaba/docs/fixes/shirakaba.bypassedAbstraction.md')
                ->build(),
        ];
    }

    /**
     * @return array{string, string}|null the API as allowedApis names it, and what to use instead
     */
    private function bypass(Node $node, Scope $scope): ?array
    {
        if ($node instanceof Expr\Variable && is_string($node->name) && isset(self::SUPERGLOBALS[$node->name])) {
            return ['$' . $node->name, self::SUPERGLOBALS[$node->name]];
        }
        if ($node instanceof Expr\FuncCall && $node->name instanceof Name) {
            $name = strtolower(ltrim($node->name->toString(), '\\'));
            if (isset(self::FUNCTIONS[$name])) {
                return [$name, self::FUNCTIONS[$name]];
            }
            foreach (self::PREFIXES as $prefix => $instead) {
                if (str_starts_with($name, $prefix)) {
                    return [$name, $instead];
                }
            }

            return null;
        }
        $pdo = 'use Database from shirakaba/database, which leases connections per request';
        if (
            (
                $node instanceof Expr\New_
                || $node instanceof Expr\StaticCall
            )
            && $node->class instanceof Name
            && self::isPdo($scope->resolveName($node->class))
        ) {
            return ['PDO', $pdo];
        }
        if ($node instanceof Expr\Exit_) {
            return ['exit', 'throw an exception or return a response, so the runtime can finish the request'];
        }

        return null;
    }

    /**
     * PDO and its driver subclasses (Pdo\Sqlite, Pdo\Mysql, ...).
     */
    private static function isPdo(string $class): bool
    {
        $class = strtolower(ltrim($class, '\\'));

        return $class === 'pdo' || str_starts_with($class, 'pdo\\');
    }

    /**
     * @param list<string> $patterns
     */
    private static function matches(array $patterns, string $file): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $file) === 1) {
                return true;
            }
        }

        return false;
    }
}
