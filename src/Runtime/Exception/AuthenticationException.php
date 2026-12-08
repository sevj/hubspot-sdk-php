<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

/** 401: missing, invalid or expired token. */
class AuthenticationException extends ApiException
{
}
