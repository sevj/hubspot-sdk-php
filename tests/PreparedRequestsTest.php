<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Nyholm\Psr7\Response;
use Sevj\HubSpot\Api\V2026_09\Model\BatchResponseSimplePublicObjectWithErrors;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObjectWithAssociations;
use Sevj\HubSpot\Runtime\Exception\NotFoundException;
use Sevj\HubSpot\Runtime\Exception\RateLimitException;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;

final class PreparedRequestsTest extends TestCase
{
    public function testPrepareBuildsAnAuthenticatedRequestWithoutSendingIt(): void
    {
        $pending = $this->hubspot->latest()->crm()->contacts()->prepare()->get('42', properties: ['email']);

        self::assertCount(0, $this->requests(), 'nothing is sent');
        self::assertSame('GET', $pending->request->getMethod());
        self::assertSame('https://api.hubapi.com/crm/objects/2026-09/contacts/42?properties=email', (string) $pending->request->getUri());
        self::assertSame('Bearer test-token', $pending->request->getHeaderLine('Authorization'));
    }

    public function testParseReturnsWhatTheDirectMethodReturns(): void
    {
        $pending = $this->hubspot->latest()->crm()->contacts()->prepare()->get('42');

        $contact = $pending->parse(new Response(200, [], json_encode(self::contact('42'), JSON_THROW_ON_ERROR)));

        self::assertInstanceOf(SimplePublicObjectWithAssociations::class, $contact);
        self::assertSame('42', $contact->id);
    }

    public function testParseKeepsStatusDependentShapes(): void
    {
        $pending = $this->hubspot->latest()->crm()->contacts()->prepare()->batchRead(['inputs' => [], 'properties' => [], 'propertiesWithHistory' => []]);

        $result = $pending->parse(new Response(207, [], json_encode(['status' => 'COMPLETE', 'results' => [], 'numErrors' => 1], JSON_THROW_ON_ERROR)));

        self::assertInstanceOf(BatchResponseSimplePublicObjectWithErrors::class, $result);
    }

    public function testParseThrowsTypedExceptionsAndRunsListeners(): void
    {
        $seen = [];
        $this->hubspot->onResponse(static function (RateLimitState $s) use (&$seen): void {
            $seen[] = $s->intervalRemaining;
        });
        $contacts = $this->hubspot->latest()->crm()->contacts()->prepare();

        try {
            $contacts->get('1')->parse(new Response(404, ['X-HubSpot-RateLimit-Remaining' => '7'], '{"message":"not found","category":"OBJECT_NOT_FOUND"}'));
            self::fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame('OBJECT_NOT_FOUND', $e->category());
            self::assertSame('/crm/objects/2026-09/contacts/1', $e->request->getUri()->getPath());
        }

        $this->expectException(RateLimitException::class);
        try {
            $contacts->get('2')->parse(new Response(429, ['X-HubSpot-RateLimit-Remaining' => '0'], '{"policyName":"TEN_SECONDLY_ROLLING"}'));
        } finally {
            self::assertSame([7, 0], $seen);
        }
    }

    public function testVoidOperationsParseToNull(): void
    {
        $pending = $this->hubspot->latest()->crm()->contacts()->prepare()->delete('42');

        self::assertSame('DELETE', $pending->request->getMethod());
        self::assertNull($pending->parse(new Response(204)));
    }

    public function testSendUsesTheSdkClient(): void
    {
        $this->queue(200, self::contact('42'));

        $contact = $this->hubspot->latest()->crm()->contacts()->prepare()->get('42')->send();

        self::assertSame('42', $contact->id);
        self::assertCount(1, $this->requests());
    }
}
