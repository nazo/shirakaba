# API index

Generated from this release with PHPStan reflection. Paths are relative to `vendor/shirakaba/`.

## shirakaba/auth

### `Shirakaba\Auth\Authenticated`

class · `auth/src/Authenticated.php` Requires an authenticated principal of the parameter's type: `#[Authenticated] User $user`.

```text
__construct(string $realm = 'api', string|null $via = null)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Auth\Authentication`

class · `auth/src/Authentication.php` The principal of the current request and the authentication mechanism that established it, as registered in the RequestScope (design/09-security.md).

```text
__construct(object $principal, string $mechanism)
static register(Shirakaba\Core\Scope\RequestScope $scope, object $principal, string $mechanism): Shirakaba\Auth\Authentication
```

### `Shirakaba\Auth\Authorize`

class · `auth/src/Authorize.php` Loads the resource a route key names and runs a policy on it before the handler (design/09-security.md):

```text
__construct(class-string<Shirakaba\Auth\Policy> $policy, string $key = 'id', string $realm = 'api')
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Auth\BearerAuthentication`

class · `auth/src/BearerAuthentication.php` Verifies `Authorization: Bearer` credentials (RFC 6750, design/09-security.md).

```text
__construct(Shirakaba\Auth\TokenVerifier $verifier, string $realm = 'api', string $name = 'bearer')
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
static challenge(string $realm, string|null $error = null): string
```

### `Shirakaba\Auth\Guards`

class · `auth/src/Guards.php` Fields of a policy's resource that only code which went through the policy may change (design/09-security.md):

```text
__construct(string ...$fields)
```

### `Shirakaba\Auth\JwtKey`

class · `auth/src/JwtKey.php` A verification key bound to exactly one algorithm (design/09-security.md).

```text
static hmac(string $secret, string|null $id = null): Shirakaba\Auth\JwtKey
static rsa(string $publicKeyPem, string|null $id = null): Shirakaba\Auth\JwtKey
static ec(string $publicKeyPem, string|null $id = null): Shirakaba\Auth\JwtKey
```

### `Shirakaba\Auth\JwtVerifier`

class · `auth/src/JwtVerifier.php` Shirakaba's minimal JWT (JWS compact) verifier: HS256, RS256 and ES256 (design/09-security.md).

```text
__construct(list<Shirakaba\Auth\JwtKey> $keys, Closure $principal, string|null $issuer = null, string|null $audience = null, int $leeway = 60, bool $requireExpiration = true, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock)
verify(string $token, Shirakaba\Core\Scope\RequestScope $scope): object|null
claims(string $token): array<string, mixed>|null
```

### `Shirakaba\Auth\Permit`

class · `auth/src/Permit.php` Proof that a policy allowed an operation on a resource (design/09-security.md).

```text
static check(TCheckedPolicy of Shirakaba\Auth\Policy $policy, object $principal, TCheckedResource of object $resource): Shirakaba\Auth\Permit<TCheckedResource of object, TCheckedPolicy of Shirakaba\Auth\Policy>
```

### `Shirakaba\Auth\Policy`

interface · `auth/src/Policy.php` Decides whether a principal may perform one operation on one resource (design/09-security.md).

```text
find(string $key, object $principal, Shirakaba\Core\Scope\RequestScope $scope): object|null
allows(object $principal, object $resource): bool
```

### `Shirakaba\Auth\TokenVerifier`

interface · `auth/src/TokenVerifier.php` Turns a bearer token into the principal it identifies (design/09-security.md).

```text
verify(string $token, Shirakaba\Core\Scope\RequestScope $scope): object|null
```

## shirakaba/console

### `Shirakaba\Console\Argument`

class · `console/src/Argument.php` A positional argument: `#[Argument] string $file`.

```text
__construct(string $description = '')
```

### `Shirakaba\Console\Console`

class · `console/src/Console.php` A built console: parses the command line, runs one command and returns its exit code.

```text
run(list<string> $argv, Shirakaba\Console\Output|null $output = null): int
```

### `Shirakaba\Console\ConsoleBuilder`

class · `console/src/ConsoleBuilder.php` Collects an application's commands (design/10-background-work.md):

```text
__construct(string $name, string $description = '')
command(string $name, callable $handler, string $description = ''): static(Shirakaba\Console\ConsoleBuilder)
default(string $name): static(Shirakaba\Console\ConsoleBuilder)
build(): Shirakaba\Console\Console
```

### `Shirakaba\Console\Introspection`

class · `console/src/Introspection.php` Turns descriptions into the text and JSON of the introspection commands.

```text
static typeName(Shirakaba\Core\Description\Type $type): string
static type(Shirakaba\Core\Description\Type $type): array<string, mixed>
static constraints(list<Shirakaba\Core\Extraction\Constraint> $constraints): array<string, mixed>
```

### `Shirakaba\Console\Option`

class · `console/src/Option.php` A named option: `#[Option] int $batch = 500` is `--batch=1000` or `--batch 1000`.

```text
__construct(string $description = '', string|null $name = null, string|null $short = null)
```

### `Shirakaba\Console\Output`

class · `console/src/Output.php` Where a command writes: standard output for results, standard error for messages.

```text
__construct(resource $stdout, resource $stderr)
static standard(): Shirakaba\Console\Output
write(string $text): void
line(string $text = ''): void
error(string $text): void
isTerminal(): bool
```

### `Shirakaba\Console\RouteCommands`

class · `console/src/RouteCommands.php` Registers `routes` and `routes:show`, so people and coding agents can ask an application which handler serves a request and what it accepts and returns:

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $app, string $prefix = ''): void
```

### `Shirakaba\Console\Testing\ConsoleResult`

class · `console/src/Testing/ConsoleResult.php`

```text
__construct(int $exitCode, string $output, string $errors)
```

### `Shirakaba\Console\Testing\ConsoleTester`

class · `console/src/Testing/ConsoleTester.php` Runs a console in a test and captures what it writes.

```text
__construct(Shirakaba\Console\Console $console)
run(string ...$arguments): Shirakaba\Console\Testing\ConsoleResult
```

### `Shirakaba\Console\UsageError`

class · `console/src/UsageError.php` The command line was wrong: an unknown command or option, a missing argument, a value of the wrong type.

### `Shirakaba\Console\VerifyCommand`

class · `console/src/VerifyCommand.php` Eager build, specification comparison and local analysis and tests.

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, string $root, Closure $app, (Closure)|null $specification = null, array<string, Closure> $extra = array{}): void
```

## shirakaba/core

### `Shirakaba\Core\AppBuilder`

class · `core/src/AppBuilder.php` Assembles an application in plain PHP (design/01-principles.md): global middleware, observers and routes.

```text
__construct(Psr\Http\Message\ResponseFactoryInterface|null $responses = null, Psr\Http\Message\StreamFactoryInterface|null $streams = null)
middleware(Psr\Http\Server\MiddlewareInterface ...$middleware): static(Shirakaba\Core\AppBuilder)
translateFailures(Shirakaba\Core\Http\TranslatesFailures ...$translators): static(Shirakaba\Core\AppBuilder)
renderErrorsWith(Shirakaba\Core\Http\ErrorRenderer $renderer): static(Shirakaba\Core\AppBuilder)
observe(Shirakaba\Core\Observe\Observer ...$observers): static(Shirakaba\Core\AppBuilder)
get(string $path, callable $handler): Shirakaba\Core\RouteDefinition
post(string $path, callable $handler): Shirakaba\Core\RouteDefinition
put(string $path, callable $handler): Shirakaba\Core\RouteDefinition
patch(string $path, callable $handler): Shirakaba\Core\RouteDefinition
delete(string $path, callable $handler): Shirakaba\Core\RouteDefinition
head(string $path, callable $handler): Shirakaba\Core\RouteDefinition
options(string $path, callable $handler): Shirakaba\Core\RouteDefinition
route(list<string> $methods, string $path, callable $handler): Shirakaba\Core\RouteDefinition
group(string $prefix, Closure $define): Shirakaba\Core\RouteGroup
build(bool $lazy = false): Shirakaba\Core\Application
describe(): Shirakaba\Core\Description\ApplicationDescription
```

### `Shirakaba\Core\Application`

class · `core/src/Application.php` A built, immutable application: a PSR-15 request handler.

```text
handle(Psr\Http\Message\ServerRequestInterface $request): Psr\Http\Message\ResponseInterface
handleWith(Psr\Http\Message\ServerRequestInterface $request, Shirakaba\Core\Scope\RequestOptions $options): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Config\Env`

class · `core/src/Config/Env.php` Typed access to environment variables, read once in the application's wiring (design/09-security.md).

```text
__construct(array<string, string> $variables)
static fromProcess(): Shirakaba\Core\Config\Env
string(string $name, string|null $default = null): string
secret(string $name): Shirakaba\Core\Config\Secret
int(string $name, int|null $default = null): int
bool(string $name, bool|null $default = null): bool
```

### `Shirakaba\Core\Config\Secret`

class · `core/src/Config/Secret.php` A credential that must not reach a response, a log or an error (design/09-security.md): an API key, a token, a password.

```text
__construct(string $value)
reveal(): string
equals(string $candidate): bool
__debugInfo(): array<string, string>
__serialize(): array
```

### `Shirakaba\Core\Description\ApplicationDescription`

class · `core/src/Description/ApplicationDescription.php` Everything an application exposes, as returned by AppBuilder::describe() (design/04-routing-and-handlers.md).

```text
__construct(list<Shirakaba\Core\Description\RouteDescription> $routes)
```

### `Shirakaba\Core\Description\ConstType`

class · `core/src/Description/ConstType.php` Exactly one string value, such as the discriminator of a union member ("type": "follow").

```text
__construct(string $value)
isNullable(): bool
```

### `Shirakaba\Core\Description\DescribesParameter`

interface · `core/src/Description/DescribesParameter.php` Implemented by extractors that can describe the parameter they fill (design/04-routing-and-handlers.md).

```text
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Core\Description\DescribesResponse`

interface · `core/src/Description/DescribesResponse.php` Implemented by response value classes that can say what they produce without an instance.

```text
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Core\Description\DocComment`

class · `core/src/Description/DocComment.php` Reads the prose of doc comments for descriptions, such as the description of a DTO field in OpenAPI.

```text
static ofParameter(ReflectionParameter $parameter): string
static text(string $comment): string
```

### `Shirakaba\Core\Description\EnumType`

class · `core/src/Description/EnumType.php`

```text
__construct(class-string<BackedEnum> $class, list<int|string> $values, bool $nullable = false)
static of(class-string<BackedEnum> $class, bool $nullable = false): Shirakaba\Core\Description\EnumType
isNullable(): bool
```

### `Shirakaba\Core\Description\EventChannelDescription`

class · `core/src/Description/EventChannelDescription.php` A channel of events served by a hub rather than by a route (design/11-real-time-events.md), for tooling such as the OpenAPI generator: its topic template, the template's parameters, whether subscribers need a token, and the union of its event payloads.

```text
__construct(string $name, string $channel, array<string, Shirakaba\Core\Description\EnumType|Shirakaba\Core\Description\ScalarType> $parameters, bool $private, string $summary, Shirakaba\Core\Description\UnionType $payload)
```

### `Shirakaba\Core\Description\EventStreamType`

class · `core/src/Description/EventStreamType.php` A Server-Sent Events stream: the events it may send, by event name, with the type of each event's data (design/11-real-time-events.md).

```text
__construct(array<string, Shirakaba\Core\Description\Type> $events)
isNullable(): bool
```

### `Shirakaba\Core\Description\FileType`

class · `core/src/Description/FileType.php` An uploaded file in a multipart body.

```text
__construct(list<string> $mediaTypes = array{}, bool $nullable = false)
isNullable(): bool
```

### `Shirakaba\Core\Description\ListType`

class · `core/src/Description/ListType.php`

```text
__construct(Shirakaba\Core\Description\Type $items, bool $nullable = false)
isNullable(): bool
```

### `Shirakaba\Core\Description\MapType`

class · `core/src/Description/MapType.php` An object with arbitrary string keys whose values share one type, such as `{"👍": 2}`.

```text
__construct(Shirakaba\Core\Description\Type $values, bool $nullable = false)
isNullable(): bool
```

### `Shirakaba\Core\Description\MixedType`

class · `core/src/Description/MixedType.php` Any value; used when an extractor accepts input it does not constrain.

```text
isNullable(): bool
```

### `Shirakaba\Core\Description\ObjectType`

class · `core/src/Description/ObjectType.php` A structured value with named properties, such as a DTO mapped from a JSON object.

```text
__construct(class-string $class, list<Shirakaba\Core\Description\Property> $properties, bool $additionalProperties = false, bool $nullable = false, string|null $name = null, bool $output = false)
static forOutput(Shirakaba\Core\Description\Type $type): Shirakaba\Core\Description\Type
isNullable(): bool
```

### `Shirakaba\Core\Description\ParameterDescription`

class · `core/src/Description/ParameterDescription.php` What one handler parameter reads from the request (design/04-routing-and-handlers.md).

```text
__construct(string $source, string $name, string $parameter, Shirakaba\Core\Description\Type $type, bool $required, bool $hasDefault = false, mixed $default = null, list<Shirakaba\Core\Extraction\Constraint> $constraints = array{}, list<string> $mediaTypes = array{})
```

### `Shirakaba\Core\Description\Property`

class · `core/src/Description/Property.php`

```text
__construct(string $name, Shirakaba\Core\Description\Type $type, bool $required, bool $hasDefault = false, mixed $default = null, list<Shirakaba\Core\Extraction\Constraint> $constraints = array{}, string $description = '')
```

### `Shirakaba\Core\Description\ResponseDeclaration`

interface · `core/src/Description/ResponseDeclaration.php` An attribute on a handler that declares one of its responses (design/06-json-and-openapi.md).

```text
responseDescription(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Core\Description\ResponseDescription`

class · `core/src/Description/ResponseDescription.php`

```text
__construct(int $status, string $contentType = '', Shirakaba\Core\Description\Type|null $body = null, string $description = '')
```

### `Shirakaba\Core\Description\RouteDescription`

class · `core/src/Description/RouteDescription.php`

```text
__construct(string $method, string $template, string|null $name, list<string> $templateParameters, list<Shirakaba\Core\Description\ParameterDescription> $parameters, list<string> $undescribed, list<class-string> $responses, list<Shirakaba\Core\Description\ResponseDescription> $declaredResponses = array{}, bool $documented = true, string $handler = '', string $access = 'public', list<class-string> $middleware = array{})
static handlerName(Closure $handler): string
```

### `Shirakaba\Core\Description\ScalarType`

class · `core/src/Description/ScalarType.php`

```text
__construct(string $name, bool $nullable = false, string|null $format = null)
isNullable(): bool
```

### `Shirakaba\Core\Description\Type`

interface · `core/src/Description/Type.php` A neutral description of the values a parameter or property accepts (design/04-routing-and-handlers.md).

```text
isNullable(): bool
```

### `Shirakaba\Core\Description\UnionType`

class · `core/src/Description/UnionType.php` One of several object types, told apart by a discriminator property whose value names the member (a tagged union, OpenAPI oneOf with a discriminator).

```text
__construct(class-string $class, string $discriminator, array<string, Shirakaba\Core\Description\ObjectType> $members, bool $nullable = false, string|null $name = null, bool $output = false)
isNullable(): bool
```

### `Shirakaba\Core\Extraction\ArgumentResolver`

interface · `core/src/Extraction/ArgumentResolver.php` Produces one handler argument for a request.

```text
resolve(Shirakaba\Core\Extraction\Exchange $exchange): mixed
```

### `Shirakaba\Core\Extraction\BodyExtractor`

interface · `core/src/Extraction/BodyExtractor.php` An extractor that consumes the request body.

### `Shirakaba\Core\Extraction\Constraint`

interface · `core/src/Extraction/Constraint.php` An attribute that restricts an already converted value (design/04-routing-and-handlers.md).

```text
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Core\Extraction\Cookie`

class · `core/src/Extraction/Cookie.php` Fills a parameter from a request cookie: `#[Cookie('theme')] string $theme = 'light'`.

```text
__construct(string $name)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Core\Extraction\Exchange`

class · `core/src/Extraction/Exchange.php` What a resolver sees of the request being handled.

```text
__construct(Psr\Http\Message\ServerRequestInterface $request, array<string, string> $routeParameters, Shirakaba\Core\Scope\RequestScope $scope)
```

### `Shirakaba\Core\Extraction\ExtractionFailure`

class · `core/src/Extraction/ExtractionFailure.php` A handler argument could not be extracted from the request: a 400 (design/04-routing-and-handlers.md).

```text
__construct(string $detail, string $code = 'invalid-parameter')
static missing(string $source, string $name): Shirakaba\Core\Extraction\ExtractionFailure
static invalid(string $source, string $name, string $expectation, string $code = 'invalid-parameter'): Shirakaba\Core\Extraction\ExtractionFailure
static repeated(string $source, string $name): Shirakaba\Core\Extraction\ExtractionFailure
```

### `Shirakaba\Core\Extraction\HandlerParameter`

class · `core/src/Extraction/HandlerParameter.php` A handler parameter being planned, with the route it belongs to.

```text
__construct(ReflectionParameter $reflection, string $route, list<string> $routeParameters)
name(): string
describe(): string
```

### `Shirakaba\Core\Extraction\Header`

class · `core/src/Extraction/Header.php` Fills a parameter from a request header: `#[Header('X-Request-Id')] string $requestId`.

```text
__construct(string $name)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Core\Extraction\ParameterExtractor`

interface · `core/src/Extraction/ParameterExtractor.php` An attribute that fills one handler parameter (design/04-routing-and-handlers.md).

```text
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
```

### `Shirakaba\Core\Extraction\Path`

class · `core/src/Extraction/Path.php` Fills a parameter from a route template parameter: `#[Path] int $id` for "/users/{id}".

```text
__construct(string|null $name = null)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Core\Extraction\Query`

class · `core/src/Extraction/Query.php` Fills a parameter from a query string parameter: `#[Query] int $page = 1`.

```text
__construct(string|null $name = null)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Core\Extraction\RequestValue`

interface · `core/src/Extraction/RequestValue.php` A domain type that path, query and header extractors can build from the request string, so a rule is written once instead of on every parameter (design/04-routing-and-handlers.md):

```text
static fromRequestValue(string $value): static(Shirakaba\Core\Extraction\RequestValue)|null
static requestValueType(): Shirakaba\Core\Description\Type
static requestValueConstraints(): list<Shirakaba\Core\Extraction\Constraint>
```

### `Shirakaba\Core\Extraction\RequiresIdentity`

interface · `core/src/Extraction/RequiresIdentity.php` An extractor that refuses anonymous requests for a non-nullable parameter.

### `Shirakaba\Core\Extraction\Scalar`

class · `core/src/Extraction/Scalar.php` The strict scalar parsing rules of the built-in extractors (design/04-routing-and-handlers.md), for reuse in RequestValue implementations.

```text
static int(string $value): int|null
static bool(string $value): bool|null
```

### `Shirakaba\Core\Http\ErrorRenderer`

interface · `core/src/Http/ErrorRenderer.php` Turns a failure into a response (design/05-errors-and-observability.md).

```text
render(Shirakaba\Core\Http\Failure $failure, Psr\Http\Message\ServerRequestInterface $request): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Http\Failure`

