<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Sevj\HubSpot\Api\V2026_09\Model\BatchResponseSimplePublicObject;
use Sevj\HubSpot\Api\V2026_09\Model\BatchResponseSimplePublicObjectWithErrors;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObject;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObjectInputForCreate;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObjectWithAssociations;

final class ObjectsApiTest extends TestCase
{
    public function testGetBuildsRequestAndHydratesTheContact(): void
    {
        $this->queue(200, self::contact('42'));

        $contact = $this->hubspot->v2026_09()->crm()->contacts()->get('42', properties: ['email', 'phone'], archived: false);

        $request = $this->lastRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.hubapi.com/crm/objects/2026-09/contacts/42?archived=false&properties=email&properties=phone', (string) $request->getUri());
        self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));

        self::assertInstanceOf(SimplePublicObjectWithAssociations::class, $contact);
        self::assertSame('42', $contact->id);
        self::assertSame('42@example.com', $contact->properties['email']);
        self::assertNull($contact->properties['phone'], 'HubSpot sends null for empty properties');
        self::assertSame('2026-11-02 10:15:30.123', $contact->createdAt->format('Y-m-d H:i:s.v'));
    }

    public function testGenericObjectsAndShortcutsHitTheSamePaths(): void
    {
        $this->queue(204);
        $this->queue(204);

        $this->hubspot->latest()->crm()->objects('2-1234567')->delete('9');
        $this->hubspot->latest()->crm()->lineItems()->delete('9');

        [$custom, $lineItems] = $this->requests();
        self::assertSame('/crm/objects/2026-09/2-1234567/9', $custom->getUri()->getPath());
        self::assertSame('/crm/objects/2026-09/line_items/9', $lineItems->getUri()->getPath());
    }

    public function testCreateAcceptsAModelOrAnArray(): void
    {
        $this->queue(201, self::contact('1'));
        $this->queue(201, self::contact('2'));
        $contacts = $this->hubspot->v2026_09()->crm()->contacts();

        $contacts->create(new SimplePublicObjectInputForCreate(properties: ['email' => 'a@example.com']));
        $contacts->create(['properties' => ['email' => 'b@example.com']]);

        [$model, $array] = $this->requests();
        self::assertSame('{"properties":{"email":"a@example.com"}}', (string) $model->getBody());
        self::assertSame('{"properties":{"email":"b@example.com"}}', (string) $array->getBody());
        self::assertSame('application/json', $model->getHeaderLine('Content-Type'));
    }

    public function testListAllFollowsCursorsLazily(): void
    {
        $this->queue(200, ['results' => [self::contact('1'), self::contact('2')], 'paging' => ['next' => ['after' => 'c2', 'link' => '']]]);
        $this->queue(200, ['results' => [self::contact('3')]]);

        $paginator = $this->hubspot->v2026_09()->crm()->contacts()->listAll(limit: 2, properties: ['email']);
        self::assertCount(0, $this->requests(), 'nothing is fetched before iteration');

        $ids = array_map(static fn (SimplePublicObjectWithAssociations $c) => $c->id, iterator_to_array($paginator, false));

        self::assertSame(['1', '2', '3'], $ids);
        [$first, $second] = $this->requests();
        self::assertSame('limit=2&properties=email', $first->getUri()->getQuery());
        self::assertSame('after=c2&limit=2&properties=email', $second->getUri()->getQuery());
    }

    public function testSearchAllInjectsTheCursorInTheBody(): void
    {
        $this->queue(200, ['total' => 3, 'results' => [self::contact('1')], 'paging' => ['next' => ['after' => '1']]]);
        $this->queue(200, ['total' => 3, 'results' => [self::contact('2')]]);

        $search = ['filterGroups' => [['filters' => [['propertyName' => 'email', 'operator' => 'HAS_PROPERTY']]]], 'limit' => 1];
        $results = iterator_to_array($this->hubspot->v2026_09()->crm()->deals()->searchAll($search), false);

        self::assertCount(2, $results);
        [$first, $second] = $this->requests();
        self::assertSame('/crm/objects/2026-09/deals/search', $first->getUri()->getPath());
        self::assertArrayNotHasKey('after', json_decode((string) $first->getBody(), true));
        self::assertSame('1', json_decode((string) $second->getBody(), true)['after']);
    }

    public function testBatchResponseShapeDependsOnStatus(): void
    {
        $ok = ['status' => 'COMPLETE', 'results' => [self::contact('1')], 'startedAt' => '2026-11-02T10:00:00Z', 'completedAt' => '2026-11-02T10:00:01Z'];
        $this->queue(200, $ok);
        $this->queue(207, $ok + ['numErrors' => 1, 'errors' => [['status' => 'error', 'category' => 'VALIDATION_ERROR', 'message' => 'bad', 'context' => [], 'links' => [], 'errors' => []]]]);
        $contacts = $this->hubspot->v2026_09()->crm()->contacts();

        $full = $contacts->batchUpdate(['inputs' => []]);
        $partial = $contacts->batchUpdate(['inputs' => []]);

        self::assertInstanceOf(BatchResponseSimplePublicObject::class, $full);
        self::assertInstanceOf(BatchResponseSimplePublicObjectWithErrors::class, $partial);
        self::assertSame(1, $partial->numErrors);
    }
}
