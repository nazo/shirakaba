# Calling other servers

`shirakaba/http-client` is a PSR-18 client for calling servers you do not control: URLs from
other servers' documents, webhooks, object storage ([security](../design/09-security.md)).

```php
$client = new HttpClient(new HttpClientOptions(
    timeout: 10.0,
    maxResponseBytes: 1_000_000,
    prepare: static fn (RequestInterface $request): RequestInterface => $signer->sign($request),
));

$response = $client->in($scope)->sendRequest($factory->createRequest('GET', $actorUrl)
    ->withHeader('Accept', 'application/activity+json'));
```

What it guarantees:

- **No SSRF.** The client resolves the host itself, refuses it if any address is loopback,
  private, link-local (cloud metadata), or otherwise not globally routable, and connects only
  to the address it checked. Every redirect is checked the same way. Pass `allowAddress` to
  change the policy, for example to reach a local server in tests.
- **Bounded.** One `timeout` for the whole exchange, `connectTimeout` per connection,
  `maxResponseBytes` for the body, `maxRedirects` for redirects (0 returns them as they are).
- **Redirects like browsers**, dropping `Authorization` and `Cookie` when the origin changes.
- **Signing on every hop.** `prepare` runs on each request actually sent, after redirects, so
  an HTTP Signature always covers the request it travels with.
- **Tied to the request.** `in($scope)` stops the call when the request is cancelled or its
  deadline passes, and reports each request (`http.client.request`, without path or headers)
  to the request's observers.

Failures are PSR-18 exceptions: `RequestRefused` when nothing was sent (scheme, address,
redirect limit) and `NetworkError` otherwise, with `timedOut` and `tooLarge`.

## Replay a timeout without a network connection

Supply both a resolver and a transport to avoid DNS and socket calls. The client passes
the prepared request, the validated IP address and the remaining timeout to the transport.
This example consumes the entire budget on the test clock, so the client rejects the
response with a timeout.

```php
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Shirakaba\Http\Message\HttpFactory;
use Shirakaba\HttpClient\HttpClient;
use Shirakaba\HttpClient\HttpClientOptions;
use Shirakaba\HttpClient\NetworkError;
use Shirakaba\HttpClient\Resolver;
use Shirakaba\Time\FrozenClock;

$clock = new FrozenClock();
$factory = new HttpFactory();
$client = new HttpClient(
    new HttpClientOptions(timeout: 0.25),
    new class implements Resolver {
        public function resolve(string $host): array
        {
            return ['8.8.8.8'];
        }
    },
    monotonic: $clock,
    transport: static function (RequestInterface $request, string $address, float $remaining) use ($clock, $factory): ResponseInterface {
        $clock->sleep(250_000);

        return $factory->createResponse(200);
    },
);
try {
    $client->sendRequest($factory->createRequest('GET', 'https://example.org/'));
    self::fail('The response arrived too late.');
} catch (NetworkError $error) {
    self::assertTrue($error->timedOut);
}
```

To simulate a connection failure, throw `new NetworkError('offline', $request)` from the
transport. For a successful exchange, return a response with a body of known size.