class · `core/src/Http/Failure.php` An error as handed to an ErrorRenderer: only what may be shown to clients (design/05-errors-and-observability.md).

```text
__construct(int<400, 599> $status, string $detail = '', string $type = 'about:blank', string $title = '', array<string, string> $headers = array{}, array<string, mixed> $extensions = array{})
static fromThrowable(Throwable $error): Shirakaba\Core\Http\Failure
```

### `Shirakaba\Core\Http\HttpFailure`

class · `core/src/Http/HttpFailure.php` A deliberate HTTP error, rendered as RFC 9457 Problem Details (design/05-errors-and-observability.md).

```text
__construct(int<400, 599> $status, string $detail = '', string $type = 'about:blank', string $title = '', array<string, string> $headers = array{}, array<string, mixed> $extensions = array{}, Throwable|null $previous = null)
static badRequest(string $detail = ''): Shirakaba\Core\Http\HttpFailure
static unauthorized(string $challenge, string $detail = ''): Shirakaba\Core\Http\HttpFailure
static forbidden(string $detail = ''): Shirakaba\Core\Http\HttpFailure
static notFound(string $detail = ''): Shirakaba\Core\Http\HttpFailure
static conflict(string $detail = ''): Shirakaba\Core\Http\HttpFailure
```

### `Shirakaba\Core\Http\NoContent`

class · `core/src/Http/NoContent.php` A 204 No Content response.

```text
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Core\Http\ProblemCode`

class · `core/src/Http/ProblemCode.php` Stable codes for the Problem Details Shirakaba sends to clients: a `code` member on the problem, and a `code` on each entry of `errors`.

```text
static all(): list<string>
```

### `Shirakaba\Core\Http\ProblemDetails`

class · `core/src/Http/ProblemDetails.php` The default error renderer: RFC 9457 Problem Details as application/problem+json (design/05-errors-and-observability.md).

```text
__construct(Shirakaba\Core\Http\ResponseContext $context)
render(Shirakaba\Core\Http\Failure $failure, Psr\Http\Message\ServerRequestInterface $request): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Http\Responds`

class · `core/src/Http/Responds.php` Declares a response a handler produces without a typed body (design/06-json-and-openapi.md), typically an error it throws or an empty success:

```text
__construct(int $status, string $description = '', string $contentType = '')
responseDescription(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Core\Http\ResponseContext`

class · `core/src/Http/ResponseContext.php` The application's PSR-17 factories, handed to response values, and the route's default status: its declared success status when it declares exactly one (design/06-json-and-openapi.md).

```text
__construct(Psr\Http\Message\ResponseFactoryInterface $responses, Psr\Http\Message\StreamFactoryInterface $streams, int|null $defaultStatus = null)
status(int|null $given, int $fallback = 200): int
```

### `Shirakaba\Core\Http\ResponseValue`

interface · `core/src/Http/ResponseValue.php` A handler result that knows how to become a response.

```text
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Http\Text`

class · `core/src/Http/Text.php` A plain text response.

```text
__construct(string $body, int|null $status = null, string $contentType = 'text/plain; charset…')
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Core\Http\TranslatesFailures`

interface · `core/src/Http/TranslatesFailures.php` Turns exceptions of a library that does not know HTTP into deliberate failures, such as an ORM's "not found" into a 404 (design/08-database.md).

```text
translate(Throwable $error): Shirakaba\Core\Http\HttpFailure|null
```

### `Shirakaba\Core\InvalidApplication`

class · `core/src/InvalidApplication.php` The application definition is invalid: a route, handler or extractor was set up wrongly.

```text
__construct(string $message, int $code = 0, Throwable|null $previous = null)
```

### `Shirakaba\Core\Messages`

class · `core/src/Messages.php` Points an error message at its page in shirakaba/docs (design/13-static-analysis-and-agents.md): the cause, the fixes with their trade-offs and a correct example, matching the installed version.

```text
static see(string $code): string
```

### `Shirakaba\Core\Observe\Event`

interface · `core/src/Observe/Event.php` Something a package reports during a request through RequestScope::record(), such as a database statement.

```text
name(): string
duration(): float|null
attributes(): array<string, bool|float|int|string>
```

### `Shirakaba\Core\Observe\Observation`

interface · `core/src/Observe/Observation.php` Events of one request, in order: matched (only when a route matches), handlerFinished (only when the handler returned), failed and cleanupFailed (any number), responseReady (always, last).

```text
matched(Shirakaba\Core\Observe\RouteSummary $route): void
handlerFinished(): void
failed(Throwable $error): void
cleanupFailed(Throwable $error): void
recorded(Shirakaba\Core\Observe\Event $event): void
responseReady(int $status): void
```

### `Shirakaba\Core\Observe\Observer`

interface · `core/src/Observe/Observer.php` Receives a call for every request and returns the observation that follows it (design/05-errors-and-observability.md).

```text
begin(Shirakaba\Core\Observe\RequestSummary $request): Shirakaba\Core\Observe\Observation
```

### `Shirakaba\Core\Observe\RequestSummary`

class · `core/src/Observe/RequestSummary.php` What observers learn about a request before routing.

```text
__construct(string $method, string $protocolVersion, array<string, string> $propagation = array{})
```

### `Shirakaba\Core\Observe\RouteSummary`

class · `core/src/Observe/RouteSummary.php` The route that matched a request, identified by its template rather than the raw path.

```text
__construct(string $method, string $template, string|null $name)
```

### `Shirakaba\Core\RequiresAccess`

interface · `core/src/RequiresAccess.php` Middleware that enforces access before invoking the next handler.

### `Shirakaba\Core\RouteDefinition`

class · `core/src/RouteDefinition.php` A route being declared.

```text
public(): static(Shirakaba\Core\RouteDefinition)
name(string $name): static(Shirakaba\Core\RouteDefinition)
undocumented(): static(Shirakaba\Core\RouteDefinition)
isDocumented(): bool
middleware(Psr\Http\Server\MiddlewareInterface ...$middleware): static(Shirakaba\Core\RouteDefinition)
routeName(): string|null
getMiddleware(): list<Psr\Http\Server\MiddlewareInterface>
```

### `Shirakaba\Core\RouteGroup`

class · `core/src/RouteGroup.php` Declares routes under a common path prefix and middleware (design/04-routing-and-handlers.md).

```text
middleware(Psr\Http\Server\MiddlewareInterface ...$middleware): static(Shirakaba\Core\RouteGroup)
get(string $path, callable $handler): Shirakaba\Core\RouteDefinition
post(string $path, callable $handler): Shirakaba\Core\RouteDefinition
put(string $path, callable $handler): Shirakaba\Core\RouteDefinition
patch(string $path, callable $handler): Shirakaba\Core\RouteDefinition
delete(string $path, callable $handler): Shirakaba\Core\RouteDefinition
head(string $path, callable $handler): Shirakaba\Core\RouteDefinition
options(string $path, callable $handler): Shirakaba\Core\RouteDefinition
route(list<string> $methods, string $path, callable $handler): Shirakaba\Core\RouteDefinition
group(string $prefix, Closure $define): Shirakaba\Core\RouteGroup
```

### `Shirakaba\Core\Scope\Cancellation`

class · `core/src/Scope/Cancellation.php` Cooperative cancellation of one request (design/03-runtimes-and-scopes.md).

```text
request(string $reason = 'The request was…'): void
isRequested(): bool
throwIfRequested(): void
```

### `Shirakaba\Core\Scope\Deadline`

class · `core/src/Scope/Deadline.php` A point in time by which a request should finish, on the monotonic clock (design/03-runtimes-and-scopes.md).

```text
static in(float $seconds, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock): Shirakaba\Core\Scope\Deadline
remaining(): float
isExpired(): bool
throwIfExpired(): void
```

### `Shirakaba\Core\Scope\Provide`

class · `core/src/Scope/Provide.php` Makes application-scoped services available in every request's scope under the types they are asked for (design/08-database.md), for classes built per request such as #[Db] repositories:

```text
__construct(class-string-map<T of object, T> $services)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Scope\RequestCancelled`

class · `core/src/Scope/RequestCancelled.php` Thrown by Cancellation::throwIfRequested().

### `Shirakaba\Core\Scope\RequestOptions`

class · `core/src/Scope/RequestOptions.php` What a runtime passes to Application::handleWith() for one request.

```text
__construct(Shirakaba\Core\Scope\Cancellation $cancellation = Shirakaba\Core\Scope\Cancellation, Shirakaba\Core\Scope\Deadline|null $deadline = null, bool $worker = false)
```

### `Shirakaba\Core\Scope\RequestScope`

class · `core/src/Scope/RequestScope.php` State that belongs to one request (design/03-runtimes-and-scopes.md): values registered by type, cleanup callbacks, cancellation and an optional deadline.

```text
static from(Psr\Http\Message\ServerRequestInterface $request): Shirakaba\Core\Scope\RequestScope
set(T of object $value, class-string<T of object>|null $as = null): void
find(class-string<T of object> $type): (T of object)|null
get(class-string<T of object> $type): T of object
defer(Closure $cleanup): void
cancellation(): Shirakaba\Core\Scope\Cancellation
deadline(): Shirakaba\Core\Scope\Deadline|null
record(Shirakaba\Core\Observe\Event $event): void
```

### `Shirakaba\Core\Scope\ScopeOwningBody`

interface · `core/src/Scope/ScopeOwningBody.php` A response body that keeps using request resources after the handler returned, and therefore takes over closing the request scope (design/03-runtimes-and-scopes.md).

```text
adoptScope(Closure $closeScope): void
```

### `Shirakaba\Core\Scope\ScopedWork`

class · `core/src/Scope/ScopedWork.php` Runs work outside HTTP, such as a queued job, with the lifetime and observation of a request (design/03-runtimes-and-scopes.md and design/05-errors-and-observability.md): a fresh RequestScope whose cleanups run afterwards, and the application's observers seeing it as a "request" with $kind as method and $name as route.

```text
static run(list<Shirakaba\Core\Observe\Observer> $observers, string $kind, string $name, Shirakaba\Core\Scope\Cancellation $cancellation, Closure $work, array<string, string> $propagation = array{}, (Closure)|null $status = null, (Closure)|null $finish = null): Throwable|null
```

### `Shirakaba\Core\Testing\ResponseJson`

class · `core/src/Testing/ResponseJson.php` Reads JSON response bodies in tests without hand-written type juggling:

```text
static decode(Psr\Http\Message\ResponseInterface $response): mixed
static at(Psr\Http\Message\ResponseInterface $response, string $pointer): mixed
```

### `Shirakaba\Core\Testing\TestClient`

class · `core/src/Testing/TestClient.php` Calls an application in-process, without a server or superglobals.

```text
__construct(Psr\Http\Server\RequestHandlerInterface $application, Psr\Http\Message\ServerRequestFactoryInterface|null $requests = null, Psr\Http\Message\StreamFactoryInterface|null $streams = null, string $baseUri = 'http://localhost')
request(string $method, string $target, array<string, list<string>|string> $headers = array{}, string $body = '', array<mixed> $serverParams = array{}): Psr\Http\Message\ResponseInterface
form(string $method, string $target, array<string, list<string>|string> $fields, array<string, Psr\Http\Message\UploadedFileInterface> $files = array{}, array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
get(string $target, array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
head(string $target, array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
options(string $target, array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
post(string $target, string $body = '', array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
put(string $target, string $body = '', array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
patch(string $target, string $body = '', array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
delete(string $target, array<string, list<string>|string> $headers = array{}): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Core\Testing\TestEvent`

class · `core/src/Testing/TestEvent.php` A recorded event with fixed contents, for testing observers.

```text
__construct(string $name, float|null $duration = null, array<string, bool|float|int|string> $attributes = array{})
name(): string
duration(): float|null
attributes(): array<string, bool|float|int|string>
```

## shirakaba/cors

### `Shirakaba\Cors\Cors`

class · `cors/src/Cors.php` Cross-Origin Resource Sharing, configured in PHP:

```text
__construct(list<string> $allowedOrigins, list<string> $allowedMethods = array{'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'}, list<string> $allowedHeaders = array{'Content-Type'}, list<string> $exposedHeaders = array{}, bool $allowCredentials = false, int|null $maxAge = null, Psr\Http\Message\ResponseFactoryInterface|null $responses = null)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

## shirakaba/database

### `Shirakaba\Database\Connection`

class · `database/src/Connection.php` One open connection with its dialect.

```text
statistics(): array<int, float|int>
settingsHash(): string
reader(): Shirakaba\Database\Reader
writer(): Shirakaba\Database\Writer
hasWriter(): bool
receivesNotifications(): bool
waitForNotification(int $timeoutMilliseconds): array<string, string>|null
setSetting(string $name, string|null $value): void
inTransaction(): bool
afterCommit(Closure $callback): void
record(Shirakaba\Database\Observe\DatabaseEvent $event): void
```

### `Shirakaba\Database\ConnectionLeased`

class · `database/src/ConnectionLeased.php` Reported when a request gets its database connection: a new one, with the time connecting took, or one reused from an earlier request.

```text
__construct(bool $reused, float $seconds, string $system, int $previousUses = 0)
name(): string
duration(): float
attributes(): array<string, bool|int|string>
```

### `Shirakaba\Database\Database`

class · `database/src/Database.php` Application-scoped access to one database (design/03-runtimes-and-scopes.md).

```text
__construct(Closure $connect, Shirakaba\Database\Dialect\Dialect|null $dialect = null, bool $reuse = false, float $maxIdleSeconds = 300.0, float $maxLifetimeSeconds = 3600.0, int $maxUses = 10000, Shirakaba\Database\Database|null $replica = null, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock)
lease(Shirakaba\Database\Observe\EventSink|null $events = null): Shirakaba\Database\Lease
connect(): Shirakaba\Database\Connection
```

### `Shirakaba\Database\Dialect\Dialect`

interface · `database/src/Dialect/Dialect.php` What differs between MySQL, PostgreSQL and SQLite, in one place.

```text
name(): string
configure(PDO $pdo): void
reset(PDO $pdo): void
statementTimeout(int<1, max> $milliseconds): list<string>|null
sessionSetting(): string|null
quoteIdentifier(string $identifier): string
supportsReturning(): bool
supportsLocking(): bool
limit(int|null $limit, int|null $offset): string
upsert(string $table, list<string> $conflictColumns, array<string, string> $updateColumns): string
formatInstant(DateTimeImmutable $instant): string
parseInstant(string $value): DateTimeImmutable|null
classify(PDOException $exception): Shirakaba\Database\Error\DatabaseError|null
```

### `Shirakaba\Database\Dialect\Dialects`

class · `database/src/Dialect/Dialects.php` Picks the dialect of a connection.

```text
static of(PDO $pdo): Shirakaba\Database\Dialect\Dialect
```

### `Shirakaba\Database\Dialect\MySql`

class · `database/src/Dialect/MySql.php` MySQL 8.0+ (and compatible servers).

```text
name(): string
configure(PDO $pdo): void
reset(PDO $pdo): void
statementTimeout(int<1, max> $milliseconds): array<int, string>
sessionSetting(): string|null
quoteIdentifier(string $identifier): string
supportsReturning(): bool
supportsLocking(): bool
limit(int|null $limit, int|null $offset): string
upsert(string $table, list<string> $conflictColumns, array<string, string> $updateColumns): string
formatInstant(DateTimeImmutable $instant): string
parseInstant(string $value): DateTimeImmutable|null
classify(PDOException $exception): Shirakaba\Database\Error\DatabaseError|null
```

### `Shirakaba\Database\Dialect\PostgreSql`

class · `database/src/Dialect/PostgreSql.php` PostgreSQL 13+.

```text
name(): string
configure(PDO $pdo): void
reset(PDO $pdo): void
statementTimeout(int<1, max> $milliseconds): array<int, string>
sessionSetting(): string
quoteIdentifier(string $identifier): string
supportsReturning(): bool
supportsLocking(): bool
limit(int|null $limit, int|null $offset): string
upsert(string $table, list<string> $conflictColumns, array<string, string> $updateColumns): string
formatInstant(DateTimeImmutable $instant): string
parseInstant(string $value): DateTimeImmutable|null
classify(PDOException $exception): Shirakaba\Database\Error\DatabaseError|null
```

### `Shirakaba\Database\Dialect\Sqlite`

class · `database/src/Dialect/Sqlite.php` SQLite 3.35+ (RETURNING and upserts).

```text
name(): string
configure(PDO $pdo): void
reset(PDO $pdo): void
statementTimeout(int<1, max> $milliseconds): list<string>|null
sessionSetting(): string|null
quoteIdentifier(string $identifier): string
supportsReturning(): bool
supportsLocking(): bool
limit(int|null $limit, int|null $offset): string
upsert(string $table, list<string> $conflictColumns, array<string, string> $updateColumns): string
formatInstant(DateTimeImmutable $instant): string
parseInstant(string $value): DateTimeImmutable|null
classify(PDOException $exception): Shirakaba\Database\Error\DatabaseError|null
```

### `Shirakaba\Database\Error\ConnectionLost`

class · `database/src/Error/ConnectionLost.php` The connection to the server failed or was dropped.

### `Shirakaba\Database\Error\DatabaseError`

class · `database/src/Error/DatabaseError.php` A database error, wrapping the driver's PDOException.

```text
__construct(PDOException $driverError)
sqlState(): string
```

### `Shirakaba\Database\Error\ForeignKeyViolation`

class · `database/src/Error/ForeignKeyViolation.php` A foreign key constraint rejected the statement.

### `Shirakaba\Database\Error\NotNullViolation`

class · `database/src/Error/NotNullViolation.php` A NOT NULL column received no value.

### `Shirakaba\Database\Error\QueryTimedOut`

class · `database/src/Error/QueryTimedOut.php` A statement ran longer than the time limit of its Reader and was cancelled by the database.

### `Shirakaba\Database\Error\TransientFailure`

class · `database/src/Error/TransientFailure.php` A deadlock, serialisation failure or lock timeout; retrying the transaction may succeed.

### `Shirakaba\Database\Error\UniqueViolation`

class · `database/src/Error/UniqueViolation.php` A unique or primary key constraint rejected the statement.

### `Shirakaba\Database\Lease`

class · `database/src/Lease.php` A connection borrowed from a Database (design/08-database.md).

```text
release(): void
isReleased(): bool
```

### `Shirakaba\Database\Observe\DatabaseEvent`

interface · `database/src/Observe/DatabaseEvent.php` Something the database packages report while they work, such as a statement, a leased connection or a cache lookup.

```text
name(): string
duration(): float|null
attributes(): array<string, bool|float|int|string>
```

### `Shirakaba\Database\Observe\EventSink`

interface · `database/src/Observe/EventSink.php` Receives the events of one lease or connection (design/08-database.md).

```text
record(Shirakaba\Database\Observe\DatabaseEvent $event): void
```

### `Shirakaba\Database\Reader`

class · `database/src/Reader.php` Read access.

```text
withTimeout(float $seconds): static(Shirakaba\Database\Reader)
settingsHash(): string
dialect(): Shirakaba\Database\Dialect\Dialect
record(Shirakaba\Database\Observe\DatabaseEvent $event): void
fetchAll(Shirakaba\Database\Internal\GeneratedSql|string $sql, array<int|string, BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): list<array<string, mixed>>
iterate(Shirakaba\Database\Internal\GeneratedSql|string $sql, array<int|string, BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): Generator<int, array<string, mixed>, mixed, mixed>
fetchOne(Shirakaba\Database\Internal\GeneratedSql|string $sql, array<int|string, BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): array<string, mixed>|null
fetchValue(Shirakaba\Database\Internal\GeneratedSql|string $sql, array<int|string, BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): mixed
```

### `Shirakaba\Database\StatementExecuted`

class · `database/src/StatementExecuted.php` Reported to observers for every statement a request runs.

```text
__construct(string $sql, float $seconds, string $system)
name(): string
duration(): float
attributes(): array<string, string>
```

### `Shirakaba\Database\Testing\TestDatabases`

class · `database/src/Testing/TestDatabases.php` The databases a test suite can run against: always an in-memory SQLite database, and MySQL and PostgreSQL when SHIRAKABA_TEST_MYSQL_DSN or SHIRAKABA_TEST_PGSQL_DSN are set (with the matching _USER and _PASSWORD variables).

```text
static available(): array<string, array<int, Shirakaba\Database\Database>>
```

### `Shirakaba\Database\Transaction`

class · `database/src/Transaction.php` The Writer of a transaction, which only Writer::transaction() creates (design/08-database.md).

```text
withTimeout(float $seconds): static(Shirakaba\Database\Transaction)
```

### `Shirakaba\Database\TransactionBoundary`

class · `database/src/TransactionBoundary.php`

```text
__construct(string $operation, int $depth)
name(): string
duration(): float|null
attributes(): array<string, int>
```

### `Shirakaba\Database\Writer`

class · `database/src/Writer.php` Read and write access, including transactions.

```text
execute(Shirakaba\Database\Internal\GeneratedSql|string $sql, array<int|string, BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): int
lastInsertId(): string
afterCommit(Closure $callback): void
transaction(Closure $work, int<0, max> $retries = 0): T
```

## shirakaba/database-bridge

### `Shirakaba\DatabaseBridge\DatabaseMiddleware`

class · `database-bridge/src/DatabaseMiddleware.php` Makes the databases available to #[Db] parameters: the default one, and others by name for `#[Db('analytics')]`.

