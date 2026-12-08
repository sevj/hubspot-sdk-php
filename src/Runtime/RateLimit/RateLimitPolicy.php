<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\RateLimit;

/**
 * Which HubSpot limit was hit, from the "policyName" of a 429 response.
 */
enum RateLimitPolicy: string
{
    case Daily = 'DAILY';
    case TenSecondlyRolling = 'TEN_SECONDLY_ROLLING';
    case Secondly = 'SECONDLY';
    case Unknown = 'UNKNOWN';

    public static function fromPolicyName(?string $name): self
    {
        return self::tryFrom(strtoupper((string) $name)) ?? self::Unknown;
    }

    /** A short window limit: waiting a few seconds is enough. */
    public function isShortWindow(): bool
    {
        return $this === self::TenSecondlyRolling || $this === self::Secondly;
    }
}
