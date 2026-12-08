<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

use Psr\Http\Message\RequestInterface;

/**
 * Bearer token: a private app access token, or an OAuth access token managed by the caller.
 */
final class AccessToken implements Authenticator
{
    public function __construct(private readonly string $token)
    {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        return $request->withHeader('Authorization', 'Bearer ' . $this->token);
    }
}