```text
__construct(Shirakaba\Database\Database $database, array<string, Shirakaba\Database\Database> $named = array{})
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\DatabaseBridge\Databases`

class · `database-bridge/src/Databases.php` The databases of an application by name, for `#[Db('analytics')]` (design/08-database.md).

```text
__construct(Shirakaba\Database\Database $default, array<string, Shirakaba\Database\Database> $named = array{})
get(string|null $name = null): Shirakaba\Database\Database
```

### `Shirakaba\DatabaseBridge\Db`

class · `database-bridge/src/Db.php` Gives a handler the request's database access (design/08-database.md):

```text
__construct(string|null $database = null, bool $primary = false)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\DatabaseBridge\RecordedDatabaseEvent`

class · `database-bridge/src/RecordedDatabaseEvent.php` An event of the database packages as request observers receive it (design/08-database.md).

```text
__construct(Shirakaba\Database\Observe\DatabaseEvent $event)
name(): string
duration(): float|null
attributes(): array<string, bool|float|int|string>
```

### `Shirakaba\DatabaseBridge\RequestDatabase`

class · `database-bridge/src/RequestDatabase.php` A request's database access (design/08-database.md): the connection is leased on first use, its events go to the request's observers, and it is released, rolled back and reset when the request scope closes (design/03-runtimes-and-scopes.md and design/08-database.md).

```text
static connection(Shirakaba\Database\Database $database, Shirakaba\Core\Scope\RequestScope $scope): Shirakaba\Database\Connection
static reader(Shirakaba\Database\Database $database, Shirakaba\Core\Scope\RequestScope $scope): Shirakaba\Database\Reader
static replicaReader(Shirakaba\Database\Database $database, Shirakaba\Core\Scope\RequestScope $scope): Shirakaba\Database\Reader
static writer(Shirakaba\Database\Database $database, Shirakaba\Core\Scope\RequestScope $scope): Shirakaba\Database\Writer
static setting(Shirakaba\Database\Database $database, Shirakaba\Core\Scope\RequestScope $scope, string $name, string|null $value): void
```

### `Shirakaba\DatabaseBridge\Testing\StatementLog`

class · `database-bridge/src/Testing/StatementLog.php` Collects the statements of each request, for tests that bound how many a request runs , which catches N+1 queries in any layer:

```text
begin(Shirakaba\Core\Observe\RequestSummary $request): Shirakaba\Core\Observe\Observation
last(): list<string>
repeated(): array<string, int>
describe(): string
clear(): void
```

## shirakaba/docs

### `Shirakaba\Docs\AgentCommands`

class · `docs/src/AgentCommands.php` Registers agents:sync (design/13-static-analysis-and-agents.md) in a console, for `shirakaba-docs` and an application's own console.

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, string $projectRoot, string $prefix = ''): void
```

### `Shirakaba\Docs\AgentRules`

class · `docs/src/AgentRules.php` The block shirakaba-docs agents:sync keeps in a project's AGENTS.md (design/13-static-analysis-and-agents.md).

```text
static block(string $version, string $docs): string
static apply(string $file, string $block): string
static installedVersion(): string
```

### `Shirakaba\Docs\Discovery`

class · `docs/src/Discovery.php`

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, string $prefix = ''): void
```

## shirakaba/form

### `Shirakaba\Form\FileTypes`

class · `form/src/FileTypes.php` Restricts an uploaded file to media types detected from its content.

```text
__construct(list<string> $mediaTypes)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Form\FormBody`

class · `form/src/FormBody.php` Maps an HTML form (application/x-www-form-urlencoded or multipart/form-data) into a DTO: `#[FormBody] SignUp $input`.

```text
__construct(int<1, max> $maxBytes = 1048576, bool $allowUnknownFields = false, int<1, max> $maxFields = 1000)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
```

### `Shirakaba\Form\FormList`

class · `form/src/FormList.php` Declares the item type of a repeated form field (`tags[]=a&tags[]=b`): `#[FormList('string')] array $tags = []`.

```text
__construct(string $type)
```

### `Shirakaba\Form\MaxFileSize`

class · `form/src/MaxFileSize.php` Limits the size of an uploaded file, measured on the received data.

```text
__construct(int $bytes)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

## shirakaba/http-client

### `Shirakaba\HttpClient\Addresses`

class · `http-client/src/Addresses.php` The default address policy: only globally routable addresses (RFC 6890), so a URL from outside cannot reach loopback, private networks, link-local addresses such as cloud metadata endpoints, or other special ranges.

```text
static isPublic(string $address): bool
```

### `Shirakaba\HttpClient\CallCancelled`

class · `http-client/src/CallCancelled.php` The request the client is bound to was cancelled while a call was in flight: a RequestCancelled for the framework, and a ClientExceptionInterface for PSR-18 callers, so sendRequest() throws only what PSR-18 allows.

### `Shirakaba\HttpClient\HttpClient`

class · `http-client/src/HttpClient.php` A PSR-18 client for calling other servers (design/09-security.md), on ext-curl:

```text
__construct(Shirakaba\HttpClient\HttpClientOptions $options = Shirakaba\HttpClient\HttpClientOptions, Shirakaba\HttpClient\Resolver $resolver = Shirakaba\HttpClient\SystemResolver, Psr\Http\Message\ResponseFactoryInterface $responses = Shirakaba\Http\Message\HttpFactory, Psr\Http\Message\StreamFactoryInterface $streams = Shirakaba\Http\Message\HttpFactory, Psr\Http\Message\UriFactoryInterface $uris = Shirakaba\Http\Message\HttpFactory, Shirakaba\Core\Scope\RequestScope|null $scope = null, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock, (Closure)|null $transport = null)
in(Shirakaba\Core\Scope\RequestScope $scope): Shirakaba\HttpClient\HttpClient
sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\HttpClient\HttpClientOptions`

class · `http-client/src/HttpClientOptions.php` Limits and hooks of an HttpClient (design/09-security.md).

```text
__construct(float $timeout = 10.0, float $connectTimeout = 5.0, int $maxResponseBytes = 10000000, int $maxRedirects = 5, (Closure)|null $allowAddress = null, (Closure)|null $prepare = null, string $userAgent = 'Shirakaba')
```

### `Shirakaba\HttpClient\HttpRequestSent`

class · `http-client/src/HttpRequestSent.php` Reported to the request's observers for every request the client sends, redirects included.

```text
__construct(string $method, string $scheme, string $host, int $port, int $status, float $seconds, string $error = '')
name(): string
duration(): float
attributes(): array<string, int|string>
```

### `Shirakaba\HttpClient\NetworkError`

class · `http-client/src/NetworkError.php` The exchange failed in transit: connection refused, TLS failure, timeout, or a response larger than the limit ($tooLarge).

```text
__construct(string $message, Psr\Http\Message\RequestInterface $request, bool $timedOut = false, bool $tooLarge = false, Throwable|null $previous = null)
getRequest(): Psr\Http\Message\RequestInterface
```

### `Shirakaba\HttpClient\RequestRefused`

class · `http-client/src/RequestRefused.php` The client would not send the request: a scheme other than HTTP(S), a host that does not resolve or resolves to a refused address, or too many redirects.

```text
__construct(string $message, Psr\Http\Message\RequestInterface $request)
getRequest(): Psr\Http\Message\RequestInterface
```

### `Shirakaba\HttpClient\Resolver`

interface · `http-client/src/Resolver.php` Turns a host name into the IP addresses the client may connect to.

```text
resolve(string $host): list<string>
```

### `Shirakaba\HttpClient\SystemResolver`

class · `http-client/src/SystemResolver.php` Resolves with the system: A and AAAA records from DNS, plus the hosts file.

```text
resolve(string $host): list<string>
```

## shirakaba/http-message

### `Shirakaba\Http\Message\HttpFactory`

class · `http-message/src/HttpFactory.php` PSR-17 factory for every Shirakaba HTTP message type.

```text
createRequest(string $method, Psr\Http\Message\UriInterface|string $uri): Psr\Http\Message\RequestInterface
createResponse(int $code = 200, string $reasonPhrase = ''): Psr\Http\Message\ResponseInterface
createServerRequest(string $method, Psr\Http\Message\UriInterface|string $uri, array<mixed> $serverParams = array{}): Psr\Http\Message\ServerRequestInterface
createStream(string $content = ''): Psr\Http\Message\StreamInterface
createStreamFromFile(string $filename, string $mode = 'r'): Psr\Http\Message\StreamInterface
createStreamFromResource(resource $resource): Psr\Http\Message\StreamInterface
createUploadedFile(Psr\Http\Message\StreamInterface $stream, int|null $size = null, int $error = 0, string|null $clientFilename = null, string|null $clientMediaType = null): Psr\Http\Message\UploadedFileInterface
createUri(string $uri = ''): Psr\Http\Message\UriInterface
```

### `Shirakaba\Http\Message\Request`

class · `http-message/src/Request.php` Immutable PSR-7 client-side (outgoing) request.

```text
__construct(string $method, Psr\Http\Message\UriInterface|string $uri, array<mixed> $headers = array{}, Psr\Http\Message\StreamInterface|string|null $body = null, string $protocolVersion = '1.1')
```

### `Shirakaba\Http\Message\Response`

class · `http-message/src/Response.php` Immutable PSR-7 response.

```text
__construct(int $statusCode = 200, array<mixed> $headers = array{}, Psr\Http\Message\StreamInterface|string|null $body = null, string $protocolVersion = '1.1', string $reasonPhrase = '')
getStatusCode(): int
withStatus(int $code, string $reasonPhrase = ''): static(Shirakaba\Http\Message\Response)
getReasonPhrase(): string
```

### `Shirakaba\Http\Message\ServerRequest`

class · `http-message/src/ServerRequest.php` Immutable PSR-7 server-side (incoming) request.

```text
__construct(string $method, Psr\Http\Message\UriInterface|string $uri, array<mixed> $headers = array{}, Psr\Http\Message\StreamInterface|string|null $body = null, string $protocolVersion = '1.1', array<mixed> $serverParams = array{}, array<mixed> $cookieParams = array{}, array<mixed> $queryParams = array{}, array<mixed> $uploadedFiles = array{}, array<mixed>|object|null $parsedBody = null, array<mixed> $attributes = array{})
getServerParams(): array<mixed>
getCookieParams(): array<mixed>
withCookieParams(array<mixed> $cookies): static(Shirakaba\Http\Message\ServerRequest)
getQueryParams(): array<mixed>
withQueryParams(array<mixed> $query): static(Shirakaba\Http\Message\ServerRequest)
getUploadedFiles(): array<mixed>
withUploadedFiles(array<mixed> $uploadedFiles): static(Shirakaba\Http\Message\ServerRequest)
getParsedBody(): array<mixed>|object|null
withParsedBody(array<mixed>|object|null $data): static(Shirakaba\Http\Message\ServerRequest)
getAttributes(): array<mixed>
getAttribute(string $name, mixed $default = null): mixed
withAttribute(string $name, mixed $value): static(Shirakaba\Http\Message\ServerRequest)
withoutAttribute(string $name): static(Shirakaba\Http\Message\ServerRequest)
```

### `Shirakaba\Http\Message\Stream`

class · `http-message/src/Stream.php` PSR-7 stream over a PHP stream resource.

```text
__construct(resource $resource)
static fromString(string $content = ''): Shirakaba\Http\Message\Stream
static fromFile(string $filename, string $mode = 'r'): Shirakaba\Http\Message\Stream
__toString(): string
close(): void
detach(): resource|null
getSize(): int|null
tell(): int
eof(): bool
isSeekable(): bool
seek(int $offset, int $whence = 0): void
rewind(): void
isWritable(): bool
write(string $string): int
isReadable(): bool
read(int $length): string
getContents(): string
getMetadata(string|null $key = null): mixed
```

### `Shirakaba\Http\Message\UploadedFile`

class · `http-message/src/UploadedFile.php` PSR-7 uploaded file, backed either by a file path or by a stream.

```text
__construct(Psr\Http\Message\StreamInterface|string $streamOrFile, int|null $size, int $error = 0, string|null $clientFilename = null, string|null $clientMediaType = null, Random\Randomizer $random = Random\Randomizer)
getStream(): Psr\Http\Message\StreamInterface
moveTo(string $targetPath): void
getSize(): int|null
getError(): int
getClientFilename(): string|null
getClientMediaType(): string|null
```

### `Shirakaba\Http\Message\Uri`

class · `http-message/src/Uri.php` Immutable PSR-7 URI.

```text
__construct(string $uri = '')
getScheme(): string
getAuthority(): string
getUserInfo(): string
getHost(): string
getPort(): int|null
getPath(): string
getQuery(): string
getFragment(): string
withScheme(string $scheme): static(Shirakaba\Http\Message\Uri)
withUserInfo(string $user, string|null $password = null): static(Shirakaba\Http\Message\Uri)
withHost(string $host): static(Shirakaba\Http\Message\Uri)
withPort(int|null $port): static(Shirakaba\Http\Message\Uri)
withPath(string $path): static(Shirakaba\Http\Message\Uri)
withQuery(string $query): static(Shirakaba\Http\Message\Uri)
withFragment(string $fragment): static(Shirakaba\Http\Message\Uri)
__toString(): string
```

## shirakaba/json

### `Shirakaba\Json\Json`

class · `json/src/Json.php` A JSON response (design/06-json-and-openapi.md).

```text
__construct(mixed $data, int|null $status = null, array<string, string> $headers = array{})
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static encode(mixed $data): string
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Json\JsonBody`

class · `json/src/JsonBody.php` Maps a JSON request body into a DTO: `#[JsonBody] CreateUser $input` (design/06-json-and-openapi.md).

```text
__construct(int<1, max> $maxBytes = 1048576, int<1, max> $maxDepth = 64, bool $allowUnknownFields = false, int<1, max> $maxMembers = 10000)
plan(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Extraction\ArgumentResolver
describe(Shirakaba\Core\Extraction\HandlerParameter $parameter): Shirakaba\Core\Description\ParameterDescription
static isJsonMediaType(string $contentType): bool
```

### `Shirakaba\Json\JsonBodyFailure`

class · `json/src/JsonBodyFailure.php` A JSON request body was rejected (design/06-json-and-openapi.md).

```text
static fields(int $status, list<array<string, string>> $errors): Shirakaba\Json\JsonBodyFailure
static unsupportedMediaType(): Shirakaba\Json\JsonBodyFailure
static tooLarge(int $maxBytes): Shirakaba\Json\JsonBodyFailure
static tooManyMembers(int $maxMembers): Shirakaba\Json\JsonBodyFailure
static malformed(): Shirakaba\Json\JsonBodyFailure
```

### `Shirakaba\Json\JsonDto`

class · `json/src/JsonDto.php` Lets Json encode a class from its constructor fields, the same fields #[JsonResponse] and #[JsonBody] describe, so the declared type and the body cannot drift (design/06-json-and-openapi.md):

```text
__construct(string|null $name = null)
```

### `Shirakaba\Json\JsonMapper`

class · `json/src/JsonMapper.php` Maps JSON text into a DTO with the same rules as #[JsonBody] (design/06-json-and-openapi.md), outside requests: stored JSON columns, messages, files.

```text
static decode(string $json, class-string<T of object> $class, bool $allowUnknownFields = false, int<1, max> $maxDepth = 64): T of object
```

### `Shirakaba\Json\JsonName`

class · `json/src/JsonName.php` Names a DTO field differently in JSON, in requests and in described responses: `#[JsonName('per_page')] int $perPage`.

```text
__construct(string $name)
```

### `Shirakaba\Json\JsonResponse`

class · `json/src/JsonResponse.php` Declares a JSON response of a handler with its body type (design/06-json-and-openapi.md):

```text
__construct(int $status, class-string $type, bool $list = false, string $description = '')
responseDescription(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Json\JsonUnion`

class · `json/src/JsonUnion.php` Declares a tagged union of #[JsonDto] classes on the type they share, usually an interface (design/06-json-and-openapi.md):

```text
__construct(string $discriminator, array<string, class-string> $members, string|null $name = null)
```

### `Shirakaba\Json\ListOf`

class · `json/src/ListOf.php` Declares the item type of an array field in a DTO: `#[ListOf(Tag::class)] array $tags`.

```text
__construct(string $type)
```

### `Shirakaba\Json\MapOf`

class · `json/src/MapOf.php` Declares an array field of a DTO as a JSON object with arbitrary keys: `#[MapOf('int')] array $reactions` is `{"👍": 2, "🎉": 1}`.

```text
__construct(string $type)
```

### `Shirakaba\Json\Optional`

class · `json/src/Optional.php` A DTO field that may be absent from the request, as distinct from null (design/06-json-and-openapi.md):

```text
__construct(bool $present = false, T|null $value = null)
static of(V $value): Shirakaba\Json\Optional<V>
isPresent(): bool
get(): T
or(D $default): D|T
```

### `Shirakaba\Json\OptionalOf`

class · `json/src/OptionalOf.php` Declares the value type of an Optional DTO field (design/06-json-and-openapi.md).

```text
__construct(string $type, bool $nullable = false)
```

## shirakaba/log

### `Shirakaba\Log\LoggingObserver`

class · `log/src/LoggingObserver.php` Writes what the core reports to a PSR-3 logger (design/05-errors-and-observability.md):

