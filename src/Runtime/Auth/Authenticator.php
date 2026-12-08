<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

use Psr\Http\Message\RequestInterface;

interface Authenticator
{
    public function authenticate(RequestInterface $request): RequestInterface;
}
