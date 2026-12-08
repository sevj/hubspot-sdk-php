<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Sevj\HubSpot\Runtime\Auth\Authenticator;
use Sevj\HubSpot\Runtime\Exception\ApiException;
use Sevj\HubSpot\Runtime\Exception\TransportException;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;

/**
 * Sends requests to HubSpot. Shared by every generated API class.
 * It does not retry: plug a retrying PSR-18 client in, or use Retry\RetryingClient.
 */
final class Transport
{
    public const DEFAULT_BASE_URI = 'https://api.hubapi.com';

    private readonly ClientInterface $client;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;

    /** @var list<\Closure(RateLimitState, Response): void> */
    private array $responseListeners = [];

    public function __construct(
        private readonly Authenticator $authenticator,
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        private readonly string $baseUri = self::DEFAULT_BASE_URI,
        private readonly string $userAgent = 'sevj-hubspot-php-sdk',
    ) {
        $this->client = $client ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    /**
     * Called after every HTTP response, errors included, before any exception is thrown.
     *
     * @param \Closure(RateLimitState, Response): void $listener
     */
    public function onResponse(\Closure $listener): void
    {
        $this->responseListeners[] = $listener;
    }

    /**
     * Builds and sends a request.
     *
     * @param array<string, mixed> $query null values are dropped
     * @param mixed $body a Model, an array, a string (text/plain) or null
     * @param string $contentType one of the Body::* content types
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null, string $contentType = Body::JSON): Response
    {
        return $this->send($this->build($method, $path, $query, $body, $contentType));
    }

    /**
     * Builds an authenticated request without sending it.
     *
     * @param array<string, mixed> $query null values are dropped
     * @param mixed $body a Model, an array, a string (text/plain) or null
     * @param string $contentType one of the Body::* content types
     */
    public function build(string $method, string $path, array $query = [], mixed $body = null, string $contentType = Body::JSON): RequestInterface
    {
        $request = $this->requestFactory
            ->createRequest($method, rtrim($this->baseUri, '/') . $path . Query::build($query))
            ->withHeader('Accept', 'application/json, */*;q=0.5')
            ->withHeader('User-Agent', $this->userAgent);

        if ($body !== null) {
            [$stream, $type] = Body::encode($body, $contentType, $this->streamFactory);
            $request = $request->withHeader('Content-Type', $type)->withBody($stream);
        }

        return $this->authenticator->authenticate($request);
    }

    public function send(RequestInterface $request): Response
    {
        try {
            $psr = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new TransportException($e->getMessage(), 0, $e);
        }

        return $this->handle($request, $psr);
    }

    /**
     * Processes a response to a request built by this transport, whoever sent it: runs the onResponse()
     * listeners, then throws a typed ApiException for error statuses.
     */
    public function handle(RequestInterface $request, ResponseInterface $psr): Response
    {
        $response = new Response($psr);
        if ($this->responseListeners !== []) {
            $state = $response->rateLimit();
            foreach ($this->responseListeners as $listener) {
                $listener($state, $response);
            }
        }

        if ($psr->getStatusCode() >= 400) {
            throw ApiException::fromResponse($request, $psr);
        }

        return $response;
    }
}
