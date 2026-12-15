# Authentication, sessions, outgoing requests and rate limits

Security-relevant code that other frameworks take from libraries is written here, small and
tested for the attacks that matter, because the dependency policy limits third-party runtime
libraries ([principles](01-principles.md)). This document covers the packages whose main job is
security. Header injection, path decoding and Host handling are covered in
[HTTP messages](02-http-messages.md), [routing](04-routing-and-handlers.md) and
[runtimes](03-runtimes-and-scopes.md).

## Bearer tokens and JWT

`shirakaba/auth` provides the `BearerAuthentication` middleware, the `TokenVerifier` interface and
the `#[Authenticated]` extractor.

- The middleware verifies an `Authorization: Bearer` credential if present and registers the
  principal in the request scope. An invalid token is a 401 with `WWW-Authenticate: Bearer` and
  `error="invalid_token"` (RFC 6750). A missing token is not an error by itself: handlers that need
  a principal declare `#[Authenticated] User $user`, which answers 401 when there is none.
- The extractor describes itself with the source `bearer`, so OpenAPI documents the security
  requirement and the 401.
- `TokenVerifier::verify(string $token, RequestScope $scope)` receives the request's scope, so a
  verifier that looks tokens up (opaque tokens in the database) uses the request's connection.
  `BearerAuthentication::challenge()` is public for middleware that authenticates another way and
  answers 401 the same way.

`JwtVerifier` is a minimal implementation built only on `hash_hmac`, `hash_equals` and ext-openssl:

- algorithms HS256, RS256 and ES256 only. The algorithm comes from the configured key, never from
  the token (the header must match it), which rules out algorithm confusion and `none`;
- keys are selected by `kid` when keys have IDs; a `crit` header is rejected, since no extensions are
  supported;
- `exp` is required by default, `nbf` and `iat` are checked, a small leeway absorbs clock skew, and
  the clock is injectable; issuer and audience are checked when configured;
- base64url decoding is strict, and the header and claims must be JSON objects.

The tests cover signature tampering, algorithm confusion, `none`, expired and premature tokens, and
wrong issuers and audiences. Token issuing is out of scope; applications that need JWE, other
algorithms or JWKS fetching implement `TokenVerifier` with a library of their choice.

## Several authentication mechanisms

An application may authenticate in more than one way: sessions for its pages, bearer tokens for
its API, a second kind of token for partner applications. Each mechanism is middleware with a name
(`BearerAuthentication(..., name: 'partners')`, `SessionAuthentication(..., name: 'session')`), and
`Authentication` records the principal together with that name.

- **One principal per request.** A request is made on behalf of one party. Holding two principals
  at once, such as a user and the client acting for them, is delegation, which is not modelled.
- **Conflicts are refused, not resolved by order.** Mechanisms register through
  `Authentication::register()`, which answers 400 when another mechanism already registered a
  principal. Before, the bearer middleware replaced a session principal while the session middleware
  kept a bearer one, so the winner depended on the order of the middleware and nothing said so.
- **Routes name the mechanism when the type does not.** `#[Authenticated] Partner $partner` already
  refuses a principal of another class with 403. When two mechanisms produce the same class,
  `#[Authenticated(via: 'partners')]` accepts only that mechanism and answers 401 to the others,
  as if no credential had been sent; a nullable parameter treats them as anonymous. The required
  mechanism is part of the parameter description, so route listings show it and OpenAPI carries it
  as `x-shirakaba-authentication`.
- **Separate token kinds live in separate groups.** A bearer middleware answers 401 to a token its
  verifier does not know, so two of them cannot share a route; put each on the route group of the
  application it serves.

`realm` stays what it was: the realm of the `WWW-Authenticate` challenge, not a mechanism.

## Authorization

Authentication says who sent a request; authorization says whether they may do this to that
resource. Laravel's gates and policies and Symfony's voters run when a handler calls them, so a
handler that forgets the call looks like any other. Shirakaba ties the check to getting the resource.

- **One `Policy` per operation.** `EditOrder::find($key, $principal, $scope)` loads the resource a
  route key names within what the principal may see, and `allows($principal, $resource)` decides.
  A policy is built with `new` and takes services from the request scope, as `TokenVerifier` does.
  Its methods take `object`, since the principal is whatever authenticated the request; a policy
  checks the class with `instanceof`, and PHPStan reports a property read that skipped it. Class
  generics were tried first, but the extractor cannot know a principal's type statically, so it
  could not call a generic policy without a cast.
