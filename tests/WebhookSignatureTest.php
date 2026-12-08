<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Sevj\HubSpot\Runtime\Webhook\InvalidSignatureException;
use Sevj\HubSpot\Runtime\Webhook\SignatureVerifier;

final class WebhookSignatureTest extends TestCase
{
    // Test vectors from HubSpot's "Validating requests" documentation.
    private const V3_SECRET = 'cfc68c0b-4b4e-4ef8-b764-95350e4ea479';
    private const V3_URI = 'https://webhook.site/335453f5-94b3-49d9-b684-a55354d4b8df';
    private const V3_BODY = '[{"eventId":531833541,"subscriptionId":3923621,"portalId":48807704,"appId":16111050,"occurredAt":1752613920733,"subscriptionType":"contact.creation","attemptNumber":0,"objectId":138017612137,"changeFlag":"CREATED","changeSource":"CRM_UI","sourceId":"userId:76023669"}]';
    private const V3_TIMESTAMP = '1752613922216';
    private const V3_SIGNATURE = 'gbj1XPRvUt0noT7i7fXfTzOD4sLzQmf0VT28ZYq0EYg=';

    private const V1_SECRET = 'yyyyyyyy-yyyy-yyyy-yyyy-yyyyyyyyyyyy';
    private const V1_BODY = '[{"eventId":1,"subscriptionId":12345,"portalId":62515,"occurredAt":1564113600000,"subscriptionType":"contact.creation","attemptNumber":0,"objectId":123,"changeSource":"CRM","changeFlag":"NEW","appId":54321}]';
    private const V1_SIGNATURE = '232db2615f3d666fe21a8ec971ac7b5402d33b9a925784df3ca654d05f4817de';

    private static function v3Verifier(int $nowMs = 1752613922216 + 1000): SignatureVerifier
    {
        return new SignatureVerifier(self::V3_SECRET, clock: static fn () => $nowMs);
    }

    /** @return array<string, string> */
    private static function v3Headers(string $signature = self::V3_SIGNATURE, string $timestamp = self::V3_TIMESTAMP): array
    {
        return ['X-HubSpot-Signature-v3' => $signature, 'X-HubSpot-Request-Timestamp' => $timestamp];
    }

    public function testHubSpotV3Vector(): void
    {
        self::assertTrue(self::v3Verifier()->isValid('POST', self::V3_URI, self::V3_BODY, self::v3Headers()));
    }

    public function testHeaderNamesAreCaseInsensitive(): void
    {
        $headers = ['x-hubspot-signature-v3' => self::V3_SIGNATURE, 'X-HUBSPOT-REQUEST-TIMESTAMP' => self::V3_TIMESTAMP];

        self::assertTrue(self::v3Verifier()->isValid('post', self::V3_URI, self::V3_BODY, $headers));
    }

    public function testTamperedBodyIsRejected(): void
    {
        $this->expectException(InvalidSignatureException::class);
        self::v3Verifier()->verifyRaw('POST', self::V3_URI, str_replace('531833541', '531833542', self::V3_BODY), self::v3Headers());
    }

    public function testStaleTimestampIsRejected(): void
    {
        $this->expectExceptionMessage('too old');
        self::v3Verifier(1752613922216 + 301_000)->verifyRaw('POST', self::V3_URI, self::V3_BODY, self::v3Headers());
    }

    public function testV3DecodesTheDocumentedCharactersInTheUri(): void
    {
        $secret = 'secret';
        $timestamp = '1000';
        $signedUri = 'https://example.com/hook?state=a:b/c@d';
        $signature = base64_encode(hash_hmac('sha256', 'GET' . $signedUri . '' . $timestamp, $secret, true));
        $verifier = new SignatureVerifier($secret, clock: static fn () => 1000);

        self::assertTrue($verifier->isValid('GET', 'https://example.com/hook?state=a%3Ab%2Fc%40d', '', self::v3Headers($signature, $timestamp)));
    }

    public function testV3IsNeverDowngradedToV1(): void
    {
        $headers = self::v3Headers('wrong') + ['X-HubSpot-Signature' => self::V1_SIGNATURE, 'X-HubSpot-Signature-Version' => 'v1'];

        self::assertFalse((new SignatureVerifier(self::V1_SECRET, clock: static fn () => 1752613922216))->isValid('POST', self::V3_URI, self::V1_BODY, $headers));
    }

    public function testHubSpotV1Vector(): void
    {
        $headers = ['X-HubSpot-Signature' => self::V1_SIGNATURE, 'X-HubSpot-Signature-Version' => 'v1'];

        self::assertTrue((new SignatureVerifier(self::V1_SECRET))->isValid('POST', 'https://any', self::V1_BODY, $headers));
    }

    public function testV2SignsMethodAndUri(): void
    {
        $signature = hash('sha256', 'secret' . 'GET' . 'https://example.com/card?id=1');
        $headers = ['X-HubSpot-Signature' => $signature, 'X-HubSpot-Signature-Version' => 'v2'];
        $verifier = new SignatureVerifier('secret');

        self::assertTrue($verifier->isValid('GET', 'https://example.com/card?id=1', '', $headers));
        self::assertFalse($verifier->isValid('GET', 'https://example.com/card?id=2', '', $headers));
    }

    public function testMissingSignatureIsRejected(): void
    {
        $this->expectExceptionMessage('No HubSpot signature header');
        (new SignatureVerifier('secret'))->verifyRaw('POST', 'https://example.com', '{}', []);
    }

    public function testPsr7ServerRequestAndBodyStaysReadable(): void
    {
        $request = new ServerRequest('POST', self::V3_URI, self::v3Headers(), self::V3_BODY);

        self::v3Verifier()->verify($request);

        self::assertSame(self::V3_BODY, (string) $request->getBody(), 'the application can still read the body');
    }
}
