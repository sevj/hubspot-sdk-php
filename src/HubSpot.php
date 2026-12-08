<?php

declare(strict_types=1);

namespace Sevj\HubSpot;

use Psr\Http\Client\ClientInterface;
use Sevj\HubSpot\Api\Versions;
use Sevj\HubSpot\Runtime\Auth\AccessToken;
use Sevj\HubSpot\Runtime\Auth\Authenticator;
use Sevj\HubSpot\Runtime\Auth\NoAuth;
use Sevj\HubSpot\Runtime\Auth\OAuthToken;
use Sevj\HubSpot\Runtime\Auth\RefreshingOAuth;
use Sevj\HubSpot\Runtime\Auth\TokenStore;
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

    /**
     * Client for an OAuth app: the access token is refreshed before it expires and saved in $store.
     * Start by storing a token with exchangeAuthorizationCode().
     */
    public static function oauth(
        string $clientId,
        #[\SensitiveParameter] string $clientSecret,
        TokenStore $store,
        ?ClientInterface $httpClient = null,
        ?RetryPolicy $retry = null,
        string $baseUri = Transport::DEFAULT_BASE_URI,
    ): self {
        $tokens = self::client(new NoAuth(), $httpClient, baseUri: $baseUri)->latest()->auth()->oauth();
        $refresh = static fn (string $refreshToken): array => self::tokenResponse($tokens->createToken(
            clientId: $clientId,
            clientSecret: $clientSecret,
            grantType: 'refresh_token',
            refreshToken: $refreshToken,
        ));

        return self::client(new RefreshingOAuth($store, $refresh), $httpClient, $retry, $baseUri);
    }

    /**
     * Last step of the OAuth install flow: trades the ?code= HubSpot sent to your redirect URI for tokens,
     * and saves them in $store.
     */
    public static function exchangeAuthorizationCode(
        string $code,
        string $redirectUri,
        string $clientId,
        #[\SensitiveParameter] string $clientSecret,
        TokenStore $store,
        ?string $codeVerifier = null,
        ?ClientInterface $httpClient = null,
        string $baseUri = Transport::DEFAULT_BASE_URI,
    ): OAuthToken {
        $response = self::client(new NoAuth(), $httpClient, baseUri: $baseUri)->latest()->auth()->oauth()->createToken(
            clientId: $clientId,
            clientSecret: $clientSecret,
            code: $code,
            codeVerifier: $codeVerifier,
            grantType: 'authorization_code',
            redirectUri: $redirectUri,
        );
        $token = OAuthToken::fromTokenResponse(self::tokenResponse($response));
        $store->save($token);

        return $token;
    }

    /** @return array<string, mixed> */
    private static function tokenResponse(mixed $response): array
    {
        return is_array($response) ? $response : throw new \UnexpectedValueException('Unexpected HubSpot token response');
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