- **`#[Authorize(EditOrder::class)] Order $order`** is the only way the handler receives the order:
  without the attribute the parameter has no source and the build fails. It answers 401 without a
  principal, 404 when the policy finds nothing (another tenant's resource looks missing), and 403
  when it refuses. It requires a principal, so it also declares the route's access; the policy is
  part of the parameter description, and OpenAPI lists it as `x-shirakaba-policy` with the 403 and
  404 responses.
- **`Permit<Order, EditOrder>`** is proof that the policy ran. Its constructor is private and only
  `Permit::check()` creates one, after the policy allows it, so an application service that takes a
  `Permit` cannot be called without the check; PHPStan's generics keep a permit of one operation
  from standing in for another. `#[Authorize(EditOrder::class)] Permit $permit` hands one to the
  handler. Whether services require permits is the application's choice; the ORM does not, since
  applications without per-resource authorization would pay for it.
- **The permit's type is checked twice.** PHPStan accepts a `Permit` without type arguments
  wherever any `Permit<...>` is expected, and reads no `@param` on closures, so a permit from one
  policy could open a service that requires another. `PermitArgumentRule` reports a permit whose
  policy is unknown passed to a parameter that names one, and `AuthorizePermitRule` reports an
  `#[Authorize]` permit whose `@param` names another policy than the attribute, or that sits in a
  closure. A handler that passes a permit on is therefore a method or a function.
- **Guarded fields.** A handler can still skip `#[Authorize]`, load the order with the ORM and
  change it; the route then lacks its policy and nothing reports it before a test that calls it as
  the wrong principal. Requiring a permit for every write to an entity some policy finds was
  rejected: operations without a policy, such as a reminder any member may send, would need one.
  The operation shows in what it changes, so a policy lists the fields it guards, `#[Guards('status')]`,
  and `GuardedFieldRule` reports `Entities::change()` and `Entities::patch()` that set them on an
  entity that did not come through a policy listing them: an `#[Authorize]` parameter, a permit's
  `resource`, or a variable assigned one in the same function or one around it. The resource is
  the class `find()` declares. The attribute does nothing at run time; the check is static and
  follows neither arguments into other functions nor raw SQL, which the tenant rules cover.

## Secrets and configuration

`Secret` (`shirakaba/core`) holds a credential so that it cannot reach a response, a log or an
error by accident. It has no `__toString()`, so concatenating one is a PHP error that PHPStan
reports at the line; `var_dump()` and `print_r()` show `[secret]`; `serialize()` throws; and the
value lives in a closure, so `json_encode()`, `var_export()` and stack traces see nothing. Only
`reveal()` returns it, and `equals()` compares a presented credential in constant time. Redacting
in `__toString()` was rejected: it would hide the leak instead of reporting it.

`RevealedSecretRule` reports `reveal()` whose value goes straight into a response value, an
exception, a PSR-3 log call or `echo`, including through concatenation and `sprintf()` in the
argument. It does not follow variables or functions; the type does most of the work.

`Env` reads environment variables once, in the wiring: `string()`, `int()`, `bool()` and
`secret()` fail at start-up with the variable's name when it is missing or malformed. Handlers and
services receive values, not `Env`.

## Sessions and CSRF

`shirakaba/session` keeps sessions in the request scope and never uses PHP's `session_*` functions,
so they are safe under worker runtimes.

- After session loading, `SessionAuthentication` resolves a stored ID against current account data
  and registers an `Authentication` for this request. Missing and revoked accounts stay anonymous.
  A request that is already authenticated another way is refused ([several mechanisms](#several-authentication-mechanisms)).
- Cookies default to `Secure`, `HttpOnly` and `SameSite=Lax`. `regenerate()` at login and
  `invalidate()` at logout replace the session ID and the CSRF token, which prevents session fixation.
- `SessionMiddleware` requires a CSRF decision because browsers attach cookies automatically.
  It runs the policy after loading the session and before handing the request to the application.
  An application with equivalent protection elsewhere can pass `CsrfProtection::none($reason)`.
  A blank explanation throws `InvalidArgumentException`.
- `CsrfProtection` rejects cross-site state changes using `Sec-Fetch-Site` and `Origin` against the
  configured origins.
- Stores: `DatabaseSessionStore` (`shirakaba/session-database`) keys rows by the SHA-256 hash of the
  session ID, so reading the table does not hand out live sessions, and saves outside transactions so
  a request that rolls back keeps its session. `RedisSessionStore` (`shirakaba/session-redis`) answers
  503 when Redis cannot be reached rather than starting an empty session. `FileSessionStore` writes
  files readable only by their owner. Session data is JSON, never `serialize()`; `Session::set()` and
  `flash()` take a recursive JSON value type, so storing an object is a PHPStan error rather than a
  value that comes back as an array.

## Calling other servers

Applications call other servers: object storage, webhooks, and federated protocols whose URLs come
from other servers' documents. A URL chosen by someone else can point at loopback, the private network
or a cloud metadata endpoint (SSRF), answer slowly, send an endless body or redirect somewhere worse.
The checks must use the address actually connected to: checking a name and letting the transport
resolve it again allows DNS rebinding.

`shirakaba/http-client` provides `HttpClient`, a PSR-18 client on ext-curl, so signing libraries and
SDKs remain usable.

- The client resolves every host itself and checks every address; one refused address refuses the
  host. curl is then pinned to a checked address (`CURLOPT_RESOLVE`). By default only globally
  routable addresses are allowed (RFC 6890, with IPv4-mapped, NAT64 and compatible IPv6 judged by the
  embedded IPv4); `allowAddress` replaces the policy. Only http and https are allowed, and proxies
  from the environment are ignored.
- Redirects are followed by the client, not curl, up to `maxRedirects`, each hop resolved and checked
  again. 303, and 301/302 after POST, become GET without a body. `Authorization`, `Cookie` and
  `Proxy-Authorization` are dropped when the origin changes.
- `prepare` runs on every request sent, each redirect included, so signatures (HTTP Message
  Signatures, RFC 9421) cover the request actually sent.
- Tests can inject a transport closure and a resolver. The closure receives the prepared
  request, the checked address and the remaining seconds. It returns a buffered PSR-7 response
  of known size or throws `NetworkError`. Cancellation before or during the exchange produces
  `CallCancelled` and an observer event. Redirects still go through the address policy.
- One `timeout` covers the whole exchange, redirects included; `connectTimeout` limits each
  connection; `maxResponseBytes` aborts the transfer as soon as more arrives. Responses are buffered in
  memory up to that limit.
- `$client->in($scope)` binds the client to a request: it stops when the request is cancelled or its
  deadline passes, and reports an event for every request sent, without path, query or headers.
- Failures are PSR-18 exceptions: `RequestRefused` (nothing was sent to the refused target) and
  `NetworkError` (with `timedOut` and `tooLarge`).

Tests that call a local server allow its address explicitly with `allowAddress`.

## Rate limits

Public endpoints need limits: sign-in attempts per address and per account, sign-ups per address,
posts per user, deliveries per remote server. A limit must hold across processes and servers, be
testable with a frozen clock, answer with a standard 429 and appear in the API description.

- `shirakaba/rate-limit`'s `RateLimiter` applies fixed windows: at most `limit` hits per `seconds` for
  each name and key. Fixed windows need one counter per window and one atomic upsert per hit; the
  price is that a client can make up to twice the limit across a window boundary, which is acceptable
  for abuse protection. Smoother algorithms can be added behind the same API.
- Limits are declared per route as middleware, `$limiter->limit($name, $limit, $seconds, $key)`,
  keyed by `RateKey::address()` (the client address from `shirakaba/trusted-proxy`, else
  `REMOTE_ADDR`), `RateKey::subject($id)` (the authenticated principal; anonymous requests are not
  counted) or `RateKey::custom()`. Handlers decide others with `hit()` or `attempt()`.
- Exceeding a limit throws `TooManyRequests`: a 429 with `Retry-After`, the IETF `RateLimit` and
  `RateLimit-Policy` headers and the problem code `rate-limited`. Route limits add the RateLimit
  headers to successful responses too, and declare the 429 so OpenAPI lists it.
- `DatabaseRateLimitStore` counts in one table shared by every process, with one upsert per hit on the
  request's connection. It refuses to count inside a transaction, whose rollback would undo the hit (a
  failed sign-in must still count). `prune()` deletes expired windows from a scheduled job. Keys are
  stored as SHA-256 digests, so addresses and user names are not kept in the table.
  `InMemoryRateLimitStore` serves tests.
