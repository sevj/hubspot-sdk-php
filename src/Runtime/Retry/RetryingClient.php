<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Retry;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Optional PSR-18 decorator that replays requests allowed by a RetryPolicy.
 * Apps with their own throttling (queues, workers) should not use it.
 */
final class RetryingClient implements ClientInterface
{
    /** @var \Closure(int): void */
    private readonly \Closure $sleep;

    /** @param (\Closure(int): void)|null $sleep seconds; injectable for tests */
    public function __construct(
        private readonly ClientInterface $inner,
        private readonly RetryPolicy $policy = new RetryPolicy(),
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $attempt = 1;
        while (true) {
            $response = $this->inner->sendRequest($request);
            $delay = $response->getStatusCode() >= 400 ? $this->policy->delay($request, $response, $attempt) : null;
            if ($delay === null) {
                return $response;
            }
            ($this->sleep)($delay);
            if ($request->getBody()->isSeekable()) {
                $request->getBody()->rewind();
            }
            ++$attempt;
        }
    }
}
