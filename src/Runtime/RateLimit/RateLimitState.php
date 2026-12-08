<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\RateLimit;

use Psr\Http\Message\ResponseInterface;

/**
 * Rate limit counters reported by HubSpot on a response.
 * Every field is null when HubSpot did not send the matching header (OAuth apps receive fewer headers).
 */
final class RateLimitState
{
    public function __construct(
        public readonly ?int $dailyLimit = null,
        public readonly ?int $dailyRemaining = null,
        public readonly ?int $intervalMilliseconds = null,
        public readonly ?int $intervalLimit = null,
        public readonly ?int $intervalRemaining = null,
        public readonly ?int $secondlyLimit = null,
        public readonly ?int $secondlyRemaining = null,
    ) {
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        $int = static function (string $name) use ($response): ?int {
            $value = $response->getHeaderLine($name);

            return is_numeric($value) ? (int) $value : null;
        };

        return new self(
            dailyLimit: $int('X-HubSpot-RateLimit-Daily'),
            dailyRemaining: $int('X-HubSpot-RateLimit-Daily-Remaining'),
            intervalMilliseconds: $int('X-HubSpot-RateLimit-Interval-Milliseconds'),
            intervalLimit: $int('X-HubSpot-RateLimit-Max'),
            intervalRemaining: $int('X-HubSpot-RateLimit-Remaining'),
            secondlyLimit: $int('X-HubSpot-RateLimit-Secondly'),
            secondlyRemaining: $int('X-HubSpot-RateLimit-Secondly-Remaining'),
        );
    }

    public function isEmpty(): bool
    {
        return array_filter(get_object_vars($this), static fn ($v) => $v !== null) === [];
    }
}
