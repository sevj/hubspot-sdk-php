<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Sevj\HubSpot\Api\V2026_09\Client;
use Sevj\HubSpot\HubSpot;
use Sevj\HubSpot\Runtime\RateLimit\RateLimitState;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * Talks to a real HubSpot account (HUBSPOT_TEST_TOKEN). Tests only modify objects they create,
 * all marked with the "sdk-it-" prefix, and never print record data.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected const PREFIX = 'sdk-it-';

    protected static ?HubSpot $hubspot = null;

    protected function setUp(): void
    {
        $token = getenv('HUBSPOT_TEST_TOKEN');
        if ($token === false || $token === '') {
            self::markTestSkipped('HUBSPOT_TEST_TOKEN is not set');
        }
        if (self::$hubspot === null) {
            self::$hubspot = HubSpot::client($token, new Psr18Client());
            // Throttling is the caller's job: here, pause when the 10 s window is nearly used up.
            self::$hubspot->onResponse(static function (RateLimitState $s): void {
                if ($s->intervalRemaining !== null && $s->intervalRemaining < 15) {
                    usleep(($s->intervalMilliseconds ?? 10_000) * 1000);
                }
            });
        }
    }

    protected function api(): Client
    {
        return self::$hubspot->v2026_09();
    }

    protected static function uniqueId(): string
    {
        return self::PREFIX . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    }

    /**
     * Retries $check until it returns a non-null value (search indexing lags a few seconds behind writes).
     *
     * @template T
     * @param \Closure(): ?T $check
     * @return T
     */
    protected static function eventually(\Closure $check, int $timeoutSeconds = 20): mixed
    {
        $deadline = time() + $timeoutSeconds;
        do {
            $result = $check();
            if ($result !== null) {
                return $result;
            }
            sleep(2);
        } while (time() < $deadline);

        self::fail("Condition not met within {$timeoutSeconds}s");
    }
}
