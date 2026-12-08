<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Sevj\HubSpot\HubSpot;
use Sevj\HubSpot\Runtime\Auth\InMemoryTokenStore;
use Sevj\HubSpot\Runtime\Auth\OAuthToken;

final class OAuthTest extends TestCase
{
    private MockClient $http;

    protected function setUp(): void
    {
        $this->http = new MockClient();
    }

    private function json(array $data): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testExpiringTokenIsRefreshedSavedAndUsed(): void
    {
        $store = new InMemoryTokenStore(new OAuthToken('old-access', 'refresh-1', new \DateTimeImmutable('+30 seconds')));
        $this->http->addResponse($this->json(['access_token' => 'new-access', 'refresh_token' => 'refresh-2', 'expires_in' => 1800, 'token_type' => 'bearer']));
        $this->http->addResponse($this->json(['id' => '1']));

        HubSpot::oauth('client-id', 'client-secret', $store, $this->http)->latest()->crm()->contacts()->get('1');

        [$refresh, $call] = $this->http->getRequests();
        self::assertSame('/oauth/2026-09/token', $refresh->getUri()->getPath(), 'uses the date-versioned endpoint, not /oauth/v1 (deprecated)');
        parse_str((string) $refresh->getBody(), $form);
        self::assertSame(['client_id' => 'client-id', 'client_secret' => 'client-secret', 'grant_type' => 'refresh_token', 'refresh_token' => 'refresh-1'], $form);
        self::assertFalse($refresh->hasHeader('Authorization'));

        self::assertSame('Bearer new-access', $call->getHeaderLine('Authorization'));
        self::assertSame('new-access', $store->load()?->accessToken);
        self::assertSame('refresh-2', $store->load()?->refreshToken);
    }

    public function testValidTokenIsNotRefreshed(): void
    {
        $store = new InMemoryTokenStore(new OAuthToken('access', 'refresh', new \DateTimeImmutable('+20 minutes')));
        $this->http->addResponse($this->json(['id' => '1']));

        HubSpot::oauth('id', 'secret', $store, $this->http)->latest()->crm()->contacts()->get('1');

        self::assertCount(1, $this->http->getRequests());
        self::assertSame('Bearer access', $this->http->getLastRequest()->getHeaderLine('Authorization'));
    }

    public function testRefreshTokenIsKeptWhenHubSpotDoesNotReturnOne(): void
    {
        $token = OAuthToken::fromTokenResponse(['access_token' => 'a', 'expires_in' => 60], 'kept', new \DateTimeImmutable('2026-01-01T00:00:00Z'));

        self::assertSame('kept', $token->refreshToken);
        self::assertSame('2026-01-01T00:01:00+00:00', $token->expiresAt->format(DATE_ATOM));
    }

    public function testExchangeAuthorizationCodeStoresTheTokens(): void
    {
        $store = new InMemoryTokenStore();
        $this->http->addResponse($this->json(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 1800]));

        HubSpot::exchangeAuthorizationCode('the-code', 'https://app.example/callback', 'id', 'secret', $store, httpClient: $this->http);

        parse_str((string) $this->http->getLastRequest()->getBody(), $form);
        self::assertSame('authorization_code', $form['grant_type']);
        self::assertSame('the-code', $form['code']);
        self::assertSame('https://app.example/callback', $form['redirect_uri']);
        self::assertSame('r', $store->load()?->refreshToken);
    }

    public function testTokenRoundTripsThroughStorageArrays(): void
    {
        $token = new OAuthToken('a', 'r', new \DateTimeImmutable('2026-12-08T10:00:00+00:00'));

        self::assertEquals($token, OAuthToken::fromArray($token->toArray()));
    }
}
