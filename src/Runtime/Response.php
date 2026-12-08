<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Psr\Http\Message\ResponseInterface;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;

final class Response
{
    public function __construct(public readonly ResponseInterface $psr)
    {
    }

    public function status(): int
    {
        return $this->psr->getStatusCode();
    }

    /** @return array<mixed> */
    public function json(): array
    {
        $body = (string) $this->psr->getBody();
        if ($body === '') {
            return [];
        }

        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [$data];
    }

    /**
     * The decoded JSON body when it is an object.
     *
     * @return array<string, mixed>
     */
    public function object(): array
    {
        /** @var array<string, mixed> $data a JSON object decodes to string keys */
        $data = $this->json();

        return $data;
    }

    /** The decoded JSON body, whatever its type. */
    public function decoded(): mixed
    {
        $body = (string) $this->psr->getBody();

        return $body === '' ? null : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    public function rateLimit(): RateLimitState
    {
        return RateLimitState::fromResponse($this->psr);
    }
}