```text
__construct(Psr\Log\LoggerInterface $logger, bool $accessLog = false, (Closure)|null $clock = null)
begin(Shirakaba\Core\Observe\RequestSummary $request): Shirakaba\Core\Observe\Observation
```

### `Shirakaba\Log\StreamLogger`

class · `log/src/StreamLogger.php` A minimal PSR-3 logger writing one JSON object per line, by default to standard error, which container platforms and FrankenPHP collect.

```text
__construct(resource|null $stream = null, string $minimumLevel = 'debug', Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock)
log(mixed $level, string|Stringable $message, array<mixed> $context = array{}): void
```

## shirakaba/mailer

### `Shirakaba\Mailer\Address`

class · `mailer/src/Address.php` A mail address with an optional display name (design/12-mail-and-templates.md).

```text
__construct(string $address, string $name = '')
domain(): string
```

### `Shirakaba\Mailer\Attachment`

class · `mailer/src/Attachment.php` A file attached to a mail.

```text
__construct(string $content, string $filename, string $contentType = 'application/octet…', string|null $contentId = null)
static fromFile(string $path, string|null $filename = null, string $contentType = 'application/octet…', string|null $contentId = null): Shirakaba\Mailer\Attachment
```

### `Shirakaba\Mailer\Email`

class · `mailer/src/Email.php` A mail to send (design/12-mail-and-templates.md): immutable, checked when built, so no field can inject a header.

```text
__construct(Shirakaba\Mailer\Address $from, list<Shirakaba\Mailer\Address> $to, string $subject, string $text, string|null $html = null, list<Shirakaba\Mailer\Address> $cc = array{}, list<Shirakaba\Mailer\Address> $bcc = array{}, list<Shirakaba\Mailer\Address> $replyTo = array{}, list<Shirakaba\Mailer\Attachment> $attachments = array{}, array<string, string> $headers = array{}, string|null $messageId = null)
withMessageId(string $messageId): Shirakaba\Mailer\Email
recipients(): list<Shirakaba\Mailer\Address>
```

### `Shirakaba\Mailer\EmailSent`

class · `mailer/src/EmailSent.php` Reported to observers for every mail a transport tried to send (design/12-mail-and-templates.md and design/05-errors-and-observability.md), without addresses, subject or content: the transport, how many recipients, the size, how long it took and, on failure, the kind of error.

```text
__construct(string $transport, int $recipients, int $size, float $seconds, string|null $error = null)
name(): string
duration(): float
attributes(): array<string, int|string>
```

### `Shirakaba\Mailer\LogMailer`

class · `mailer/src/LogMailer.php` Writes each mail to a PSR-3 logger instead of sending it, for development.

```text
__construct(Psr\Log\LoggerInterface $logger, Shirakaba\Mailer\MimeWriter $writer = Shirakaba\Mailer\MimeWriter)
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\Mailer\MailError`

class · `mailer/src/MailError.php` A mail could not be sent.

```text
__construct(string $message, int|null $smtpCode = null, bool $retryable = false, Throwable|null $previous = null)
```

### `Shirakaba\Mailer\Mailer`

interface · `mailer/src/Mailer.php` Sends mail (design/12-mail-and-templates.md).

```text
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\Mailer\MimeWriter`

class · `mailer/src/MimeWriter.php` Writes an Email as an RFC 5322 message (design/12-mail-and-templates.md): multipart/alternative for text and HTML, multipart/related for inline parts, multipart/mixed for attachments; quoted-printable bodies, base64 attachments, RFC 2047 encoded words for non-ASCII headers, RFC 2231 file names, CRLF line endings and headers folded below 78 characters where possible.

```text
__construct(Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, Random\Randomizer $random = Random\Randomizer)
messageId(Shirakaba\Mailer\Email $email): string
write(Shirakaba\Mailer\Email $email, string|null $messageId = null): string
```

### `Shirakaba\Mailer\NullMailer`

class · `mailer/src/NullMailer.php` Accepts mail and sends nothing, for environments that must not send.

```text
__construct(Shirakaba\Mailer\MimeWriter $writer = Shirakaba\Mailer\MimeWriter)
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\Mailer\ObservedMailer`

class · `mailer/src/ObservedMailer.php` Reports each send to the observers of a request or job as an EmailSent event (design/12-mail-and-templates.md), without addresses or content.

```text
__construct(Shirakaba\Mailer\Mailer $mailer, Shirakaba\Core\Scope\RequestScope $scope, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock)
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\Mailer\SentEmail`

class · `mailer/src/SentEmail.php` What sending a mail produced: its Message-ID (without angle brackets) and the size of the written message in bytes (0 when the mail was only queued).

```text
__construct(string $messageId, int $size = 0)
```

### `Shirakaba\Mailer\SmtpTransport`

class · `mailer/src/SmtpTransport.php` Sends mail to an SMTP server (design/12-mail-and-templates.md), one connection per mail:

```text
__construct(string $host, int $port = 587, string|null $username = null, string|null $password = null, string $tls = 'starttls', float $timeout = 10.0, string|null $heloName = null, Shirakaba\Mailer\MimeWriter $writer = Shirakaba\Mailer\MimeWriter, (Closure)|null $connector = null)
static fromDsn(string $dsn): Shirakaba\Mailer\SmtpTransport
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\Mailer\Smtp\SmtpConnection`

interface · `mailer/src/Smtp/SmtpConnection.php` The byte stream SmtpTransport talks over.

```text
write(string $data): void
readLine(): string
startTls(): void
isEncrypted(): bool
close(): void
```

### `Shirakaba\Mailer\Smtp\SocketConnection`

class · `mailer/src/Smtp/SocketConnection.php` A TCP connection to an SMTP server, with implicit TLS or a later STARTTLS, verified certificates and a timeout on connecting and on every read and write.

```text
__construct(string $host, int $port, bool $implicitTls, float $timeout, array<string, mixed> $ssl = array{})
write(string $data): void
readLine(): string
startTls(): void
isEncrypted(): bool
close(): void
```

### `Shirakaba\Mailer\TemplatedEmail`

class · `mailer/src/TemplatedEmail.php` Builds an Email from three templates (design/12-mail-and-templates.md): `<name>.subject.txt`, `<name>.txt` and an optional `<name>.html`, each looked up in the recipient's locale first.

```text
__construct(Shirakaba\Template\Templates $templates, Shirakaba\Mailer\Address $from)
email(string $name, object $data, list<Shirakaba\Mailer\Address> $to, string|null $locale = null, array<string, string> $headers = array{}): Shirakaba\Mailer\Email
```

### `Shirakaba\Mailer\Testing\RecordingMailer`

class · `mailer/src/Testing/RecordingMailer.php` Keeps sent mail for assertions instead of sending it:

```text
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
sent(): list<Shirakaba\Mailer\Email>
sentTo(string $address): Shirakaba\Mailer\Email
static links(string $body): list<string>
clear(): void
```

## shirakaba/mailer-queue

### `Shirakaba\MailerQueue\MailJobs`

class · `mailer-queue/src/MailJobs.php` Registers the handler of SendEmail jobs (design/12-mail-and-templates.md):

```text
static register(Shirakaba\Queue\Jobs $jobs, Shirakaba\Mailer\Mailer $mailer, string $name = 'mail.send'): void
```

### `Shirakaba\MailerQueue\QueuedAddress`

class · `mailer-queue/src/QueuedAddress.php` An Address as it travels in a SendEmail job.

```text
__construct(string $address, string $name = '')
static of(Shirakaba\Mailer\Address $address): Shirakaba\MailerQueue\QueuedAddress
toAddress(): Shirakaba\Mailer\Address
```

### `Shirakaba\MailerQueue\QueuedAttachment`

class · `mailer-queue/src/QueuedAttachment.php` An Attachment as it travels in a SendEmail job, its content in base64.

```text
__construct(string $base64, string $filename, string $contentType, string|null $contentId = null)
static of(Shirakaba\Mailer\Attachment $attachment): Shirakaba\MailerQueue\QueuedAttachment
toAttachment(): Shirakaba\Mailer\Attachment
```

### `Shirakaba\MailerQueue\QueuedMailer`

class · `mailer-queue/src/QueuedMailer.php` A Mailer that queues each mail as a SendEmail job in the caller's transaction (design/12-mail-and-templates.md), so the mail leaves only once the data it describes is committed, and is retried when the server answers with a temporary error.

```text
__construct(Shirakaba\Queue\Jobs $jobs, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options = Shirakaba\Queue\PushOptions, int $maxAttachmentBytes = 2000000, Shirakaba\Mailer\MimeWriter $writer = Shirakaba\Mailer\MimeWriter)
send(Shirakaba\Mailer\Email $email): Shirakaba\Mailer\SentEmail
```

### `Shirakaba\MailerQueue\SendEmail`

class · `mailer-queue/src/SendEmail.php` The job QueuedMailer pushes: the whole Email as JSON, with the Message-ID fixed when it was queued so a retry can be recognised as the same mail (design/12-mail-and-templates.md).

```text
__construct(string $messageId, Shirakaba\MailerQueue\QueuedAddress $from, list<Shirakaba\MailerQueue\QueuedAddress> $to, string $subject, string $text, string|null $html = null, list<Shirakaba\MailerQueue\QueuedAddress> $cc = array{}, list<Shirakaba\MailerQueue\QueuedAddress> $bcc = array{}, list<Shirakaba\MailerQueue\QueuedAddress> $replyTo = array{}, list<Shirakaba\MailerQueue\QueuedAttachment> $attachments = array{}, array<string> $headers = array{})
static of(Shirakaba\Mailer\Email $email, string $messageId): Shirakaba\MailerQueue\SendEmail
toEmail(): Shirakaba\Mailer\Email
```

## shirakaba/migrations

### `Shirakaba\Migrations\Blueprint`

class · `migrations/src/Blueprint.php` The columns, keys and indexes of a table being created or altered.

```text
__construct(string $table)
id(string $name = 'id'): Shirakaba\Migrations\Column
integer(string $name): Shirakaba\Migrations\Column
bigInteger(string $name): Shirakaba\Migrations\Column
string(string $name, int<1, max> $length = 255): Shirakaba\Migrations\Column
text(string $name): Shirakaba\Migrations\Column
boolean(string $name): Shirakaba\Migrations\Column
decimal(string $name, int<1, max> $precision = 10, int<0, max> $scale = 2): Shirakaba\Migrations\Column
float(string $name): Shirakaba\Migrations\Column
instant(string $name): Shirakaba\Migrations\Column
date(string $name): Shirakaba\Migrations\Column
json(string $name): Shirakaba\Migrations\Column
binary(string $name): Shirakaba\Migrations\Column
uuid(string $name): Shirakaba\Migrations\Column
custom(string $name, array<string, string> $types): Shirakaba\Migrations\Column
primary(list<string> $columns): void
index(list<string> $columns, string|null $name = null): Shirakaba\Migrations\Index
unique(list<string> $columns, string|null $name = null): Shirakaba\Migrations\Index
expressionIndex(string $name, string $expression, bool $unique = false): Shirakaba\Migrations\Index
foreign(string $column, string|null $name = null): Shirakaba\Migrations\ForeignKey
dropColumn(string $name): void
renameColumn(string $from, string $to): void
dropIndex(string $name): void
```

### `Shirakaba\Migrations\Column`

class · `migrations/src/Column.php` A column being defined in a Blueprint.

```text
__construct(string $name, array<string, string> $types, bool $primaryKey = false)
nullable(): Shirakaba\Migrations\Column
default(bool|float|int|string|null $value): Shirakaba\Migrations\Column
defaultSql(string $sql): Shirakaba\Migrations\Column
collation(array<string, string> $collations): Shirakaba\Migrations\Column
bytewise(): Shirakaba\Migrations\Column
unique(): Shirakaba\Migrations\Column
isUnique(): bool
isNullable(): bool
hasDefault(): bool
```

### `Shirakaba\Migrations\ForeignKey`

class · `migrations/src/ForeignKey.php` A foreign key being defined.

```text
__construct(string $localColumn, string $name)
references(string $table, string $column = 'id'): Shirakaba\Migrations\ForeignKey
onDelete(string $action): Shirakaba\Migrations\ForeignKey
onUpdate(string $action): Shirakaba\Migrations\ForeignKey
```

### `Shirakaba\Migrations\Index`

class · `migrations/src/Index.php` An index being defined: on columns or on an expression, with an index method, an operator class and, on PostgreSQL, a statistics target for an expression.

```text
__construct(string $name, bool $unique, list<string> $columns, string|null $expression = null)
using(string $method): Shirakaba\Migrations\Index
operatorClass(string $class): Shirakaba\Migrations\Index
statistics(int $target): Shirakaba\Migrations\Index
```

### `Shirakaba\Migrations\Linter`

class · `migrations/src/Linter.php` Reports risky changes in migrations before they run:

```text
__construct(Shirakaba\Database\Dialect\Dialect $dialect)
lint(array<string, Shirakaba\Migrations\Migration> $migrations): array<string, list<string>>
```

### `Shirakaba\Migrations\Migration`

interface · `migrations/src/Migration.php` One versioned schema change.

```text
up(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\Migrations\Migrations`

class · `migrations/src/Migrations.php` An application's migrations, listed in order, with the database they apply to.

```text
__construct(Shirakaba\Database\Database $database, array<string, Shirakaba\Migrations\Migration> $migrations, list<class-string> $entities = array{})
```

### `Shirakaba\Migrations\Migrator`

class · `migrations/src/Migrator.php` Applies and rolls back migrations on one connection.

```text
__construct(Shirakaba\Database\Connection $connection, array<string, Shirakaba\Migrations\Migration> $migrations, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock)
static for(Shirakaba\Migrations\Migrations $migrations): Shirakaba\Migrations\Migrator
status(): array<string, bool>
migrate(bool $dryRun = false): array<string, list<string>>
rollback(int<1, max> $steps = 1, bool $dryRun = false): array<string, list<string>>
```

### `Shirakaba\Migrations\Operation`

class · `migrations/src/Operation.php` One change a migration makes, as recorded by Schema for linting.

```text
__construct(string $kind, string $table, string $subject = '')
```

### `Shirakaba\Migrations\Reversible`

interface · `migrations/src/Reversible.php` A migration that rollback can undo.

```text
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\Migrations\Schema`

class · `migrations/src/Schema.php` Collects the statements of a migration for one dialect.

```text
__construct(Shirakaba\Database\Dialect\Dialect $dialect)
create(string $table, Closure $define): void
alter(string $table, Closure $define): void
drop(string $table): void
dropIfExists(string $table): void
rename(string $from, string $to): void
extension(string $name): void
sql(string $statement): void
operations(): list<Shirakaba\Migrations\Operation>
statements(): list<string>
```

## shirakaba/openapi

### `Shirakaba\OpenApi\Document`

class · `openapi/src/Document.php` A generated OpenAPI document and the warnings produced while building it.

```text
__construct(array<string, mixed> $content, list<string> $warnings)
toJson(): string
```

### `Shirakaba\OpenApi\Generator`

class · `openapi/src/Generator.php` Builds an OpenAPI 3.1 document from an application description (design/06-json-and-openapi.md).

```text
__construct(Shirakaba\OpenApi\Info $info, array<string, Shirakaba\OpenApi\Operation> $operations = array{}, list<string> $servers = array{}, list<Shirakaba\Core\Description\EventChannelDescription> $eventChannels = array{})
generate(Shirakaba\Core\Description\ApplicationDescription $application): Shirakaba\OpenApi\Document
```

### `Shirakaba\OpenApi\Info`

class · `openapi/src/Info.php` The document's "info" object.

```text
__construct(string $title, string $version, string $description = '')
```

### `Shirakaba\OpenApi\OpenApiCommand`

class · `openapi/src/OpenApiCommand.php` Registers a command writing the application's OpenAPI document (design/06-json-and-openapi.md and design/10-background-work.md):

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $app, Closure $generator, string $name = 'openapi'): void
static write(Shirakaba\Core\AppBuilder $app, Shirakaba\OpenApi\Generator $generator, string|null $file, bool $strict, Shirakaba\Console\Output $output): int
```

### `Shirakaba\OpenApi\Operation`

class · `openapi/src/Operation.php` Documentation that code cannot express, attached to a route by its name (design/06-json-and-openapi.md).

```text
__construct(string $summary = '', string $description = '', list<string> $tags = array{}, bool $deprecated = false)
```

### `Shirakaba\OpenApi\ServeDocument`

class · `openapi/src/ServeDocument.php` Optional middleware that serves a document generated ahead of time (design/06-json-and-openapi.md):

```text
__construct(string $file, string $path = '/openapi.json', Psr\Http\Message\ResponseFactoryInterface|null $responses = null, Psr\Http\Message\StreamFactoryInterface|null $streams = null)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

## shirakaba/opentelemetry

### `Shirakaba\OpenTelemetry\TracingObserver`

class · `opentelemetry/src/TracingObserver.php` One server span per request, following the OpenTelemetry HTTP semantic conventions (design/05-errors-and-observability.md):

```text
__construct(OpenTelemetry\API\Trace\TracerInterface $tracer, OpenTelemetry\Context\Propagation\TextMapPropagatorInterface|null $propagator = null)
begin(Shirakaba\Core\Observe\RequestSummary $request): Shirakaba\Core\Observe\Observation
```

## shirakaba/orm

### `Shirakaba\Orm\Attribute\BelongsTo`

class · `orm/src/Attribute/BelongsTo.php` This entity references one $entity through $foreignKey (a property of this entity).

```text
__construct(string $name, class-string $entity, string $foreignKey)
```

### `Shirakaba\Orm\Attribute\Column`

class · `orm/src/Attribute/Column.php` Overrides the column name (default: the snake_case parameter name) or converts the value with a ColumnType.

```text
__construct(string|null $name = null, class-string<Shirakaba\Orm\ColumnType>|null $type = null)
```

### `Shirakaba\Orm\Attribute\Computed`

class · `orm/src/Attribute/Computed.php` Marks a projection parameter whose value the application computes instead of reading it from the entity, such as counts from a separate query.

### `Shirakaba\Orm\Attribute\CreatedAt`

class · `orm/src/Attribute/CreatedAt.php` Set from the clock when the entity is inserted.

### `Shirakaba\Orm\Attribute\DefaultScope`

class · `orm/src/Attribute/DefaultScope.php` A scope applied to every query of the entity unless the query calls withoutScope().

```text
__construct(class-string<Shirakaba\Orm\Scope> $scope)
```

### `Shirakaba\Orm\Attribute\Embedded`

class · `orm/src/Attribute/Embedded.php` Stores a value object across several columns, named with a prefix ("address_" by default for $address).

```text
__construct(string|null $prefix = null)
```

### `Shirakaba\Orm\Attribute\From`

class · `orm/src/Attribute/From.php` Fills a projection parameter from an entity property, relation or count of another name : `#[From('notifier')] UserView $user` receives the relation requested with with('notifier'), and `#[From('commentsCount')] int $comments` the withCount('comments') count.

```text
__construct(string $name)
```

### `Shirakaba\Orm\Attribute\Generated`

class · `orm/src/Attribute/Generated.php` The database generates the value (auto-increment, identity or a column default).

### `Shirakaba\Orm\Attribute\HasMany`

class · `orm/src/Attribute/HasMany.php` Many $entity reference this entity through $foreignKey (a property of $entity).

