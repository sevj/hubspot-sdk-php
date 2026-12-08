<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests\Integration;

use Sevj\HubSpot\Api\V2026_09\Model\BatchResponseSimplePublicObjectWithErrors;
use Sevj\HubSpot\Api\V2026_09\Model\Filter;
use Sevj\HubSpot\Api\V2026_09\Model\FilterGroup;
use Sevj\HubSpot\Api\V2026_09\Model\PublicObjectSearchRequest;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObjectInput;
use Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObjectInputForCreate;
use Sevj\HubSpot\Runtime\Exception\ConflictException;
use Sevj\HubSpot\Runtime\Exception\NotFoundException;
use Sevj\HubSpot\Runtime\Exception\ValidationException;
use Sevj\HubSpot\Runtime\File;

/**
 * Real write round-trips covering the runtime mechanisms (JSON, multipart, pagination, 207, errors).
 * Every object created here is deleted in tearDown, even when an assertion fails.
 */
final class WriteScenariosTest extends IntegrationTestCase
{
    /** @var list<\Closure(): void> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $undo) {
            try {
                $undo();
            } catch (NotFoundException) {
                // already gone
            }
        }
        $this->cleanup = [];
    }

    /** @var array<string, array<string, string>> object type => values for properties the account makes required */
    private static array $requiredValues = [];

    /**
     * Creates a CRM object, filling the properties the account makes required at creation: when HubSpot
     * lists missing ones, their definitions are read through the Properties API and filled with a value
     * matching their type, then the creation is retried. Keeps the tests independent of the account setup.
     *
     * @param array<string, string> $properties
     */
    private function createObject(string $type, array $properties): \Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObject
    {
        $api = $this->api()->crm()->objects($type);
        for ($attempt = 0; ; ++$attempt) {
            try {
                return $api->create(['properties' => $properties + (self::$requiredValues[$type] ?? [])]);
            } catch (ValidationException $e) {
                if ($attempt > 0 || !preg_match('/required properties were missing: \[([^\]]+)\]/', $e->getMessage(), $m)) {
                    throw $e;
                }
                foreach (array_map('trim', explode(',', $m[1])) as $name) {
                    self::$requiredValues[$type][$name] = $this->sampleValue($type, $name);
                }
            }
        }
    }

    private function sampleValue(string $type, string $name): string
    {
        $property = $this->api()->crm()->properties()->get($type, $name);

        return match (true) {
            ($property->options ?? []) !== [] => $property->options[0]->value,
            $property->type === 'number' => '1',
            $property->type === 'date', $property->type === 'datetime' => date('Y-m-d'),
            $property->fieldType === 'phonenumber' || str_contains($name, 'phone') || str_contains($name, 'telephone') => '+33100000000',
            str_contains($name, 'website') || str_contains($name, 'url') => 'https://example.com',
            str_contains($name, 'domain') || str_contains($name, 'domaine') => 'example.com',
            default => 'SDK-IT',
        };
    }

    /** @param array<string, string> $properties */
    private function createContact(array $properties = []): \Sevj\HubSpot\Api\V2026_09\Model\SimplePublicObject
    {
        // lastname in capitals: some accounts validate the format.
        $created = $this->createObject('contacts', $properties + ['email' => self::uniqueId() . '@example.com', 'firstname' => 'Sdk', 'lastname' => 'INTEGRATION']);
        $this->cleanup[] = fn () => $this->api()->crm()->contacts()->delete($created->id);

        return $created;
    }

