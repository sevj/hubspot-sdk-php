<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

use Sevj\HubSpot\Runtime\RateLimit\RateLimitPolicy;

/**
 * 429. The SDK never retries on its own: inspect policy() and retryAfter(), then retry, requeue or give up.
 */
class RateLimitException extends ApiException
{
    public function policy(): RateLimitPolicy
    {
        $name = $this->body['policyName'] ?? null;

        return RateLimitPolicy::fromPolicyName(is_string($name) ? $name : null);
    }

    /**
     * Seconds to wait before retrying: the Retry-After header when present, otherwise an estimate
     * for short window limits. Null for the daily limit or when nothing sensible can be said.
     */
    public function retryAfter(): ?int
    {
        $header = $this->response->getHeaderLine('Retry-After');
        if (is_numeric($header)) {
            return max(0, (int) $header);
        }
        if ($header !== '' && ($date = strtotime($header)) !== false) {
            return max(0, $date - time());
        }

        return match ($this->policy()) {
            RateLimitPolicy::Secondly => 1,
            RateLimitPolicy::TenSecondlyRolling => (int) ceil(($this->rateLimitState()->intervalMilliseconds ?? 10_000) / 1000),
            default => null,
        };
    }
}