```text
__construct(string $name, class-string $entity, string $foreignKey, string|null $orderBy = null)
```

### `Shirakaba\Orm\Attribute\HasOne`

class · `orm/src/Attribute/HasOne.php` One $entity references this entity through $foreignKey (a property of $entity).

```text
__construct(string $name, class-string $entity, string $foreignKey)
```

### `Shirakaba\Orm\Attribute\Id`

class · `orm/src/Attribute/Id.php` Marks a constructor parameter as (part of) the primary key.

### `Shirakaba\Orm\Attribute\Items`

class · `orm/src/Attribute/Items.php` Declares the item class of a list property in a projection, when the items are projections themselves: `#[Items(CommentView::class)] public array $comments`.

```text
__construct(class-string $class)
```

### `Shirakaba\Orm\Attribute\Json`

class · `orm/src/Attribute/Json.php` Stores an array, or a DTO mapped like a #[JsonBody] (shirakaba/json), as JSON text.

### `Shirakaba\Orm\Attribute\ManyToMany`

class · `orm/src/Attribute/ManyToMany.php` Links this entity to many $entity through a join table with two key columns.

```text
__construct(string $name, class-string $entity, string $through, string $localKey, string $foreignKey, string|null $orderBy = null)
```

### `Shirakaba\Orm\Attribute\RequiredScope`

class · `orm/src/Attribute/RequiredScope.php` A scope every query of the entity must receive with scoped(), or switch off by name with withoutScope().

```text
__construct(class-string<Shirakaba\Orm\Scope> $scope)
```

### `Shirakaba\Orm\Attribute\SoftDelete`

class · `orm/src/Attribute/SoftDelete.php` Entities::delete() sets $property (a nullable DateTimeImmutable) instead of deleting the row, and queries skip such rows through the NotDeleted scope.

```text
__construct(string $property = 'deletedAt')
```

### `Shirakaba\Orm\Attribute\Table`

class · `orm/src/Attribute/Table.php` Marks a class as an entity stored in a table (design/08-database.md).

```text
__construct(string $name, string|null $label = null)
```

### `Shirakaba\Orm\Attribute\UpdatedAt`

class · `orm/src/Attribute/UpdatedAt.php` Set from the clock when the entity is inserted or updated.

### `Shirakaba\Orm\Attribute\Version`

class · `orm/src/Attribute/Version.php` An integer incremented by every update(); an update of a stale entity fails with StaleEntity (optimistic locking).

### `Shirakaba\Orm\ColumnType`

interface · `orm/src/ColumnType.php` Converts a property to and from its column, for types the ORM does not know: `#[Column(type: MoneyType::class)] public Money $price`.

```text
toDatabase(mixed $value): bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null
fromDatabase(mixed $value): mixed
```

### `Shirakaba\Orm\Entities`

class · `orm/src/Entities.php` Reads and explicit writes of entities (design/08-database.md).

```text
static query(class-string<T of object> $class): Shirakaba\Orm\EntityQuery<T of object>
static find(class-string<T of object> $class, mixed $id, Shirakaba\Database\Reader $db, list<Shirakaba\Orm\Scope> $scopes = array{}): (T of object)|null
static get(class-string<T of object> $class, mixed $id, Shirakaba\Database\Reader $db, list<Shirakaba\Orm\Scope> $scopes = array{}): T of object
static insert(T of object $entity, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, list<Shirakaba\Orm\Scope> $scopes = array{}): T of object
static insertAll(list<object> $entities, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, int $chunk = 500, list<Shirakaba\Orm\Scope> $scopes = array{}): int
static update(T of object $entity, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, list<Shirakaba\Orm\Scope> $scopes = array{}): T of object
static patch(class-string $class, mixed $id, array<string, mixed> $changes, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, list<Shirakaba\Orm\Scope> $scopes = array{}): int
static delete(object $entity, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, list<Shirakaba\Orm\Scope> $scopes = array{}): bool
static restore(object $entity, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, list<Shirakaba\Orm\Scope> $scopes = array{}): bool
static forceDelete(object $entity, Shirakaba\Database\Writer $db, list<Shirakaba\Orm\Scope> $scopes = array{}): bool
static upsert(object $entity, list<string> $conflict, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): void
static change(T of object $entity, array<string, mixed> $changes): T of object
static project(object $entity, class-string<P of object> $projection, array<string, mixed> $computed = array{}): P of object
static load(list<object> $entities, string $relation, Shirakaba\Database\Reader $db, list<Shirakaba\Orm\Scope> $scopes = array{}): list<mixed>
static check(list<class-string> $classes): void
```

### `Shirakaba\Orm\EntityNotFound`

class · `orm/src/EntityNotFound.php` Entities::get() found no row.

```text
static of(string|null $label): Shirakaba\Orm\EntityNotFound
```

### `Shirakaba\Orm\EntityQuery`

class · `orm/src/EntityQuery.php` An immutable query for one entity class, named by properties rather than columns (design/08-database.md).

```text
static of(class-string<C of object> $class): Shirakaba\Orm\EntityQuery<C of object>
where(string $property, string $operator, mixed $value): Shirakaba\Orm\EntityQuery<T of object>
whereIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\EntityQuery<T of object>
whereNotIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\EntityQuery<T of object>
whereNull(string $property): Shirakaba\Orm\EntityQuery<T of object>
whereNotNull(string $property): Shirakaba\Orm\EntityQuery<T of object>
whereBetween(string $property, mixed $low, mixed $high): Shirakaba\Orm\EntityQuery<T of object>
whereGroup(Closure $group): Shirakaba\Orm\EntityQuery<T of object>
whereColumns(Closure $conditions): Shirakaba\Orm\EntityQuery<T of object>
whereRaw(Shirakaba\Query\Sql $condition): Shirakaba\Orm\EntityQuery<T of object>
whereHas(string $relation, (Closure)|null $constraint = null): Shirakaba\Orm\EntityQuery<T of object>
whereDoesntHave(string $relation, (Closure)|null $constraint = null): Shirakaba\Orm\EntityQuery<T of object>
orderBy(string $property, string $direction = 'asc'): Shirakaba\Orm\EntityQuery<T of object>
limit(int<0, max> $limit): Shirakaba\Orm\EntityQuery<T of object>
offset(int<0, max> $offset): Shirakaba\Orm\EntityQuery<T of object>
after(array<string, mixed> $values): Shirakaba\Orm\EntityQuery<T of object>
forUpdate(): Shirakaba\Orm\EntityQuery<T of object>
with(string ...$relations): Shirakaba\Orm\EntityQuery<T of object>
withWhere(string $path, Closure $constraint): Shirakaba\Orm\EntityQuery<T of object>
withCount(string ...$relations): Shirakaba\Orm\EntityQuery<T of object>
scoped(Shirakaba\Orm\Scope ...$scopes): Shirakaba\Orm\EntityQuery<T of object>
withoutScope(class-string<Shirakaba\Orm\Scope> ...$scopes): Shirakaba\Orm\EntityQuery<T of object>
entityClass(): class-string<T of object>
fetchAll(Shirakaba\Database\Reader $db): list<T of object>
fetchOne(Shirakaba\Database\Reader $db): (T of object)|null
projectAll(class-string<P of object> $projection, Shirakaba\Database\Reader $db, (Closure)|null $computed = null): list<P of object>
count(Shirakaba\Database\Reader $db): int
exists(Shirakaba\Database\Reader $db): bool
updateAll(array<string, mixed> $changes, Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): int
deleteAll(Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): int
forceDeleteAll(Shirakaba\Database\Writer $db): int
select(): Shirakaba\Query\Select
```

### `Shirakaba\Orm\MappingError`

class · `orm/src/MappingError.php` An entity, relation or projection is declared wrongly; a programming error, raised when the mapping is planned.

### `Shirakaba\Orm\NotDeleted`

class · `orm/src/NotDeleted.php` The default scope of #[SoftDelete] entities: rows whose deletion time is NULL.

```text
apply(Shirakaba\Orm\EntityQuery<T of object> $query): Shirakaba\Orm\EntityQuery<T of object>
```

### `Shirakaba\Orm\PropertyConditions`

class · `orm/src/PropertyConditions.php` A group of conditions on entity properties, combined with AND and OR, for EntityQuery::whereGroup().

```text
where(string $property, string $operator, mixed $value): Shirakaba\Orm\PropertyConditions<T of object>
orWhere(string $property, string $operator, mixed $value): Shirakaba\Orm\PropertyConditions<T of object>
whereIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\PropertyConditions<T of object>
orWhereIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\PropertyConditions<T of object>
whereNotIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\PropertyConditions<T of object>
orWhereNotIn(string $property, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Orm\PropertyConditions<T of object>
whereNull(string $property): Shirakaba\Orm\PropertyConditions<T of object>
orWhereNull(string $property): Shirakaba\Orm\PropertyConditions<T of object>
whereNotNull(string $property): Shirakaba\Orm\PropertyConditions<T of object>
whereGroup(Closure $group): Shirakaba\Orm\PropertyConditions<T of object>
orWhereGroup(Closure $group): Shirakaba\Orm\PropertyConditions<T of object>
```

### `Shirakaba\Orm\SchemaCheck`

class · `orm/src/SchemaCheck.php` Compares entity mappings with the live schema, for a CI step after migrations:

```text
static entities(list<class-string> $classes, Shirakaba\Database\Reader $db): list<string>
```

### `Shirakaba\Orm\SchemaDiff`

class · `orm/src/SchemaDiff.php` Writes a migration for the difference between entity mappings and the live schema : missing tables (with their foreign keys and many-to-many join tables) and missing columns.

```text
static migration(list<class-string> $entities, string $className, Shirakaba\Database\Reader $db, string $namespace = ''): string|null
```

### `Shirakaba\Orm\Scope`

interface · `orm/src/Scope.php` A filter that applies to every query of an entity, such as "not deleted" or "belongs to tenant 5".

```text
apply(Shirakaba\Orm\EntityQuery<T of object> $query): Shirakaba\Orm\EntityQuery<T of object>
```

### `Shirakaba\Orm\ScopeMissing`

class · `orm/src/ScopeMissing.php` A query of an entity with a #[RequiredScope] neither passed the scope nor switched it off; a programming error, raised before anything is read.

```text
static of(string $entity, string $scope): Shirakaba\Orm\ScopeMissing
static onInsert(string $entity, string $scope): Shirakaba\Orm\ScopeMissing
```

### `Shirakaba\Orm\ScopeOnInsert`

interface · `orm/src/ScopeOnInsert.php` A Scope that can also tell whether an entity belongs inside it on insert, update or patch, so a write cannot forge the tenant:

```text
admits(object $entity): bool
```

### `Shirakaba\Orm\ScopeViolation`

class · `orm/src/ScopeViolation.php` An entity lies outside a scope supplied for the write, such as a card carrying another organization's id.

```text
static of(string $entity, string $scope): Shirakaba\Orm\ScopeViolation
```

### `Shirakaba\Orm\StaleEntity`

class · `orm/src/StaleEntity.php` An update or delete of a #[Version]ed entity found the row changed (or gone) since it was read.

```text
static of(string|null $label): Shirakaba\Orm\StaleEntity
```

## shirakaba/orm-bridge

### `Shirakaba\OrmBridge\EntityCommands`

class · `orm-bridge/src/EntityCommands.php` Registers `entities`, `entities:show` and `entities:check`, so people and coding agents can read how entities map to tables without reading attributes:

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $entities, (Closure)|null $reader = null, string $prefix = ''): void
```

### `Shirakaba\OrmBridge\EntityFailures`

class · `orm-bridge/src/EntityFailures.php` Answers the ORM's errors for HTTP clients (design/08-database.md): EntityNotFound becomes a 404 and StaleEntity a 409, with the ORM's message as the detail.

```text
translate(Throwable $error): Shirakaba\Core\Http\HttpFailure|null
```

### `Shirakaba\OrmBridge\MigrationCommands`

class · `orm-bridge/src/MigrationCommands.php` Registers the migration commands in a console (design/10-background-work.md), for `shirakaba-migrate` and for an application's own console:

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $migrations, string $prefix = '', Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): void
```

## shirakaba/phpstan

### `Shirakaba\PHPStan\AuthorizePermitRule`

