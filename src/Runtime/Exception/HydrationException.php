<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

/** A response did not match the shape the generated model expects (usually a spec inaccuracy). */
final class HydrationException extends \UnexpectedValueException implements HubSpotException
{
    /** @param array<mixed> $data */
    public function __construct(public readonly string $modelClass, public readonly array $data, \Throwable $previous)
    {
        parent::__construct(sprintf('Cannot build %s from the response: %s', $modelClass, $previous->getMessage()), 0, $previous);
    }
}