    public function testContactLifecycleWithSearchAndConflict(): void
    {
        $contacts = $this->api()->crm()->contacts();
        $email = self::uniqueId() . '@example.com';

        $created = $this->createContact(['email' => $email]);
        self::assertNotEmpty($created->id);
        self::assertNotNull($created->createdAt);

        $contacts->update($created->id, new SimplePublicObjectInput(properties: ['firstname' => 'Updated']));
        $read = $contacts->get($created->id, properties: ['email', 'firstname']);
        self::assertSame($email, $read->properties['email'] ?? null);
        self::assertSame('Updated', $read->properties['firstname'] ?? null);

        // Search goes through the POST body; HubSpot indexes new records within a few seconds.
        $search = new PublicObjectSearchRequest(filterGroups: [new FilterGroup(filters: [new Filter(operator: 'EQ', propertyName: 'email', value: $email)])]);
        $found = self::eventually(static function () use ($contacts, $search) {
            $page = $contacts->search($search);

            return ($page->total ?? 0) > 0 ? $page : null;
        });
        self::assertSame($created->id, $found->results[0]->id ?? null);

        try {
            $contacts->create(new SimplePublicObjectInputForCreate(properties: ['email' => $email] + (self::$requiredValues['contacts'] ?? []) + ['firstname' => 'Sdk', 'lastname' => 'INTEGRATION']));
            self::fail('A duplicate email must be rejected');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->statusCode());
            self::assertNotNull($e->correlationId());
        }
    }

    public function testBatchReadWithAMissingIdReturnsTheErrorShape(): void
    {
        $contacts = $this->api()->crm()->contacts();
        $created = $this->createContact();

        $result = $contacts->batchRead(['inputs' => [['id' => $created->id], ['id' => '1']], 'properties' => ['email'], 'propertiesWithHistory' => []]);

        self::assertInstanceOf(BatchResponseSimplePublicObjectWithErrors::class, $result, 'HTTP 207 maps to the WithErrors model');
        self::assertCount(1, $result->results ?? []);
        self::assertGreaterThanOrEqual(1, $result->numErrors ?? 0);
    }

    public function testAssociationBetweenContactAndCompany(): void
    {
        $crm = $this->api()->crm();
        $contact = $this->createContact();
        $company = $this->createObject('companies', ['name' => strtoupper(self::uniqueId())]);
        $this->cleanup[] = static fn () => $crm->companies()->delete($company->id);

        $crm->contacts()->associateDefault($contact->id, 'companies', $company->id);

        $associated = array_map(
            static fn ($a) => (string) $a->toObjectId,
            iterator_to_array($crm->contacts()->listAssociationsAll($contact->id, 'companies'), false),
        );
        self::assertContains($company->id, $associated);

        $crm->contacts()->dissociate($contact->id, 'companies', $company->id);
        self::assertSame([], iterator_to_array($crm->contacts()->listAssociationsAll($contact->id, 'companies'), false));
    }

    public function testCursorPaginationFollowsRealCursors(): void
    {
        $contacts = $this->api()->crm()->contacts();

        $ids = [];
        $pages = 0;
        foreach ($contacts->listAll(limit: 2)->pages() as $page) {
            foreach ($page->results ?? [] as $contact) {
                $ids[] = $contact->id;
            }
            if (++$pages === 3) {
                break;
            }
        }

        self::assertCount(6, $ids, 'needs at least 6 contacts in the account');
        self::assertCount(6, array_unique($ids), 'each page starts where the previous one ended');
    }

    public function testNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->api()->crm()->contacts()->get('1');
    }

    public function testMultipartFileUpload(): void
    {
        $files = $this->api()->files()->files();
        $name = self::uniqueId();

        $file = $files->upload(
            file: File::fromString("hello from the SDK\n", "{$name}.txt", 'text/plain'),
            folderPath: '/sdk-integration-tests',
            options: ['access' => 'PRIVATE', 'overwrite' => false],
        );
        // Cleanup runs in reverse order: the file, then its folder.
        $this->cleanup[] = static fn () => $file->parentFolderId === null ?: $files->deleteFolder($file->parentFolderId);
        $this->cleanup[] = static fn () => $files->deleteFile($file->id);

        self::assertSame($name, $file->name);
        self::assertSame('txt', $file->extension);
        self::assertSame('PRIVATE', $file->access);
        self::assertSame(19, $file->size);
    }
}
