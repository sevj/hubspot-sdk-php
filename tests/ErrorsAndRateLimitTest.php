<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use Sevj\HubSpot\Runtime\Exception\HydrationException;
use Sevj\HubSpot\Runtime\Exception\NotFoundException;
use Sevj\HubSpot\Runtime\Exception\RateLimitException;
use Sevj\HubSpot\Runtime\Model\Hydrator;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitPolicy;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;
use Sevj\HubSpot\Runtime\Retry\RetryingClient;
use Sevj\HubSpot\Runtime\Retry\RetryPolicy;

final class ErrorsAndRateLimitTest extends TestCase
{
    private const LIMIT_HEADERS = [
        'X-HubSpot-RateLimit-Daily' => '250000',
        'X-HubSpot-RateLimit-Daily-Remaining' => '249000',
        'X-HubSpot-RateLimit-Interval-Milliseconds' => '10000',
        'X-HubSpot-RateLimit-Max' => '190',
        'X-HubSpot-RateLimit-Remaining' => '0',
    ];

    public function testRateLimitIsNotRetriedAndCarriesWhatTheCallerNeeds(): void
    {
        $this->queue(429, ['status' => 'error', 'message' => 'You have reached your ten_secondly_rolling limit.', 'errorType' => 'RATE_LIMIT', 'correlationId' => 'c-1', 'policyName' => 'TEN_SECONDLY_ROLLING'], self::LIMIT_HEADERS);

        try {
            $this->hubspot->v2026_09()->crm()->contacts()->get('1');
            self::fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(RateLimitPolicy::TenSecondlyRolling, $e->policy());
            self::assertSame(10, $e->retryAfter());
            self::assertSame('c-1', $e->correlationId());
            self::assertSame(0, $e->rateLimitState()->intervalRemaining);
            self::assertSame('GET', $e->request->getMethod(), 'the request is available to requeue it');
        }
        self::assertCount(1, $this->requests());
    }

    public function testDailyLimitHasNoRetryAfterEstimate(): void
    {
        $this->queue(429, ['policyName' => 'DAILY', 'message' => 'daily']);

        try {
            $this->hubspot->v2026_09()->crm()->contacts()->get('1');
            self::fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(RateLimitPolicy::Daily, $e->policy());
            self::assertNull($e->retryAfter());
        }
    }

    public function testListenersSeeCountersOnEveryResponse(): void
    {
        $seen = [];
        $this->hubspot->onResponse(static function (RateLimitState $state) use (&$seen): void {
            $seen[] = $state->intervalRemaining;
        });
        $this->queue(200, self::contact('1'), ['X-HubSpot-RateLimit-Remaining' => '42'] + self::LIMIT_HEADERS);
        $this->queue(404, ['status' => 'error', 'message' => 'not found', 'category' => 'OBJECT_NOT_FOUND', 'correlationId' => 'c-2'], ['X-HubSpot-RateLimit-Remaining' => '41']);

        $this->hubspot->v2026_09()->crm()->contacts()->get('1');
        try {
            $this->hubspot->v2026_09()->crm()->contacts()->get('2');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame('OBJECT_NOT_FOUND', $e->category());
            self::assertStringContainsString('not found', $e->getMessage());
        }

        self::assertSame([42, 41], $seen);
    }

    public function testResponseFieldsOtherThanIdMayBeMissing(): void
    {
        $this->queue(200, ['id' => '1']);

        $contact = $this->hubspot->v2026_09()->crm()->contacts()->get('1');

        self::assertSame('1', $contact->id);
        self::assertNull($contact->createdAt, 'required by the spec, but HubSpot omits such fields: typed nullable');
    }

    public function testResponseWithoutIdRaisesHydrationException(): void
    {
        $this->queue(200, ['properties' => []]);

        $this->expectException(HydrationException::class);
        $this->hubspot->v2026_09()->crm()->contacts()->get('1');
    }

    public function testOptInRetryReplaysReadsOnShortWindowLimitsOnly(): void
    {
        $inner = new MockClient();
        $slept = [];
        $client = new RetryingClient($inner, RetryPolicy::safe(), static function (int $s) use (&$slept): void {
            $slept[] = $s;
        });
        $limited = static fn (string $policy) => new Response(429, ['Retry-After' => '1'], json_encode(['policyName' => $policy]));

        $inner->addResponse($limited('TEN_SECONDLY_ROLLING'));
        $inner->addResponse(new Response(200));
        self::assertSame(200, $client->sendRequest(new Request('GET', 'https://api.hubapi.com/crm/objects/2026-09/contacts'))->getStatusCode());
        self::assertSame([1], $slept);

        $inner->addResponse($limited('TEN_SECONDLY_ROLLING'));
        self::assertSame(429, $client->sendRequest(new Request('POST', 'https://api.hubapi.com/crm/objects/2026-09/contacts', [], '{}'))->getStatusCode(), 'create is never replayed');

        $inner->addResponse($limited('TEN_SECONDLY_ROLLING'));
        $inner->addResponse(new Response(200));
        self::assertSame(200, $client->sendRequest(new Request('POST', 'https://api.hubapi.com/crm/objects/2026-09/contacts/search', [], '{}'))->getStatusCode(), 'search is a read');

        $inner->addResponse($limited('DAILY'));
        self::assertSame(429, $client->sendRequest(new Request('GET', 'https://api.hubapi.com/crm/objects/2026-09/contacts'))->getStatusCode(), 'daily limit is never retried');
        self::assertSame([1, 1], $slept);
    }

    public function testEpochMillisecondsAreAccepted(): void
    {
        self::assertSame('2026-11-02T10:15:30.123+00:00', Hydrator::dateTime(1793614530123)?->format('Y-m-d\TH:i:s.vP'));
    }
}
