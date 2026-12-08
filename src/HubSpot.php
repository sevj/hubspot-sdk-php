<?php

declare(strict_types=1);

namespace Sevj\HubSpot;

use Psr\Http\Client\ClientInterface;
use Sevj\HubSpot\Api\Versions;
use Sevj\HubSpot\Runtime\Auth\AccessToken;
use Sevj\HubSpot\Runtime\Auth\Authenticator;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;
use Sevj\HubSpot\Runtime\Response;
use Sevj\HubSpot\Runtime\Retry\RetryingClient;
use Sevj\HubSpot\Runtime\Retry\RetryPolicy;
use Sevj\HubSpot\Runtime\Transport;

/**
 * Unofficial HubSpot SDK entry point.
 *
 *     $hubspot = HubSpot::client($token);
 *     $contact = $hubspot->v2026_09()->crm()->contacts()->get('123', properties: ['email']);
 */
final class HubSpot
{
    use Versions;

    public function __construct(private readonly Transport $transport)
    {
    }

    /**
     * @param string|Authenticator $auth a private app / OAuth access token, or a custom authenticator
     * @param ClientInterface|null $httpClient any PSR-18 client (bring your own retry/throttling middleware); discovered when null
     * @param RetryPolicy|null $retry opt-in replay of safe requests (see RetryPolicy::safe()); off by default
     */
    public static function client(
        string|Authenticator $auth,
        ?ClientInterface $httpClient = null,
        ?RetryPolicy $retry = null,
        string $baseUri = Transport::DEFAULT_BASE_URI,
    ): self {
        if ($retry !== null) {
            $httpClient = new RetryingClient($httpClient ?? \Http\Discovery\Psr18ClientDiscovery::find(), $retry);
        }

        return new self(new Transport(
            is_string($auth) ? new AccessToken($auth) : $auth,
            $httpClient,
            baseUri: $baseUri,
        ));
    }

    public function transport(): Transport
    {
        return $this->transport;
    }

    /**
     * Rate limit counters after every response, to throttle before HubSpot answers 429.
     *
     * @param \Closure(RateLimitState, Response): void $listener
     */
    public function onResponse(\Closure $listener): self
    {
        $this->transport->onResponse($listener);

        return $this;
    }
}
