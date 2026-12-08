<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

use Psr\Http\Message\RequestInterface;

/**
 * No Authorization header: for the OAuth token endpoints, which authenticate with client credentials in the body.
 *
 *     $oauth = HubSpot::client(new NoAuth())->latest()->auth()->oauth();
 *     $tokens = $oauth->createToken(grantType: 'authorization_code', code: $code, clientId: ..., clientSecret: ..., redirectUri: ...);
 */
final class NoAuth implements Authenticator
{
    public function authenticate(RequestInterface $request): RequestInterface
    {
        return $request;
    }
}
