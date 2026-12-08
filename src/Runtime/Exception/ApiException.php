<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Exception;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;

/**
 * HubSpot answered with an error status. Subclasses narrow it down by status code.
 */
class ApiException extends \RuntimeException implements HubSpotException
{
    /** @param array<string, mixed>|null $body decoded JSON error body, if any */
    final public function __construct(
        string $message,
        public readonly RequestInterface $request,
        public readonly ResponseInterface $response,
        public readonly ?array $body,
    ) {
        parent::__construct($message, $response->getStatusCode());
    }

    public static function fromResponse(RequestInterface $request, ResponseInterface $response): self
    {
        $raw = (string) $response->getBody();
        $body = json_decode($raw, true);
        $body = is_array($body) ? $body : null;
        $status = $response->getStatusCode();
        $message = sprintf('HubSpot API error %d on %s %s', $status, $request->getMethod(), $request->getUri()->getPath());
        if (is_string($body['message'] ?? null)) {
            $message .= ': ' . $body['message'];
        }

        $class = match (true) {
            $status === 429 => RateLimitException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => ForbiddenException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 400, $status === 422 => ValidationException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class($message, $request, $response, $body);
    }

    public function statusCode(): int
    {
        return $this->response->getStatusCode();
    }

    /** HubSpot's error category, e.g. VALIDATION_ERROR, OBJECT_NOT_FOUND. */
    public function category(): ?string
    {
        return is_string($this->body['category'] ?? null) ? $this->body['category'] : null;
    }

    /** Give this to HubSpot support when reporting a problem. */
    public function correlationId(): ?string
    {
        return is_string($this->body['correlationId'] ?? null) ? $this->body['correlationId'] : null;
    }

    /** @return list<array<string, mixed>> */
    public function errors(): array
    {
        return array_values(array_filter((array) ($this->body['errors'] ?? []), 'is_array'));
    }

    public function rateLimitState(): RateLimitState
    {
        return RateLimitState::fromResponse($this->response);
    }
}
