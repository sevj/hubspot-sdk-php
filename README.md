# hubspot-php-sdk

**Unofficial** PHP SDK for HubSpot's date-versioned REST APIs (`/2026-09/`…).
Not affiliated with, endorsed or supported by HubSpot. "HubSpot" is a trademark of HubSpot, Inc.

```bash
composer require sevj/hubspot-php-sdk
```

The SDK talks HTTP through any PSR-18 client (Guzzle, Symfony HttpClient...). If your project has none,
`php-http/discovery` offers to install one.

Authenticate with a service key, a private app access token or an OAuth access token: all are bearer tokens.

```php
use Sevj\HubSpot\HubSpot;

$hubspot = HubSpot::client($privateAppToken);
$crm = $hubspot->v2026_09()->crm();

$contact = $crm->contacts()->get('123', properties: ['email', 'firstname']);
echo $contact->properties['email'];

foreach ($crm->deals()->listAll(limit: 100, properties: ['amount']) as $deal) {
    // pages are fetched lazily
}

$crm->objects('2-1234567')->create(['properties' => ['name' => 'Custom object']]);
```

### Prepared requests (send them yourself, e.g. concurrently)

Every API has `prepare()`: the same methods, returning a `PendingRequest` instead of calling HubSpot.
Send `$pending->request` (an authenticated PSR-7 request) with any client, then `parse()` the response into
exactly what the direct method returns, typed exceptions and `onResponse()` listeners included.

```php
use GuzzleHttp\Promise\Utils;

$guzzle = new GuzzleHttp\Client(['http_errors' => false]);
$promises = [];
foreach ($contactIds as $id) {
    $pending = $crm->contacts()->prepare()->get($id, properties: ['email']);
    $promises[$id] = $guzzle->sendAsync($pending->request)->then($pending->parse(...));
}
$contacts = Utils::unwrap($promises);   // [id => SimplePublicObjectWithAssociations]
```

### Files and imports

```php
use Sevj\HubSpot\Runtime\File;

$hubspot->latest()->files()->files()->upload(
    file: File::fromPath('/tmp/logo.png'),
    folderPath: '/marketing',
    options: ['access' => 'PUBLIC_INDEXABLE'],   // JSON fields accept arrays
);

$hubspot->latest()->crm()->imports()->create(
    files: [File::fromPath('/tmp/contacts.csv', contentType: 'text/csv')],
    importRequest: ['name' => 'Contacts import', /* ... */],
);
```

Files are streamed into the request, never fully loaded in memory. OAuth token calls use `new NoAuth()` as
authenticator.

### OAuth apps

```php
use Sevj\HubSpot\Runtime\Auth\TokenStore;

// 1. Install callback: trade the ?code= for tokens, saved in your TokenStore (one per HubSpot account).
HubSpot::exchangeAuthorizationCode($_GET['code'], $redirectUri, $clientId, $clientSecret, $store);

// 2. Afterwards: the access token is refreshed shortly before it expires and saved back in the store.
$hubspot = HubSpot::oauth($clientId, $clientSecret, $store);
```

Implement `TokenStore` (`load()` / `save()`) on top of your database or cache. Token calls go through the
date-versioned OAuth endpoint (`/oauth/v1` is deprecated by HubSpot on 2027-02-16).

### Webhook signatures

```php
use Sevj\HubSpot\Runtime\Webhook\InvalidSignatureException;
use Sevj\HubSpot\Runtime\Webhook\SignatureVerifier;

$verifier = new SignatureVerifier($clientSecret);
try {
    $verifier->verify($psrServerRequest);                                   // PSR-7
    // or: $verifier->verifyRaw($method, $fullUrl, $rawBody, $headers);     // any framework
} catch (InvalidSignatureException) {
    http_response_code(401);
    exit;
}
```

Signature v3 is checked whenever HubSpot sends it (with replay protection: 5 minutes), v1/v2 otherwise.
Behind a proxy or load balancer, pass the public URL HubSpot called: `verify($request, 'https://...')`.

## Versions

Each HubSpot release (March / September) gets its own namespace: `v2026_09()`, later `v2027_03()`.
`latest()` points to the newest one shipped by the installed SDK release. Pin a version in code that must not move.

## Rate limits

The SDK **never retries on its own**. It gives you what you need to handle 429s your way:

```php
use Sevj\HubSpot\Runtime\Exception\RateLimitException;

try {
    $crm->contacts()->create($input);
} catch (RateLimitException $e) {
    $e->policy();       // RateLimitPolicy::Daily | TenSecondlyRolling | Secondly
    $e->retryAfter();   // seconds, null for the daily limit
    $e->request;        // the PSR-7 request, to requeue it
}

// Counters on every response, to slow down before hitting the limit
$hubspot->onResponse(fn (RateLimitState $s) => $throttler->update($s->intervalRemaining));
```

Proactive throttling is not the SDK's job either: decorate the PSR-18 client you pass in
(the decorator sees every request, so it can use a separate bucket for `/search` endpoints):

```php
final class ThrottledClient implements ClientInterface
{
    public function __construct(private ClientInterface $inner, private YourLimiter $limiter) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->limiter->waitFor(str_ends_with($request->getUri()->getPath(), '/search') ? 'search' : 'default');

        return $this->inner->sendRequest($request);
    }
}

$hubspot = HubSpot::client($token, new ThrottledClient($psr18, $limiter));
```

Bring your own PSR-18 client (with its own retry middleware), or opt in to the bundled one, which only replays
reads (GET, search, batch read) on short-window limits and 502/503/504:

```php
$hubspot = HubSpot::client($token, retry: RetryPolicy::safe());
```

## How it is built

- `src/Runtime/`: hand-written core (transport, auth, errors, pagination, retry).
- `src/Api/V*/`: **generated** from HubSpot's OpenAPI specs. Do not edit; change the generator or `generator/overrides.php`.

```bash
generator/bin/fetch-specs 2026-09        # downloads specs into specs-cache/ (git-ignored, never committed)
generator/bin/generate 2026-09           # regenerates src/Api/V2026_09 (all specs)
vendor/bin/phpunit
```

HubSpot's specs are not licensed for redistribution: they stay out of this repository, and generated code
does not copy their descriptions.

## Maintenance

- **CI** (`.github/workflows/ci.yml`): PHPUnit on PHP 8.2–8.5 (plus lowest dependencies), PHPStan level 6, and a check
  that `src/Api` is exactly what the generator produces from the specs pinned in `specs.lock.json`.
- **Weekly specs update** (`.github/workflows/specs-update.yml`): re-fetches HubSpot's specs, adds new date versions,
  regenerates and opens a pull request with the spec changes, oasdiff breaking changes and the PHP API diff with a
  suggested release level. The PR is a draft when the generator needs new entries in `generator/overrides.php`.

Repository setup for the weekly job: allow GitHub Actions to create pull requests (Settings → Actions → General), and
add a `SPECS_UPDATE_TOKEN` secret (fine-grained token, contents + pull requests: write) so CI runs on the PRs it opens.

Release levels: new HubSpot version or added methods → minor; renamed/removed methods or a dropped HubSpot version →
major (keep old method names through `overrides.php` to avoid a major when a spec fix renames something).