class · `phpstan/src/AuthorizePermitRule.php` Reports an #[Authorize(SomePolicy::class)] Permit parameter whose declared type names another policy, or none (design/09-security.md).

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflectionProvider)
getNodeType(): class-string<PhpParser\Node\FunctionLike>
processNode(PhpParser\Node\FunctionLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\AuthorizedValueCollector`

class · `phpstan/src/AuthorizedValueCollector.php` Collects the variables that hold a resource some policy allowed, for GuardedFieldRule: parameters with #[Authorize(Policy::class)], and variables assigned the resource of a Permit (`$order = $permit->resource`).

```text
getNodeType(): class-string<PhpParser\Node>
processNode(PhpParser\Node $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<array<int, int|list<string>|string>>|null
static resourcePolicies(PhpParser\Node\Expr $expression, PHPStan\Analyser\Scope $scope): list<string>|null
static policies(PHPStan\Type\Type $type): list<string>|null
```

### `Shirakaba\PHPStan\BypassedAbstractionRule`

class · `phpstan/src/BypassedAbstractionRule.php` Reports PHP APIs that bypass what the framework provides for them, in application code (design/13-static-analysis-and-agents.md): the environment, superglobals, PHP sessions, header() and exit, curl and mail(), and PDO built by hand.

```text
__construct(list<string> $applicationPaths = array{}, list<string> $wiringPaths = array{}, list<string> $allowedApis = array{})
getNodeType(): class-string<PhpParser\Node>
processNode(PhpParser\Node $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\CallCollector`

class · `phpstan/src/CallCollector.php` Collects calls whose target is known without types, for TenantTableRule, which follows them to find where a query's parent row was checked: `self::`, `static::` and `Class::` methods, `$this->` methods and functions.

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflection)
getNodeType(): class-string<PhpParser\Node\Expr\CallLike>
processNode(PhpParser\Node\Expr\CallLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<int|string>|null
```

### `Shirakaba\PHPStan\EffectInTransactionRule`

class · `phpstan/src/EffectInTransactionRule.php` Reports network calls made inside a database transaction (design/08-database.md): a rollback cannot take back a mail or an HTTP request, and the transaction holds its locks while it waits.

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflectionProvider)
getNodeType(): class-string<PhpParser\Node\Expr\CallLike>
processNode(PhpParser\Node\Expr\CallLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\EntityQueryRule`

class · `phpstan/src/EntityQueryRule.php` Checks ORM queries against entity mappings: property and relation names in EntityQuery calls and Entities::patch(), the types of compared and patched values, and projections against the relations requested in the same call chain (or, for Entities::project(), against the entity alone).

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflection)
getNodeType(): class-string<PhpParser\Node\Expr>
processNode(PhpParser\Node\Expr $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\EntityTableCollector`

class · `phpstan/src/EntityTableCollector.php` Collects the tables of entities, for ScopedTableAccessRule and TenantTableRule: the table, the entity class, the classes of its #[RequiredScope]s (none for an entity without one) and the line of the class.

```text
getNodeType(): class-string<PHPStan\Node\InClassNode>
processNode(PHPStan\Node\InClassNode $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<int|list<string>|string>|null
```

### `Shirakaba\PHPStan\FunctionCollector`

class · `phpstan/src/FunctionCollector.php` Collects the lines of functions, methods and closures, for TenantTableRule, which attributes a query to the innermost one around it: the first and last line, and the name of a function or method (`class::method`, in lower case) or null for a closure.

```text
getNodeType(): class-string<PhpParser\Node\FunctionLike>
processNode(PhpParser\Node\FunctionLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): array<int, int|string|null>
```

### `Shirakaba\PHPStan\GuardCollector`

class · `phpstan/src/GuardCollector.php` Collects the fields policies guard with #[Guards], for GuardedFieldRule: the policy, the classes its find() returns and the fields.

```text
getNodeType(): class-string<PHPStan\Node\InClassNode>
processNode(PHPStan\Node\InClassNode $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<list<string>|string>|null
```

### `Shirakaba\PHPStan\GuardedChangeCollector`

class · `phpstan/src/GuardedChangeCollector.php` Collects the fields `Entities::change()` and `Entities::patch()` set, for GuardedFieldRule: the line, the entity classes, the fields (constant keys of the changes), and what proves a policy allowed it: for change(), the variable the entity is read from or the policies of the Permit whose resource it is; for patch(), the policies of the permits in scope.

```text
getNodeType(): class-string<PhpParser\Node\Expr\StaticCall>
processNode(PhpParser\Node\Expr\StaticCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<int|list<string>|string|null>|null
```

### `Shirakaba\PHPStan\GuardedFieldRule`

class · `phpstan/src/GuardedFieldRule.php` Reports changes to fields a policy guards made on a resource that did not come through that policy (design/09-security.md).

```text
getNodeType(): class-string<PHPStan\Node\CollectedDataNode>
processNode(PHPStan\Node\CollectedDataNode $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\NoAmbientClockRule`

class · `phpstan/src/NoAmbientClockRule.php` Reports reads of the wall clock outside a PSR-20 clock: time(), microtime(), date() and friends without a timestamp, and DateTime objects for "now".

```text
__construct(list<string> $patterns = array{})
getNodeType(): class-string<PhpParser\Node>
processNode(PhpParser\Node $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\NoAmbientRandomnessRule`

class · `phpstan/src/NoAmbientRandomnessRule.php`

```text
__construct(Shirakaba\PHPStan\PackageSource $source)
getNodeType(): class-string<PhpParser\Node\Expr\FuncCall>
processNode(PhpParser\Node\Expr\FuncCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\NoSharedMutableStateRule`

class · `phpstan/src/NoSharedMutableStateRule.php` Forbids state that outlives a request in a long-running process (design/03-runtimes-and-scopes.md): static properties, `global` and function-level `static` variables.

```text
__construct(Shirakaba\PHPStan\PackageSource $source)
getNodeType(): class-string<PhpParser\Node>
processNode(PhpParser\Node $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\NoStateInAppScopedObjectRule`

class · `phpstan/src/NoStateInAppScopedObjectRule.php` Objects that live for the whole application (middleware, handlers, extractors and resolvers) must not write to their own properties after construction: under a worker runtime the next request, or a concurrent one, would see the value (design/03-runtimes-and-scopes.md).

```text
__construct(Shirakaba\PHPStan\PackageSource $source, list<class-string> $appScopedTypes = array{'Psr\\Http\\Server…', 'Psr\\Http\\Server…', 'Shirakaba\\Core…', 'Shirakaba\\Core…'})
getNodeType(): class-string<PhpParser\Node\Expr>
processNode(PhpParser\Node\Expr $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\PackageSource`

class · `phpstan/src/PackageSource.php` Which files the long-running safety rules check, configured with `parameters.shirakaba.longRunningPaths` (regular expressions; empty for every file).

```text
__construct(list<string> $patterns = array{})
contains(PHPStan\Analyser\Scope $scope): bool
```

### `Shirakaba\PHPStan\PermitArgumentRule`

class · `phpstan/src/PermitArgumentRule.php` Reports a Permit whose policy is unknown passed to a parameter that requires the permit of one policy (design/09-security.md).

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflectionProvider)
getNodeType(): class-string<PhpParser\Node\Expr\CallLike>
processNode(PhpParser\Node\Expr\CallLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\PublicApiNamingRule`

class · `phpstan/src/PublicApiNamingRule.php`

```text
getNodeType(): class-string<PhpParser\Node\Stmt\ClassMethod>
processNode(PhpParser\Node\Stmt\ClassMethod $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\QueryInLoopRule`

class · `phpstan/src/QueryInLoopRule.php` Reports database calls inside loops, the shape of an N+1 query: a call on a Reader or Writer, or any call that receives one, in the body of a loop.

```text
__construct(bool $enabled = false)
getNodeType(): class-string<PhpParser\Node\Stmt>
processNode(PhpParser\Node\Stmt $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\RequiredScopeRule`

class · `phpstan/src/RequiredScopeRule.php` Reports ORM calls on an entity with a #[RequiredScope] that cannot have the scope, so a forgotten tenant fails in analysis instead of on the code path that runs:

```text
getNodeType(): class-string<PhpParser\Node\Expr>
processNode(PhpParser\Node\Expr $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\RevealedSecretRule`

class · `phpstan/src/RevealedSecretRule.php` Reports a Secret's reveal() whose value goes straight into a response, an exception message, a log entry or the output (design/09-security.md).

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflectionProvider)
getNodeType(): class-string<PhpParser\Node>
processNode(PhpParser\Node $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\SafeMethodHandlerRule`

class · `phpstan/src/SafeMethodHandlerRule.php` Handlers registered for safe methods (GET, HEAD) must not take a database Writer, nor a class whose constructor takes one (design/13-static-analysis-and-agents.md and design/08-database.md).

```text
getNodeType(): class-string<PhpParser\Node\Expr\MethodCall>
processNode(PhpParser\Node\Expr\MethodCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\ScopedTableAccessRule`

class · `phpstan/src/ScopedTableAccessRule.php` Reports SQL text and query builder calls that reach the table of an entity with a #[RequiredScope] (design/08-database.md).

```text
getNodeType(): class-string<PHPStan\Node\CollectedDataNode>
processNode(PHPStan\Node\CollectedDataNode $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\SelectResultTypeExtension`

class · `phpstan/src/SelectResultTypeExtension.php` Types the rows of `Select::fetchAll()` and `fetchOne()` as array shapes when the query is built in one chain from `Select::from()` with literal column names:

```text
getClass(): class-string
isMethodSupported(PHPStan\Reflection\MethodReflection $methodReflection): bool
getTypeFromMethodCall(PHPStan\Reflection\MethodReflection $methodReflection, PhpParser\Node\Expr\MethodCall $methodCall, PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): PHPStan\Type\Type|null
```

### `Shirakaba\PHPStan\TableAccessCollector`

class · `phpstan/src/TableAccessCollector.php` Collects the tables that code reaches without the ORM, for ScopedTableAccessRule and TenantTableRule: SQL text given to a Reader or Writer, and tables given to the query builder.

```text
__construct(list<string> $unscopedPaths = array{})
getNodeType(): class-string<PhpParser\Node\Expr\CallLike>
processNode(PhpParser\Node\Expr\CallLike $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<int|list<string>|string|null>|null
static tablesIn(string $sql): list<string>
static filteredTablesIn(string $sql): list<string>
static compares(string $sql, list<string> $columns): bool
```

### `Shirakaba\PHPStan\TenantConditionCollector`

class · `phpstan/src/TenantConditionCollector.php` Collects where() and whereIn() calls on a constant column, for TenantTableRule: the query builder call their chain starts from, which TableAccessCollector records with the table, and the column without its table.

```text
getNodeType(): class-string<PhpParser\Node\Expr\MethodCall>
processNode(PhpParser\Node\Expr\MethodCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<string>|null
static root(PhpParser\Node\Expr $call, PHPStan\Analyser\Scope $scope): string|null
```

### `Shirakaba\PHPStan\TenantTableCollector`

class · `phpstan/src/TenantTableCollector.php` Collects, for TenantTableRule, the tables that have a column of `shirakaba.tenantColumns` and the foreign keys of every table, from the schema the analysed code defines: migrations (`$schema->create('projects', fn (Blueprint $table) => $table->integer('organisation'))`, or alter(), with `$table->foreign('project')->references('projects')`) and SQL text that creates a table or adds a column (`project INTEGER REFERENCES projects(id)`, `FOREIGN KEY (project) REFERENCES projects`).

```text
__construct(list<string> $tenantColumns = array{})
getNodeType(): class-string<PhpParser\Node\Expr\MethodCall>
processNode(PhpParser\Node\Expr\MethodCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\Scope $scope): list<list<list<string>|string>|string>|null
definedIn(string $sql): list<list<list<string>|string>|string>|null
```

### `Shirakaba\PHPStan\TenantTableRule`

class · `phpstan/src/TenantTableRule.php` Reports tenant tables reached without a tenant condition (design/08-database.md).

```text
getNodeType(): class-string<PHPStan\Node\CollectedDataNode>
processNode(PHPStan\Node\CollectedDataNode $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

### `Shirakaba\PHPStan\WithoutRequiredScopeRule`

class · `phpstan/src/WithoutRequiredScopeRule.php` Reports withoutScope() switching off a #[RequiredScope] outside `shirakaba.unscopedPaths` (design/08-database.md).

```text
__construct(PHPStan\Reflection\ReflectionProvider $reflectionProvider, list<string> $unscopedPaths = array{})
getNodeType(): class-string<PhpParser\Node\Expr\MethodCall>
processNode(PhpParser\Node\Expr\MethodCall $node, PHPStan\Analyser\CollectedDataEmitter&PHPStan\Analyser\DependencyTracker&PHPStan\Analyser\NodeCallbackInvoker&PHPStan\Analyser\Scope $scope): list<PHPStan\Rules\IdentifierRuleError>
```

## shirakaba/pubsub

### `Shirakaba\PubSub\ChannelEvent`

class · `pubsub/src/ChannelEvent.php` One event of an EventChannel (design/11-real-time-events.md): its `type` in the payload and the #[JsonDto] class of the rest of the payload, which does not declare `type` itself.

```text
__construct(string $type, class-string $class)
```

### `Shirakaba\PubSub\EventChannel`

class · `pubsub/src/EventChannel.php` Declares a class as a channel of typed hub events (design/11-real-time-events.md):

```text
__construct(string $channel, bool $private = false, string $summary = '', string|null $name = null)
```

### `Shirakaba\PubSub\EventChannels`

class · `pubsub/src/EventChannels.php` Reads #[EventChannel] classes (design/11-real-time-events.md): their topics, their payloads and their description for the OpenAPI generator:

```text
static describe(class-string ...$classes): list<Shirakaba\Core\Description\EventChannelDescription>
static topic(object $channel): string
static payload(object $channel, object $event): string
```

### `Shirakaba\PubSub\InMemoryPubSub`

class · `pubsub/src/InMemoryPubSub.php` Publish/subscribe within one process, for tests and single-process tools.

```text
publish(string $channel, string $payload, Shirakaba\Database\Writer $db): void
subscribe(Shirakaba\Core\Scope\RequestScope $scope, list<string>|string $channels): Shirakaba\PubSub\Subscription
subscriptions(): int
```

### `Shirakaba\PubSub\MercureEvents`

class · `pubsub/src/MercureEvents.php` Publishes typed events on #[EventChannel]s through a Mercure hub (design/11-real-time-events.md):

```text
__construct(Shirakaba\PubSub\MercurePublisher $publisher)
publish(list<object>|object $channels, object $event, Shirakaba\Database\Writer $db): void
```

### `Shirakaba\PubSub\MercurePublisher`

class · `pubsub/src/MercurePublisher.php` Publishes to a Mercure 1.0 hub (design/11-real-time-events.md), such as the one built into FrankenPHP, so browsers subscribe to the hub instead of holding a PHP worker and a database connection per stream:

```text
__construct(Psr\Http\Client\ClientInterface $client, Psr\Http\Message\RequestFactoryInterface $requests, Psr\Http\Message\StreamFactoryInterface $streams, string $hub, Shirakaba\PubSub\MercureTokens|string $token, string $topicPrefix = '', bool $private = false, Psr\Log\LoggerInterface|null $logger = null)
publish(string $channel, string $payload, Shirakaba\Database\Writer $db): void
publishTo(list<string> $channels, string $payload, Shirakaba\Database\Writer $db, bool $private = false, string|null $event = null): void
```

### `Shirakaba\PubSub\MercureTokens`

class · `pubsub/src/MercureTokens.php` Issues Mercure 1.0 access tokens (design/11-real-time-events.md): JWT access tokens (RFC 9068, header `typ: at+jwt`) signed with HS256, carrying `iss`, `aud`, `sub`, `client_id`, `iat`, `exp`, `jti` and an `authorization_details` entry of type `https://mercure.rocks/authorization-detail` that grants `publish` or `subscribe` on topics.

```text
__construct(string $issuer, string $audience, string $secret, int $lifetime = 3600, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, string $clientId = 'shirakaba', Random\Randomizer $random = Random\Randomizer)
publisher(list<string> $topics = array{'*'}, list<string> $patterns = array{}, string $subject = 'publisher'): string
subscriber(string $subject, list<string> $topics, list<string> $patterns = array{}): string
channelSubscriber(string $subject, string $topicPrefix, object ...$channels): string
cookie(string $token, string $path = '/.well-known/mercure', string|null $domain = null): string
```

### `Shirakaba\PubSub\Message`

class · `pubsub/src/Message.php` One published message as a subscriber receives it.

```text
__construct(string $channel, string $payload)
```

### `Shirakaba\PubSub\PostgresPubSub`

class · `pubsub/src/PostgresPubSub.php` Publish/subscribe on PostgreSQL LISTEN/NOTIFY (design/11-real-time-events.md).

```text
__construct(Shirakaba\Database\Database $database)
publish(string $channel, string $payload, Shirakaba\Database\Writer $db): void
subscribe(Shirakaba\Core\Scope\RequestScope $scope, list<string>|string $channels): Shirakaba\PubSub\Subscription
```

### `Shirakaba\PubSub\Publisher`

interface · `pubsub/src/Publisher.php` Publishes messages that subscribers receive once the writer's transaction commits (design/11-real-time-events.md).

```text
publish(string $channel, string $payload, Shirakaba\Database\Writer $db): void
```

### `Shirakaba\PubSub\Subscriber`

interface · `pubsub/src/Subscriber.php` Subscribes to channels for the life of a request scope (design/11-real-time-events.md).

```text
subscribe(Shirakaba\Core\Scope\RequestScope $scope, list<string>|string $channels): Shirakaba\PubSub\Subscription
```

### `Shirakaba\PubSub\Subscription`

class · `pubsub/src/Subscription.php` Messages on the subscribed channels, from the moment of subscribing until close() or the end of the request scope.

```text
next(float $timeout = 0.0): Shirakaba\PubSub\Message|null
messages(float $heartbeat = 15.0, DateTimeImmutable|null $until = null, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): Generator<int, Shirakaba\PubSub\Message|null, mixed, mixed>
close(): void
```

## shirakaba/query

### `Shirakaba\Query\Compiled`

class · `query/src/Compiled.php` SQL text and its positional parameters, as sent to the database.

```text
__construct(string $sql, list<BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters)
```

### `Shirakaba\Query\Conditions`

class · `query/src/Conditions.php` Conditions joined by AND and OR, for WHERE and HAVING.

```text
static none(): Shirakaba\Query\Conditions
isEmpty(): bool
where(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): Shirakaba\Query\Conditions
orWhere(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): Shirakaba\Query\Conditions
whereColumn(string $left, string $operator, string $right): Shirakaba\Query\Conditions
whereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Query\Conditions
whereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Query\Conditions
orWhereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Query\Conditions
orWhereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): Shirakaba\Query\Conditions
whereNull(Shirakaba\Query\Sql|string $column): Shirakaba\Query\Conditions
whereNotNull(Shirakaba\Query\Sql|string $column): Shirakaba\Query\Conditions
orWhereNull(Shirakaba\Query\Sql|string $column): Shirakaba\Query\Conditions
whereBetween(Shirakaba\Query\Sql|string $column, mixed $low, mixed $high): Shirakaba\Query\Conditions
whereExists(Shirakaba\Query\Select $query): Shirakaba\Query\Conditions
whereNotExists(Shirakaba\Query\Select $query): Shirakaba\Query\Conditions
whereRaw(Shirakaba\Query\Sql $condition): Shirakaba\Query\Conditions
orWhereRaw(Shirakaba\Query\Sql $condition): Shirakaba\Query\Conditions
whereGroup(Closure $group): Shirakaba\Query\Conditions
orWhereGroup(Closure $group): Shirakaba\Query\Conditions
```

### `Shirakaba\Query\Delete`

class · `query/src/Delete.php` An immutable DELETE, run with a Writer.

```text
static from(string $table): Shirakaba\Query\Delete
everyRow(): Shirakaba\Query\Delete
tableName(): string
toSql(Shirakaba\Database\Dialect\Dialect $dialect): Shirakaba\Query\Compiled
execute(Shirakaba\Database\Writer $db): int
where(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Delete)
orWhere(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Delete)
whereColumn(string $left, string $operator, string $right): static(Shirakaba\Query\Delete)
whereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Delete)
whereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Delete)
whereNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Delete)
whereNotNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Delete)
whereBetween(Shirakaba\Query\Sql|string $column, mixed $low, mixed $high): static(Shirakaba\Query\Delete)
whereExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Delete)
whereNotExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Delete)
whereRaw(Shirakaba\Query\Sql $condition): static(Shirakaba\Query\Delete)
whereGroup(Closure $group): static(Shirakaba\Query\Delete)
orWhereGroup(Closure $group): static(Shirakaba\Query\Delete)
```

### `Shirakaba\Query\Filtered`

trait · `query/src/Filtered.php` WHERE methods shared by Select, Update and Delete; see Conditions.

```text
where(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Filtered)
orWhere(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Filtered)
whereColumn(string $left, string $operator, string $right): static(Shirakaba\Query\Filtered)
whereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Filtered)
whereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Filtered)
whereNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Filtered)
whereNotNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Filtered)
whereBetween(Shirakaba\Query\Sql|string $column, mixed $low, mixed $high): static(Shirakaba\Query\Filtered)
whereExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Filtered)
whereNotExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Filtered)
whereRaw(Shirakaba\Query\Sql $condition): static(Shirakaba\Query\Filtered)
whereGroup(Closure $group): static(Shirakaba\Query\Filtered)
orWhereGroup(Closure $group): static(Shirakaba\Query\Filtered)
```

### `Shirakaba\Query\Insert`

class · `query/src/Insert.php` An immutable INSERT, run with a Writer:

```text
static into(string $table): Shirakaba\Query\Insert
values(array<string, mixed> $row): Shirakaba\Query\Insert
rows(list<array<string, mixed>> $rows): Shirakaba\Query\Insert
fromSelect(list<string> $columns, Shirakaba\Query\Select $select): Shirakaba\Query\Insert
onConflict(list<string> $columns, array<int|string, Shirakaba\Query\Sql|string> $update = array{}): Shirakaba\Query\Insert
returning(string ...$columns): Shirakaba\Query\Insert
tableName(): string
toSql(Shirakaba\Database\Dialect\Dialect $dialect): Shirakaba\Query\Compiled
execute(Shirakaba\Database\Writer $db): int
executeReturning(Shirakaba\Database\Writer $db): list<array<string, mixed>>
executeAndGetId(Shirakaba\Database\Writer $db, string $key = 'id'): int|string
```

### `Shirakaba\Query\RowMapper`

class · `query/src/RowMapper.php` Maps result rows into objects through their constructor.

```text
static for(class-string<C of object> $class, Shirakaba\Database\Dialect\Dialect $dialect, array<string, string> $columns = array{}): Shirakaba\Query\RowMapper<C of object>
map(array<string, mixed> $row): T of object
```

### `Shirakaba\Query\Select`

class · `query/src/Select.php` An immutable SELECT.

```text
static from(Shirakaba\Query\Select|string $table, string|null $as = null): Shirakaba\Query\Select
with(string $name, Shirakaba\Query\Select $query): Shirakaba\Query\Select
distinct(): Shirakaba\Query\Select
columns(Shirakaba\Query\Sql|string ...$columns): Shirakaba\Query\Select
reselect(Shirakaba\Query\Sql|string ...$columns): Shirakaba\Query\Select
column(Shirakaba\Query\Sql|string $column, string $as): Shirakaba\Query\Select
join(Shirakaba\Query\Select|string $table, string $left, string $operator, string $right, string|null $as = null): Shirakaba\Query\Select
leftJoin(Shirakaba\Query\Select|string $table, string $left, string $operator, string $right, string|null $as = null): Shirakaba\Query\Select
joinOn(Shirakaba\Query\Select|string $table, Closure $on, string|null $as = null, string $type = 'INNER'): Shirakaba\Query\Select
groupBy(Shirakaba\Query\Sql|string ...$columns): Shirakaba\Query\Select
having(Closure $having): Shirakaba\Query\Select
orderBy(Shirakaba\Query\Sql|string $column, string $direction = 'asc'): Shirakaba\Query\Select
limit(int<0, max> $limit): Shirakaba\Query\Select
offset(int<0, max> $offset): Shirakaba\Query\Select
after(array<string, mixed> $values): Shirakaba\Query\Select
forUpdate(): Shirakaba\Query\Select
forUpdateSkipLocked(): Shirakaba\Query\Select
forShare(): Shirakaba\Query\Select
union(Shirakaba\Query\Select $query, bool $all = false): Shirakaba\Query\Select
tables(): list<string>
toSql(Shirakaba\Database\Dialect\Dialect $dialect): Shirakaba\Query\Compiled
fetchAll(Shirakaba\Database\Reader $db): list<array<string, mixed>>
fetchOne(Shirakaba\Database\Reader $db): array<string, mixed>|null
fetchValue(Shirakaba\Database\Reader $db): mixed
iterate(Shirakaba\Database\Reader $db): Generator<int, array<string, mixed>, mixed, mixed>
fetchInto(class-string<T of object> $class, Shirakaba\Database\Reader $db): list<T of object>
fetchOneInto(class-string<T of object> $class, Shirakaba\Database\Reader $db): (T of object)|null
count(Shirakaba\Database\Reader $db): int
exists(Shirakaba\Database\Reader $db): bool
where(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Select)
orWhere(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Select)
whereColumn(string $left, string $operator, string $right): static(Shirakaba\Query\Select)
whereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Select)
whereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Select)
whereNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Select)
whereNotNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Select)
whereBetween(Shirakaba\Query\Sql|string $column, mixed $low, mixed $high): static(Shirakaba\Query\Select)
whereExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Select)
whereNotExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Select)
whereRaw(Shirakaba\Query\Sql $condition): static(Shirakaba\Query\Select)
whereGroup(Closure $group): static(Shirakaba\Query\Select)
orWhereGroup(Closure $group): static(Shirakaba\Query\Select)
```

### `Shirakaba\Query\Sql`

class · `query/src/Sql.php` A raw SQL fragment with its own parameters, the only way SQL text enters a query .

```text
static increment(string $column, Shirakaba\Database\Dialect\Dialect $dialect): Shirakaba\Query\Sql
static raw(string $sql, list<BackedEnum|bool|DateTimeImmutable|float|int|Shirakaba\Time\LocalDate|string|null> $parameters = array{}): Shirakaba\Query\Sql
```

### `Shirakaba\Query\Update`

class · `query/src/Update.php` An immutable UPDATE, run with a Writer.

```text
static table(string $table): Shirakaba\Query\Update
set(array<string, mixed> $values): Shirakaba\Query\Update
everyRow(): Shirakaba\Query\Update
tableName(): string
toSql(Shirakaba\Database\Dialect\Dialect $dialect): Shirakaba\Query\Compiled
execute(Shirakaba\Database\Writer $db): int
where(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Update)
orWhere(Shirakaba\Query\Sql|string $column, string $operator, mixed $value): static(Shirakaba\Query\Update)
whereColumn(string $left, string $operator, string $right): static(Shirakaba\Query\Update)
whereIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Update)
whereNotIn(Shirakaba\Query\Sql|string $column, list<mixed>|Shirakaba\Query\Select $values): static(Shirakaba\Query\Update)
whereNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Update)
whereNotNull(Shirakaba\Query\Sql|string $column): static(Shirakaba\Query\Update)
whereBetween(Shirakaba\Query\Sql|string $column, mixed $low, mixed $high): static(Shirakaba\Query\Update)
whereExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Update)
whereNotExists(Shirakaba\Query\Select $query): static(Shirakaba\Query\Update)
whereRaw(Shirakaba\Query\Sql $condition): static(Shirakaba\Query\Update)
whereGroup(Closure $group): static(Shirakaba\Query\Update)
orWhereGroup(Closure $group): static(Shirakaba\Query\Update)
```

### `Shirakaba\Query\Values`

class · `query/src/Values.php` Converts a non-null column value, as the driver returned it, to a PHP type (design/07-date-and-time.md): numeric strings to numbers, 0/1 and t/f to booleans, date-times through the dialect in UTC, "YYYY-MM-DD" to LocalDate, backing values to enum cases.

```text
static supports(string $type): bool
static read(mixed $value, string $type, Shirakaba\Database\Dialect\Dialect $dialect): mixed
```

## shirakaba/query-cache

### `Shirakaba\QueryCache\CacheLookup`

class · `query-cache/src/CacheLookup.php` Reported to observers for every cached read: "db.cache.hit" or "db.cache.miss".

```text
__construct(bool $hit, list<string> $tags)
name(): string
duration(): float|null
attributes(): array<string, string>
```

### `Shirakaba\QueryCache\QueryCache`

class · `query-cache/src/QueryCache.php` Opt-in caching of query results.

```text
__construct(Psr\SimpleCache\CacheInterface $cache, string $namespace, Random\Randomizer $random = Random\Randomizer)
fetchAll(Shirakaba\Query\Select $query, Shirakaba\Database\Reader $db, int<1, max> $ttl, list<string> $tags = array{}): list<array<string, mixed>>
fetchInto(class-string<T of object> $class, Shirakaba\Query\Select $query, Shirakaba\Database\Reader $db, int<1, max> $ttl, list<string> $tags = array{}): list<T of object>
execute(Shirakaba\Query\Delete|Shirakaba\Query\Insert|Shirakaba\Query\Update $statement, Shirakaba\Database\Writer $db, list<string> $tags = array{}): int
invalidate(list<string> $tags, Shirakaba\Database\Writer $db): void
```

### `Shirakaba\QueryCache\Testing\ArrayCache`

class · `query-cache/src/Testing/ArrayCache.php` A PSR-16 cache in process memory, for tests.

```text
get(string $key, mixed $default = null): mixed
set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
delete(string $key): bool
clear(): bool
getMultiple(iterable<string> $keys, mixed $default = null): array<string, mixed>
setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
deleteMultiple(iterable<string> $keys): bool
has(string $key): bool
```

## shirakaba/queue

### `Shirakaba\Queue\CreateInboxTable`

class · `queue/src/CreateInboxTable.php` The table of Inbox::once(); add it to the application's migrations:

```text
__construct(string $table = 'shirakaba_inbox')
up(Shirakaba\Migrations\Schema $schema): void
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\Queue\CreateJobsTable`

class · `queue/src/CreateJobsTable.php` The table of the database queue; add it to the application's migrations:

```text
__construct(string $table = 'shirakaba_jobs')
up(Shirakaba\Migrations\Schema $schema): void
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\Queue\CreateScheduleTable`

class · `queue/src/CreateScheduleTable.php` The table that records which scheduled task ran for which minute, so a task runs once per slot however many servers call schedule:run (design/10-background-work.md):

```text
__construct(string $table = 'shirakaba_schedule…')
up(Shirakaba\Migrations\Schema $schema): void
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\Queue\CronExpression`

class · `queue/src/CronExpression.php` A five-field cron expression (minute, hour, day of month, month, day of week) evaluated in a time zone (design/10-background-work.md).

```text
static parse(string $expression): Shirakaba\Queue\CronExpression
matches(DateTimeImmutable $time, DateTimeZone $timezone = DateTimeZone): bool
next(DateTimeImmutable $after, DateTimeZone $timezone = DateTimeZone, int $days = 366): DateTimeImmutable|null
```

### `Shirakaba\Queue\DatabaseQueue`

class · `queue/src/DatabaseQueue.php` Jobs in a database table (design/10-background-work.md), on MySQL 8, PostgreSQL and SQLite.

```text
__construct(Shirakaba\Database\Database $database, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, string $table = 'shirakaba_jobs', bool $notify = true, Random\Randomizer $random = Random\Randomizer, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock)
push(string $type, string $payload, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options): bool
waitForJobs(list<string> $queues, float $seconds, Shirakaba\Core\Scope\Cancellation $cancellation): void
reserve(list<string> $queues, int<1, max> $leaseSeconds): Shirakaba\Queue\ReservedJob|null
acknowledge(Shirakaba\Queue\ReservedJob $job): bool
release(Shirakaba\Queue\ReservedJob $job, int<0, max> $delaySeconds): bool
fail(Shirakaba\Queue\ReservedJob $job, string $error): bool
failed(int $limit = 50): list<array<string, DateTimeImmutable|int|string|null>>
retry(string $id): bool
forget(string $id): bool
disconnect(): void
```

### `Shirakaba\Queue\Inbox`

class · `queue/src/Inbox.php` Runs work once per key (design/10-background-work.md).

```text
static once(Shirakaba\Database\Transaction $tx, string $key, Closure $work, string $table = 'shirakaba_inbox', Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): array<mixed>|bool|float|int|string|null
```

### `Shirakaba\Queue\JobFailed`

class · `queue/src/JobFailed.php` Thrown by a job handler when the job cannot succeed however often it runs, such as a mail the server refused for good: the job is failed at once instead of being retried.

### `Shirakaba\Queue\JobOutcome`

enum · `queue/src/JobOutcome.php`

```text
static cases(): array<int, Shirakaba\Queue\JobOutcome::Failed|Shirakaba\Queue\JobOutcome::Lost|Shirakaba\Queue\JobOutcome::Retried|Shirakaba\Queue\JobOutcome::Succeeded>
static from(int|string $value): static(Shirakaba\Queue\JobOutcome)
static tryFrom(int|string $value): static(Shirakaba\Queue\JobOutcome)|null
```

### `Shirakaba\Queue\JobRunner`

class · `queue/src/JobRunner.php` Runs jobs: reserves one, decodes it, calls its handler, and acknowledges, retries or fails it (design/10-background-work.md).

```text
__construct(Shirakaba\Queue\Jobs $jobs, Shirakaba\Queue\RetryPolicy $retries = Shirakaba\Queue\RetryPolicy, list<Shirakaba\Core\Observe\Observer> $observers = array{})
queue(): Shirakaba\Queue\Queue
runNext(list<string> $queues = array{'default'}, int<1, max> $leaseSeconds = 300, Shirakaba\Core\Scope\Cancellation $cancellation = Shirakaba\Core\Scope\Cancellation): list<Shirakaba\Queue\JobOutcome|Shirakaba\Queue\ReservedJob|Throwable|null>|null
runPending(list<string> $queues = array{'default'}, int $limit = 1000): int
```

### `Shirakaba\Queue\Jobs`

class · `queue/src/Jobs.php` Maps job classes to stable type names and handlers, and pushes jobs (design/10-background-work.md):

```text
__construct(Shirakaba\Queue\Queue $queue)
handle(class-string<T of object> $class, callable $handler, string|null $name = null): Shirakaba\Queue\Jobs
push(object $job, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options = Shirakaba\Queue\PushOptions): bool
```

### `Shirakaba\Queue\PushOptions`

class · `queue/src/PushOptions.php` How a job is queued.

```text
__construct(string $queue = 'default', int<0, max> $delay = 0, DateTimeImmutable|null $availableAt = null, string|null $uniqueKey = null, int<1, max> $maxAttempts = 5)
```

### `Shirakaba\Queue\Queue`

interface · `queue/src/Queue.php` Where jobs wait (design/10-background-work.md).

```text
push(string $type, string $payload, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options): bool
reserve(list<string> $queues, int<1, max> $leaseSeconds): Shirakaba\Queue\ReservedJob|null
acknowledge(Shirakaba\Queue\ReservedJob $job): bool
release(Shirakaba\Queue\ReservedJob $job, int<0, max> $delaySeconds): bool
fail(Shirakaba\Queue\ReservedJob $job, string $error): bool
```

### `Shirakaba\Queue\QueueCommands`

class · `queue/src/QueueCommands.php` Registers the queue commands in a console (design/10-background-work.md):

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $runner, (Closure)|null $queue = null, string $prefix = 'queue:'): void
```

### `Shirakaba\Queue\QueueOperation`

class · `queue/src/QueueOperation.php` No payload, reservation token or error message travels with an operation.

```text
__construct(string $operation, string $queue, bool $accepted)
name(): string
duration(): float|null
attributes(): array<string, bool|string>
```

### `Shirakaba\Queue\ReservedJob`

class · `queue/src/ReservedJob.php` A job a worker holds until it acknowledges, releases or fails it, or its lease expires.

```text
__construct(string $id, string $queue, string $type, string $payload, int<1, max> $attempt, int $maxAttempts, string $reservation, string|null $traceparent = null)
```

### `Shirakaba\Queue\RetryPolicy`

class · `queue/src/RetryPolicy.php` How long a failed job waits before its next attempt: exponential backoff with jitter, so jobs that failed together do not retry together.

```text
__construct(int<1, max> $baseSeconds = 10, int<1, max> $maxSeconds = 3600, float $jitter = 0.2, Random\Randomizer $random = Random\Randomizer)
delayAfter(int<1, max> $attempt): int<0, max>
```

### `Shirakaba\Queue\Schedule`

class · `queue/src/Schedule.php` Recurring work as jobs (design/10-background-work.md).

```text
__construct(Shirakaba\Queue\Jobs $jobs, DateTimeZone $timezone = DateTimeZone, string $table = 'shirakaba_schedule…')
job(string $name, string $cron, Closure $job, Shirakaba\Queue\PushOptions $options = Shirakaba\Queue\PushOptions): Shirakaba\Queue\Schedule
tasks(): array<string, Shirakaba\Queue\CronExpression>
run(Shirakaba\Database\Writer $db, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): list<string>
lastRun(string $name, Shirakaba\Database\Writer $db): DateTimeImmutable|null
```

### `Shirakaba\Queue\ScheduleCommands`

class · `queue/src/ScheduleCommands.php` Registers the schedule commands in a console (design/10-background-work.md):

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $schedule, Closure $writer, string $prefix = 'schedule:', Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock): void
```

### `Shirakaba\Queue\Testing\InMemoryQueue`

class · `queue/src/Testing/InMemoryQueue.php` A queue in process memory for tests.

```text
__construct(Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, Random\Randomizer $random = Random\Randomizer)
push(string $type, string $payload, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options): bool
reserve(list<string> $queues, int<1, max> $leaseSeconds): Shirakaba\Queue\ReservedJob|null
acknowledge(Shirakaba\Queue\ReservedJob $job): bool
release(Shirakaba\Queue\ReservedJob $job, int<0, max> $delaySeconds): bool
fail(Shirakaba\Queue\ReservedJob $job, string $error): bool
pendingTypes(): list<string>
failures(): list<string>
```

### `Shirakaba\Queue\WaitsForJobs`

interface · `queue/src/WaitsForJobs.php` A queue that can tell an idle worker when a job arrives, instead of the worker polling .

```text
waitForJobs(list<string> $queues, float $seconds, Shirakaba\Core\Scope\Cancellation $cancellation): void
```

### `Shirakaba\Queue\Worker`

class · `queue/src/Worker.php` The loop of `queue:work`: runs jobs one at a time and stops between jobs when cancelled (SIGTERM, SIGINT), after a number of jobs, above a memory limit, or when the queue is empty if asked.

```text
__construct(Shirakaba\Queue\JobRunner $runner, list<string> $queues, int<1, max> $leaseSeconds, array<string, float> $rates = array{}, Shirakaba\Time\MonotonicClock $monotonic = Shirakaba\Time\SystemMonotonicClock)
run(Shirakaba\Core\Scope\Cancellation $cancellation, int<0, max> $sleepSeconds, int<0, max> $maxJobs, int $maxMemoryBytes, bool $stopWhenEmpty, Shirakaba\Console\Output|null $output = null): string
ran(): int
```

## shirakaba/queue-redis

### `Shirakaba\QueueRedis\RedisQueue`

class · `queue-redis/src/RedisQueue.php` Jobs in Redis (design/10-background-work.md), for applications that keep the queue's traffic away from the database.

```text
__construct(Shirakaba\Redis\RedisClient $redis, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, string $prefix = 'shirakaba:queue:', Random\Randomizer $random = Random\Randomizer)
push(string $type, string $payload, Shirakaba\Database\Writer $db, Shirakaba\Queue\PushOptions $options): bool
reserve(list<string> $queues, int<1, max> $leaseSeconds): Shirakaba\Queue\ReservedJob|null
acknowledge(Shirakaba\Queue\ReservedJob $job): bool
release(Shirakaba\Queue\ReservedJob $job, int<0, max> $delaySeconds): bool
fail(Shirakaba\Queue\ReservedJob $job, string $error): bool
failed(int $limit = 50): list<array<string, int|string>>
```

## shirakaba/rate-limit

### `Shirakaba\RateLimit\CreateRateLimitsTable`

class · `rate-limit/src/CreateRateLimitsTable.php` The table of DatabaseRateLimitStore; add it to the application's migrations:

```text
__construct(string $table = 'shirakaba_rate…')
up(Shirakaba\Migrations\Schema $schema): void
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\RateLimit\DatabaseRateLimitStore`

class · `rate-limit/src/DatabaseRateLimitStore.php` Counts hits in a table shared by every process (design/09-security.md): one upsert per hit on the request's connection, outside any transaction, so a failed request still counts.

```text
__construct(Shirakaba\Database\Database $database, string $table = 'shirakaba_rate…')
hit(Shirakaba\Core\Scope\RequestScope $scope, string $bucket, DateTimeImmutable $window, DateTimeImmutable $expiresAt): int
prune(DateTimeImmutable $now, Shirakaba\Database\Writer $db): int
```

### `Shirakaba\RateLimit\InMemoryRateLimitStore`

class · `rate-limit/src/InMemoryRateLimitStore.php` Counts hits in memory, for tests and single-process tools.

```text
hit(Shirakaba\Core\Scope\RequestScope $scope, string $bucket, DateTimeImmutable $window, DateTimeImmutable $expiresAt): int
```

### `Shirakaba\RateLimit\RateKey`

class · `rate-limit/src/RateKey.php` What a route limit counts by (design/09-security.md).

```text
static address(): Shirakaba\RateLimit\RateKey
static subject(Closure $id): Shirakaba\RateLimit\RateKey
static custom(Closure $key): Shirakaba\RateLimit\RateKey
```

### `Shirakaba\RateLimit\RateLimitMiddleware`

class · `rate-limit/src/RateLimitMiddleware.php` A route's rate limit, made with RateLimiter::limit().

```text
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
responseDescription(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\RateLimit\RateLimitResult`

class · `rate-limit/src/RateLimitResult.php` The outcome of one hit against a limit.

```text
__construct(string $name, bool $allowed, int $limit, int $remaining, int $windowSeconds, DateTimeImmutable $resetAt, int $retryAfter)
headers(): array<string, string>
```

### `Shirakaba\RateLimit\RateLimitStore`

interface · `rate-limit/src/RateLimitStore.php` Counts hits per bucket and window (design/09-security.md).

```text
hit(Shirakaba\Core\Scope\RequestScope $scope, string $bucket, DateTimeImmutable $window, DateTimeImmutable $expiresAt): int
```

### `Shirakaba\RateLimit\RateLimiter`

class · `rate-limit/src/RateLimiter.php` Applies rate limits in fixed windows (design/09-security.md): at most $limit hits per $seconds for each name and key.

```text
__construct(Shirakaba\RateLimit\RateLimitStore $store, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock)
limit(string $name, int $limit, int $seconds, Shirakaba\RateLimit\RateKey $key, bool $headers = true): Shirakaba\RateLimit\RateLimitMiddleware
attempt(Shirakaba\Core\Scope\RequestScope $scope, string $name, int $limit, int $seconds, string $key): Shirakaba\RateLimit\RateLimitResult
hit(Shirakaba\Core\Scope\RequestScope $scope, string $name, int $limit, int $seconds, string $key): Shirakaba\RateLimit\RateLimitResult
```

### `Shirakaba\RateLimit\TooManyRequests`

class · `rate-limit/src/TooManyRequests.php` A 429 with Retry-After and the RateLimit headers, code `rate-limited`.

```text
__construct(Shirakaba\RateLimit\RateLimitResult $result)
```

## shirakaba/redis

### `Shirakaba\Redis\RedisClient`

class · `redis/src/RedisClient.php` A Redis client for the commands Shirakaba needs (design/10-background-work.md): RESP2 over a socket, TLS with verified certificates, AUTH, a database number, timeouts and bounded replies.

```text
__construct(string $host = '127.0.0.1', int $port = 6379, string|null $password = null, string|null $username = null, int $database = 0, bool $tls = false, float $timeout = 5.0)
static fromUrl(string $url): Shirakaba\Redis\RedisClient
command(float|int|string ...$arguments): mixed
eval(string $script, list<string> $keys = array{}, list<float|int|string> $arguments = array{}): mixed
close(): void
```

### `Shirakaba\Redis\RedisError`

class · `redis/src/RedisError.php` Redis could not be reached, refused a command, or answered something unexpected.

## shirakaba/runtime-fpm

### `Shirakaba\Runtime\Fpm\FpmRuntime`

class · `runtime-fpm/src/FpmRuntime.php` Runs one request in a classic SAPI (PHP-FPM, Apache mod_php, the built-in server):

```text
__construct(Shirakaba\Sapi\SapiEmitter|null $emitter = null, (Closure)|null $requestFactory = null)
run(Psr\Http\Server\RequestHandlerInterface $application): void
```

## shirakaba/runtime-frankenphp

### `Shirakaba\Runtime\FrankenPhp\FrankenPhpRuntime`

class · `runtime-frankenphp/src/FrankenPhpRuntime.php` Runs an application in FrankenPHP worker mode: the application is built once and serves many requests (design/03-runtimes-and-scopes.md).

```text
__construct(Shirakaba\Sapi\SapiEmitter|null $emitter = null, int<1, max> $maxRequests = 1000, (Closure)|null $handleRequest = null, (Closure)|null $requestFactory = null)
static inWorkerMode(): bool
run(Psr\Http\Server\RequestHandlerInterface $application): void
```

## shirakaba/runtime-roadrunner

### `Shirakaba\Runtime\RoadRunner\RoadRunnerRuntime`

class · `runtime-roadrunner/src/RoadRunnerRuntime.php` Runs an application as a RoadRunner HTTP worker: the application is built once and serves requests until RoadRunner stops the worker (design/03-runtimes-and-scopes.md).

```text
__construct(Spiral\RoadRunner\Http\HttpWorkerInterface|null $worker = null)
run(Psr\Http\Server\RequestHandlerInterface $application): void
```

## shirakaba/runtime-swoole

### `Shirakaba\Runtime\Swoole\SwooleRuntime`

class · `runtime-swoole/src/SwooleRuntime.php` Runs an application on a Swoole HTTP server: each worker process keeps the application and serves many requests, concurrently when coroutine hooks are enabled (design/03-runtimes-and-scopes.md).

```text
__construct(Swoole\Http\Server $server, (Closure)|null $onError = null)
run(Psr\Http\Server\RequestHandlerInterface $application): void
```

## shirakaba/sapi

### `Shirakaba\Sapi\SapiEmitter`

class · `sapi/src/SapiEmitter.php` Sends a PSR-7 response through the SAPI: status line, headers, then the body in chunks, and closes the body afterwards (design/03-runtimes-and-scopes.md).

```text
__construct((Closure)|null $header = null, (Closure)|null $output = null, (Closure)|null $headersSent = null, (Closure)|null $aborted = null)
emit(Psr\Http\Message\ResponseInterface $response, (Closure)|null $onAbort = null): void
```

### `Shirakaba\Sapi\ServerRequestBuilder`

class · `sapi/src/ServerRequestBuilder.php` Builds a PSR-7 server request from the values a classic SAPI provides.

```text
static fromSuperglobals(): Psr\Http\Message\ServerRequestInterface
static build(array<mixed> $server, array<mixed> $cookies, array<mixed> $query, array<mixed> $post, array<mixed> $files, Psr\Http\Message\StreamInterface $body): Psr\Http\Message\ServerRequestInterface
```

## shirakaba/session

### `Shirakaba\Session\CsrfProtection`

class · `session/src/CsrfProtection.php` Rejects cross-site requests that change state (POST, PUT, PATCH, DELETE).

```text
static none(string $reason): Shirakaba\Session\WithoutCsrf
__construct(list<string> $allowedOrigins)
static token(Shirakaba\Session\Session $session): string
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Session\FileSessionStore`

class · `session/src/FileSessionStore.php` Stores each session as a JSON file.

```text
__construct(string $directory, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, Random\Randomizer $random = Random\Randomizer)
load(Shirakaba\Core\Scope\RequestScope $scope, string $id): array<string, mixed>|null
save(Shirakaba\Core\Scope\RequestScope $scope, string $id, array<string, mixed> $data, int $lifetime): void
delete(Shirakaba\Core\Scope\RequestScope $scope, string $id): void
collectGarbage(): int
```

### `Shirakaba\Session\InMemorySessionStore`

class · `session/src/InMemorySessionStore.php` Keeps sessions in process memory: for tests, or a single worker process.

```text
__construct(Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock)
load(Shirakaba\Core\Scope\RequestScope $scope, string $id): array<string, mixed>|null
save(Shirakaba\Core\Scope\RequestScope $scope, string $id, array<string, mixed> $data, int $lifetime): void
delete(Shirakaba\Core\Scope\RequestScope $scope, string $id): void
```

### `Shirakaba\Session\JsonData`

class · `session/src/JsonData.php` Session data as JSON, the format every session store keeps, so a store never PHP-serialises data (a stolen store cannot inject objects).

```text
static encode(array<string, mixed> $data): string
static decode(string $json): array<string, mixed>|null
```

### `Shirakaba\Session\Session`

class · `session/src/Session.php` The session of one request, kept in the RequestScope (never in globals, design/03-runtimes-and-scopes.md).

```text
static in(Psr\Http\Message\ServerRequestInterface|Shirakaba\Core\Scope\RequestScope $source): Shirakaba\Session\Session
static isValidId(string $id): bool
id(): string
value(string $key, mixed $default = null): mixed
has(string $key): bool
set(string $key, array<JsonValue>|bool|float|int|string|null $value): void
remove(string $key): void
flash(string $key, array<JsonValue>|bool|float|int|string|null $value): void
flashed(string $key, mixed $default = null): mixed
regenerate(): void
onRegenerate(Closure $listener): void
invalidate(): void
```

### `Shirakaba\Session\SessionAuthentication`

class · `session/src/SessionAuthentication.php` Resolve a fresh principal after SessionMiddleware.

```text
__construct(Closure $resolve, string $key = 'user', string $name = 'session')
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Session\SessionMiddleware`

class · `session/src/SessionMiddleware.php` Loads the session for each request into the RequestScope and saves it afterwards.

```text
__construct(Shirakaba\Session\SessionStore $store, Shirakaba\Session\CsrfProtection|Shirakaba\Session\WithoutCsrf $csrf, string $cookieName = '__Host-session', int $lifetime = 7200, bool $secureCookie = true, Random\Randomizer $random = Random\Randomizer)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Session\SessionStore`

interface · `session/src/SessionStore.php` Where session data lives between requests.

```text
load(Shirakaba\Core\Scope\RequestScope $scope, string $id): array<string, mixed>|null
save(Shirakaba\Core\Scope\RequestScope $scope, string $id, array<string, mixed> $data, int $lifetime): void
delete(Shirakaba\Core\Scope\RequestScope $scope, string $id): void
```

### `Shirakaba\Session\SetCookie`

class · `session/src/SetCookie.php` A Set-Cookie header with secure defaults: Secure, HttpOnly, SameSite=Lax, Path=/.

```text
__construct(string $name, string $value, int|null $maxAge = null, string $path = '/', string|null $domain = null, bool $secure = true, bool $httpOnly = true, string $sameSite = 'Lax')
static delete(string $name, string $path = '/', string|null $domain = null): Shirakaba\Session\SetCookie
header(): string
addTo(Psr\Http\Message\ResponseInterface $response): Psr\Http\Message\ResponseInterface
```

### `Shirakaba\Session\Testing\SessionStoreChecks`

class · `session/src/Testing/SessionStoreChecks.php` What every SessionStore must do, as a list of problems so any test framework can assert on it.

```text
static run(Shirakaba\Session\SessionStore $store, Shirakaba\Time\FrozenClock $clock, Shirakaba\Core\Scope\RequestScope $scope): list<string>
```

### `Shirakaba\Session\WithoutCsrf`

class · `session/src/WithoutCsrf.php` Explicit opt-out for applications that enforce CSRF protection elsewhere.

```text
__construct(string $reason)
```

## shirakaba/session-database

### `Shirakaba\SessionDatabase\CreateSessionsTable`

class · `session-database/src/CreateSessionsTable.php` The table of DatabaseSessionStore; add it to the application's migrations:

```text
__construct(string $table = 'shirakaba_sessions')
up(Shirakaba\Migrations\Schema $schema): void
down(Shirakaba\Migrations\Schema $schema): void
```

### `Shirakaba\SessionDatabase\DatabaseSessionStore`

class · `session-database/src/DatabaseSessionStore.php` Keeps sessions in the application's database, so every instance behind a load balancer sees the same session and no instance needs a writable file system:

```text
__construct(Shirakaba\Database\Database $database, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, string $table = 'shirakaba_sessions')
load(Shirakaba\Core\Scope\RequestScope $scope, string $id): array<string, mixed>|null
save(Shirakaba\Core\Scope\RequestScope $scope, string $id, array<string, mixed> $data, int $lifetime): void
delete(Shirakaba\Core\Scope\RequestScope $scope, string $id): void
prune(Shirakaba\Database\Writer $db): int
```

## shirakaba/session-redis

### `Shirakaba\SessionRedis\RedisSessionStore`

class · `session-redis/src/RedisSessionStore.php` Keeps sessions in Redis, shared by every instance and removed by Redis when they expire, so no scheduled job is needed:

```text
__construct(Shirakaba\Redis\RedisClient $redis, Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, string $prefix = 'shirakaba:session:')
load(Shirakaba\Core\Scope\RequestScope $scope, string $id): array<string, mixed>|null
save(Shirakaba\Core\Scope\RequestScope $scope, string $id, array<string, mixed> $data, int $lifetime): void
delete(Shirakaba\Core\Scope\RequestScope $scope, string $id): void
```

## shirakaba/streaming

### `Shirakaba\Streaming\GeneratorStream`

class · `streaming/src/GeneratorStream.php` A read-only, non-seekable body that pulls chunks from an iterable as they are read (design/03-runtimes-and-scopes.md).

```text
__construct(iterable<string> $chunks)
__destruct(): void
adoptScope(Closure $closeScope): void
__toString(): string
close(): void
detach(): null
getSize(): int|null
tell(): int
eof(): bool
isSeekable(): bool
seek(int $offset, int $whence = 0): void
rewind(): void
isWritable(): bool
write(string $string): int
isReadable(): bool
read(int $length): string
getContents(): string
getMetadata(string|null $key = null): mixed
```

### `Shirakaba\Streaming\Sse`

class · `streaming/src/Sse.php` A Server-Sent Events response (text/event-stream).

```text
__construct(iterable<Shirakaba\Streaming\SseEvent|null> $events)
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Streaming\SseEvent`

class · `streaming/src/SseEvent.php` One Server-Sent Event.

```text
__construct(string $data, string|null $event = null, string|null $id = null, int|null $retry = null)
static json(mixed $data, string|null $event = null, string|null $id = null): Shirakaba\Streaming\SseEvent
encode(): string
```

### `Shirakaba\Streaming\SseResponse`

class · `streaming/src/SseResponse.php` Declares the events of a handler's Sse response (design/11-real-time-events.md), so API descriptions name each event and the type of its data:

```text
__construct(array<string, string> $events, string $description = '')
responseDescription(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Streaming\Streamed`

class · `streaming/src/Streamed.php` A response whose body is produced chunk by chunk, such as a large export:

```text
__construct(iterable<string> $chunks, string $contentType = 'application/octet…', int $status = 200, array<string, string> $headers = array{})
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

## shirakaba/template

### `Shirakaba\Template\Html`

class · `template/src/Html.php` Markup the application vouches for, printed without escaping in HTML templates and refused in text templates (design/12-mail-and-templates.md).

```text
__construct(string $markup)
```

### `Shirakaba\Template\Page`

class · `template/src/Page.php` An HTML page rendered from an `.html` template (design/12-mail-and-templates.md):

```text
static render(Shirakaba\Template\Templates $templates, string $name, object $data, string|null $locale = null, int|null $status = null): Shirakaba\Template\Page
static fromHtml(Shirakaba\Template\Html $html, int|null $status = null): Shirakaba\Template\Page
toResponse(Shirakaba\Core\Http\ResponseContext $context): Psr\Http\Message\ResponseInterface
static describeResponse(): Shirakaba\Core\Description\ResponseDescription
```

### `Shirakaba\Template\TemplateChecker`

class · `template/src/TemplateChecker.php` Finds template mistakes before a mail is sent (design/12-mail-and-templates.md): every template is parsed, and the templates declared with their data class are checked against it: each path must name public properties, printed values must be printable, conditions must test booleans, strings, lists or null, and for blocks must iterate lists (with item types from `list<T>` in PHPDoc).

```text
__construct(Shirakaba\Template\TemplateDirectory $directory)
check(array<string, class-string> $declared = array{}): list<string>
```

### `Shirakaba\Template\TemplateCommands`

class · `template/src/TemplateCommands.php` Registers `templates:check` (design/12-mail-and-templates.md), which parses every template and checks the declared ones against their data classes; it exits with 1 when it finds a problem, for CI:

```text
static register(Shirakaba\Console\ConsoleBuilder $cli, Closure $directory, array<string, class-string> $declared = array{}, string $prefix = ''): void
```

### `Shirakaba\Template\TemplateDirectory`

class · `template/src/TemplateDirectory.php` Where templates live (design/12-mail-and-templates.md).

```text
__construct(string $root)
find(string $name, string|null $locale = null): string|null
names(): list<string>
nameOf(string $path): string
```

### `Shirakaba\Template\TemplateError`

class · `template/src/TemplateError.php` A template could not be found, parsed or rendered.

```text
__construct(string $message, string $template = '', int $templateLine = 0, int $templateColumn = 0)
```

### `Shirakaba\Template\Templates`

class · `template/src/Templates.php` Renders templates from a directory with data from an object (design/12-mail-and-templates.md):

```text
__construct(Shirakaba\Template\TemplateDirectory $directory)
render(string $name, object $data, string|null $locale = null): string
exists(string $name, string|null $locale = null): bool
```

## shirakaba/time

### `Shirakaba\Time\FrozenClock`

class · `time/src/FrozenClock.php` A clock for tests: it reports the same instant until moved.

```text
nanoseconds(): int
sleep(int<1, max> $microseconds): void
__construct(DateTimeImmutable|string $now = '2026-01-01T00:00:00Z')
now(): DateTimeImmutable
set(DateTimeImmutable|string $now): void
advance(DateInterval|int|string $by): void
```

### `Shirakaba\Time\Ids`

class · `time/src/Ids.php` Time-ordered identifiers with independent random suffixes within a millisecond.

```text
__construct(Psr\Clock\ClockInterface $clock = Shirakaba\Time\SystemClock, Random\Randomizer $random = Random\Randomizer)
uuidV7(): string
ulid(): string
```

### `Shirakaba\Time\LocalDate`

class · `time/src/LocalDate.php` A calendar date without a time or timezone, such as a birthday or a due date (design/07-date-and-time.md).

```text
static of(int $year, int $month, int $day): Shirakaba\Time\LocalDate
static parse(string $value): Shirakaba\Time\LocalDate|null
static fromInstant(DateTimeInterface $instant, DateTimeZone $timezone): Shirakaba\Time\LocalDate
static today(Psr\Clock\ClockInterface $clock, DateTimeZone $timezone): Shirakaba\Time\LocalDate
atStartOfDay(DateTimeZone $timezone): DateTimeImmutable
addDays(int $days): Shirakaba\Time\LocalDate
dayOfWeek(): int<1, 7>
compare(Shirakaba\Time\LocalDate $other): int<-1, 1>
equals(Shirakaba\Time\LocalDate $other): bool
isBefore(Shirakaba\Time\LocalDate $other): bool
isAfter(Shirakaba\Time\LocalDate $other): bool
toString(): string
__toString(): string
```

### `Shirakaba\Time\MonotonicClock`

interface · `time/src/MonotonicClock.php` Elapsed time and interruptible worker pacing, independent of UTC adjustments.

```text
nanoseconds(): int
sleep(int<1, max> $microseconds): void
```

### `Shirakaba\Time\Rfc3339`

class · `time/src/Rfc3339.php` Strict RFC 3339 date-times (design/07-date-and-time.md): the input must carry an offset, and output is UTC.

```text
static parse(string $value): DateTimeImmutable|null
static format(DateTimeInterface $instant): string
```

### `Shirakaba\Time\SystemClock`

class · `time/src/SystemClock.php` The wall clock, always in UTC whatever php.ini's date.timezone says.

```text
now(): DateTimeImmutable
```

### `Shirakaba\Time\SystemMonotonicClock`

class · `time/src/SystemMonotonicClock.php`

```text
nanoseconds(): int
sleep(int<1, max> $microseconds): void
```

## shirakaba/trusted-proxy

### `Shirakaba\TrustedProxy\AllowedHosts`

class · `trusted-proxy/src/AllowedHosts.php` Answers 400 to requests for a host the application does not serve (design/03-runtimes-and-scopes.md):

```text
__construct(list<string> $hosts)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
allows(string $host): bool
```

### `Shirakaba\TrustedProxy\CanonicalOrigin`

class · `trusted-proxy/src/CanonicalOrigin.php` The origin the application is reached at, configured rather than taken from the request, for absolute URLs that must not depend on the Host header: links in e-mails, password-reset and confirmation URLs, OAuth redirect URIs.

```text
__construct(string $origin)
uri(): Psr\Http\Message\UriInterface
url(string $path, array<string, mixed> $query = array{}): string
__toString(): string
```

### `Shirakaba\TrustedProxy\ClientAddress`

class · `trusted-proxy/src/ClientAddress.php` The address of the client that sent the request, as determined by TrustedProxies.

```text
__construct(string $address)
static from(Psr\Http\Message\ServerRequestInterface $request): string|null
```

### `Shirakaba\TrustedProxy\ForwardedHeader`

enum · `trusted-proxy/src/ForwardedHeader.php` A forwarding header that the proxies in front of the application set or overwrite.

```text
static cases(): array<int, Shirakaba\TrustedProxy\ForwardedHeader::For|Shirakaba\TrustedProxy\ForwardedHeader::Forwarded|Shirakaba\TrustedProxy\ForwardedHeader::Host|Shirakaba\TrustedProxy\ForwardedHeader::Port|Shirakaba\TrustedProxy\ForwardedHeader::Proto>
```

### `Shirakaba\TrustedProxy\IpRange`

class · `trusted-proxy/src/IpRange.php` An IPv4 or IPv6 address or CIDR network.

```text
static parse(string $range): Shirakaba\TrustedProxy\IpRange
contains(string $address): bool
```

### `Shirakaba\TrustedProxy\TrustedProxies`

class · `trusted-proxy/src/TrustedProxies.php` Applies forwarding headers, but only from trusted proxies and only the headers named (design/03-runtimes-and-scopes.md):

```text
__construct(list<string> $proxies, list<Shirakaba\TrustedProxy\ForwardedHeader> $headers)
process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface
```

## shirakaba/validation

### `Shirakaba\Validation\Count`

class · `validation/src/Count.php` Limits the number of items in a list.

```text
__construct(int|null $min = null, int|null $max = null)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\DateRange`

class · `validation/src/DateRange.php` Limits a LocalDate or a DateTimeImmutable to fixed, inclusive bounds:

```text
__construct(string|null $notBefore = null, string|null $notAfter = null)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\Email`

class · `validation/src/Email.php` Requires a syntactically valid e-mail address (PHP's FILTER_VALIDATE_EMAIL).

```text
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\Length`

class · `validation/src/Length.php` Limits the length of a string in Unicode code points, as JSON Schema counts it.

```text
__construct(int|null $min = null, int|null $max = null)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\NotBlank`

class · `validation/src/NotBlank.php` Requires a string with at least one non-whitespace character.

```text
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\OneOf`

class · `validation/src/OneOf.php` Restricts a scalar to a fixed set of values.

```text
__construct(list<bool|float|int|string> $values)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\Pattern`

class · `validation/src/Pattern.php` Requires a string to match a regular expression somewhere, like JSON Schema's "pattern"; anchor it with ^ and $ to match the whole string.

```text
__construct(string $pattern, string $message = 'has an invalid…')
violation(mixed $value): string|null
keywords(): array<string, mixed>
```

### `Shirakaba\Validation\Range`

class · `validation/src/Range.php` Limits a number to an inclusive range.

```text
__construct(float|int|null $min = null, float|int|null $max = null)
violation(mixed $value): string|null
keywords(): array<string, mixed>
```
