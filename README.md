# hubspot-php-sdk

**Unofficial** PHP SDK for HubSpot's date-versioned REST APIs (`/2026-09/`…).
Not affiliated with, endorsed or supported by HubSpot. "HubSpot" is a trademark of HubSpot, Inc.

```bash
composer require sevj/hubspot-php-sdk
```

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
