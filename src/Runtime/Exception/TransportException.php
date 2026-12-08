<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

/** The request never got an HTTP response (network failure, DNS, timeout...). */
final class TransportException extends \RuntimeException implements HubSpotException
{
}
