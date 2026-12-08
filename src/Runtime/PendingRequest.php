<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A HubSpot call built but not sent: send $request with your own client (concurrently, through a queue...)
 * and give the response to parse() to get the typed result, exactly as the direct method would return it.
 *
 *     $pending = $hubspot->latest()->crm()->contacts()->prepare()->search($query);
 *     $promise = $guzzle->sendAsync($pending->request)->then($pending->parse(...));
 *
 * The request is already authenticated. Build it shortly before sending: an OAuth token is only refreshed
 * when the request is built.
 *
 * @template T
 */
final class PendingRequest
{
    /** @param \Closure(Response): T $hydrate */
    public function __construct(
        public readonly RequestInterface $request,
        private readonly Transport $transport,
        private readonly \Closure $hydrate,
    ) {
    }

    /**
     * Turns HubSpot's response into the typed result. Runs the onResponse() listeners and throws the SDK's
     * typed exceptions (RateLimitException, NotFoundException...) on error statuses, so a client configured
     * to throw on 4xx/5xx can hand its exception's response to parse() as well.
     *
     * @return T
     */
    public function parse(ResponseInterface $response): mixed
    {
        return ($this->hydrate)($this->transport->handle($this->request, $response));
    }

    /**
     * Sends with the SDK's own client.
     *
     * @return T
     */
    public function send(): mixed
    {
        return ($this->hydrate)($this->transport->send($this->request));
    }
}
