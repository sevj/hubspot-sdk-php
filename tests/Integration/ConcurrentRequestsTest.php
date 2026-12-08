<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests\Integration;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Promise\Utils;
use Psr\Http\Message\ResponseInterface;
use Sevj\HubSpot\Runtime\Exception\NotFoundException;

/**
 * Prepared requests sent concurrently with the application's own client (Guzzle here), the way an
 * application that parallelizes HubSpot calls uses the SDK.
 */
final class ConcurrentRequestsTest extends IntegrationTestCase
{
    public function testPreparedRequestsSentConcurrentlyWithGuzzle(): void
    {
        $guzzle = new Guzzle(['http_errors' => false]);
        $crm = $this->api()->crm();
        $types = ['contacts', 'companies', 'deals', 'tickets', 'notes'];

        $promises = [];
        foreach ($types as $type) {
            $pending = $crm->objects($type)->prepare()->list(limit: 2);
            $promises[$type] = $guzzle->sendAsync($pending->request)->then(static fn (ResponseInterface $r) => $pending->parse($r));
        }
        $pages = Utils::unwrap($promises);

        self::assertSame($types, array_keys($pages));
        foreach ($pages as $page) {
            self::assertIsArray($page->results);
        }
    }

    public function testErrorsSurfaceAsTypedExceptionsThroughParse(): void
    {
        $pending = $this->api()->crm()->contacts()->prepare()->get('1');
        $response = (new Guzzle(['http_errors' => false]))->sendAsync($pending->request)->wait();

        $this->expectException(NotFoundException::class);
        $pending->parse($response);
    }
}
