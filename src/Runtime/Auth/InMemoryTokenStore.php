<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

final class InMemoryTokenStore implements TokenStore
{
    public function __construct(private ?OAuthToken $token = null)
    {
    }

    public function load(): ?OAuthToken
    {
        return $this->token;
    }

    public function save(OAuthToken $token): void
    {
        $this->token = $token;
    }
}
