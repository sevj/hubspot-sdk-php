<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

/** 403: the token lacks a scope or the account lacks access. */
class ForbiddenException extends ApiException
{
}
