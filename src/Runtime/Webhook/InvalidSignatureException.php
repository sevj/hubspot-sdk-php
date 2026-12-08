<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Webhook;

use Sevj\HubSpot\Runtime\Exception\HubSpotException;

/** The request does not come from HubSpot (wrong signature, missing headers or stale timestamp). Answer 401. */
final class InvalidSignatureException extends \RuntimeException implements HubSpotException
{
}
