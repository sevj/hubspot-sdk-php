<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

/**
 * Where OAuth tokens live between requests: a database row per HubSpot account, a cache entry...
 * Implement it in your application; InMemoryTokenStore is for scripts and tests.
 */
interface TokenStore
{
    public function load(): ?OAuthToken;

    public function save(OAuthToken $token): void;
}
