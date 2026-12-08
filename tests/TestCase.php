<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Sevj\HubSpot\HubSpot;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected MockClient $http;
    protected HubSpot $hubspot;

    protected function setUp(): void
    {
        $this->http = new MockClient();
        $this->hubspot = HubSpot::client('test-token', $this->http);
    }

    /** @param array<string, string> $headers */
    protected function queue(int $status, mixed $json = null, array $headers = []): void
    {
        $body = $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR);
        $this->http->addResponse(new Response($status, ['Content-Type' => 'application/json'] + $headers, $body));
    }

    protected function lastRequest(): RequestInterface
    {
        return $this->http->getLastRequest() ?: throw new \LogicException('no request sent');
    }

    /** @return list<RequestInterface> */
    protected function requests(): array
    {
        return $this->http->getRequests();
    }

    /** @return array<string, mixed> */
    protected static function contact(string $id, array $properties = []): array
    {
        return [
            'id' => $id,
            'properties' => $properties + ['email' => "{$id}@example.com", 'phone' => null],
            'createdAt' => '2026-11-02T10:15:30.123Z',
            'updatedAt' => '2026-11-03T08:00:00Z',
            'archived' => false,
        ];
    }
}
