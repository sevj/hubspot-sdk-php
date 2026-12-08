<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Retry;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitPolicy;

/**
 * Decides whether RetryingClient may replay a request. Opt-in only.
 */
final class RetryPolicy
{
    /**
     * @param list<string> $methods HTTP methods considered safe to replay
     * @param list<string> $pathSuffixes POST paths that only read (search, batch/read) and are safe to replay
     */
    public function __construct(
        public readonly int $maxAttempts = 3,
        public readonly int $maxWaitSeconds = 10,
        public readonly array $methods = ['GET', 'HEAD'],
        public readonly array $pathSuffixes = ['/search', '/batch/read'],
        public readonly bool $retryServerErrors = true,
    ) {
    }

    /** Replays reads only, on short-window 429s and 502/503/504. Never on the daily limit. */
    public static function safe(): self
    {
        return new self();
    }

    /** Returns the delay in seconds before the next attempt, or null to stop. */
    public function delay(RequestInterface $request, ResponseInterface $response, int $attempt): ?int
    {
        if ($attempt >= $this->maxAttempts || !$this->isReplayable($request)) {
            return null;
        }

        $status = $response->getStatusCode();
        if ($status === 429) {
            $body = json_decode((string) $response->getBody(), true);
            $policy = RateLimitPolicy::fromPolicyName(is_array($body) && is_string($body['policyName'] ?? null) ? $body['policyName'] : null);
            if ($policy === RateLimitPolicy::Daily) {
                return null;
            }
            $header = $response->getHeaderLine('Retry-After');
            $wait = is_numeric($header) ? (int) $header : ($policy === RateLimitPolicy::Secondly ? 1 : 2 ** $attempt);
        } elseif ($this->retryServerErrors && in_array($status, [502, 503, 504], true)) {
            $wait = 2 ** ($attempt - 1);
        } else {
            return null;
        }

        return $wait <= $this->maxWaitSeconds ? max(0, $wait) : null;
    }

    private function isReplayable(RequestInterface $request): bool
    {
        if (in_array(strtoupper($request->getMethod()), $this->methods, true)) {
            return true;
        }
        $path = $request->getUri()->getPath();
        foreach ($this->pathSuffixes as $suffix) {
            if (str_ends_with($path, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
