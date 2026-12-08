<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

use Psr\Http\Message\RequestInterface;

/**
 * OAuth bearer authentication that refreshes the access token shortly before it expires and saves the
 * new token in the TokenStore. Built by HubSpot::oauth(), which wires the refresh to the token endpoint
 * of the latest generated API version.
 *
 * Several processes may refresh at the same time; each saves a valid token, so the race is harmless as
 * long as HubSpot keeps old refresh tokens valid (lock in your TokenStore if your setup needs more).
 */
final class RefreshingOAuth implements Authenticator
{
    /**
     * @param \Closure(string $refreshToken): array<string, mixed> $refresh calls HubSpot's token endpoint
     * @param int $marginSeconds refresh this long before expiry
     */
    public function __construct(
        private readonly TokenStore $store,
        private readonly \Closure $refresh,
        private readonly int $marginSeconds = 60,
    ) {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        return $request->withHeader('Authorization', 'Bearer ' . $this->token()->accessToken);
    }

    /** The current token, refreshed if needed. */
    public function token(): OAuthToken
    {
        $token = $this->store->load() ?? throw new \LogicException('No OAuth token stored: exchange an authorization code first (HubSpot::exchangeAuthorizationCode())');
        if ($token->expiresWithin($this->marginSeconds)) {
            $token = $this->refreshNow($token);
        }

        return $token;
    }

    /** Forces a refresh, e.g. after a 401 because the token was revoked or rotated elsewhere. */
    public function refreshNow(?OAuthToken $current = null): OAuthToken
    {
        $current ??= $this->store->load() ?? throw new \LogicException('No OAuth token stored');
        $token = OAuthToken::fromTokenResponse(($this->refresh)($current->refreshToken), $current->refreshToken);
        $this->store->save($token);

        return $token;
    }
}
