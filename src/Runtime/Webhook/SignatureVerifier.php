<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Webhook;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Checks that a request (webhook, workflow action, CRM card fetch...) was sent by HubSpot.
 *
 *     $verifier = new SignatureVerifier($clientSecret);
 *     $verifier->verify($psrServerRequest);                       // PSR-7
 *     $verifier->verifyRaw($method, $url, $body, $headers);       // any framework
 *
 * Signature v3 (X-HubSpot-Signature-v3: base64 HMAC-SHA256 of method + URI + body + timestamp, keyed by
 * the client secret, timestamp at most 5 minutes old) is used whenever present; v1 and v2 (SHA-256 hex of
 * secret + body, or secret + method + URI + body) only for requests that carry no v3 signature.
 */
final class SignatureVerifier
{
    /** Characters HubSpot decodes in the URI before signing (v3). */
    private const V3_DECODE = [
        '%3A' => ':', '%2F' => '/', '%3F' => '?', '%40' => '@', '%21' => '!', '%24' => '$',
        '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*', '%2C' => ',', '%3B' => ';',
    ];

    /** @var \Closure(): int current time in milliseconds */
    private readonly \Closure $clock;

    /**
     * @param int $maxAgeSeconds v3 requests older than this are rejected (replay protection)
     * @param (\Closure(): int)|null $clock milliseconds since epoch; injectable for tests
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $clientSecret,
        private readonly int $maxAgeSeconds = 300,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => (int) floor(microtime(true) * 1000);
    }

    /**
     * @param string|null $uri the full URL HubSpot called (scheme, host, path, query). Pass it when a proxy
     *                         changes what the request sees, e.g. TLS terminated in front of the app.
     * @throws InvalidSignatureException
     */
    public function verify(ServerRequestInterface $request, ?string $uri = null): void
    {
        $body = $request->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $contents = $body->getContents();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }

        $this->verifyRaw($request->getMethod(), $uri ?? (string) $request->getUri(), $contents, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers header names are case-insensitive
     * @throws InvalidSignatureException
     */
    public function verifyRaw(string $method, string $uri, string $body, array $headers): void
    {
        $headers = array_change_key_case(array_map(static fn ($v) => is_array($v) ? implode(', ', $v) : $v, $headers));
        $method = strtoupper($method);

        if (isset($headers['x-hubspot-signature-v3'])) {
            $timestamp = $headers['x-hubspot-request-timestamp'] ?? '';
            if (!ctype_digit($timestamp)) {
                throw new InvalidSignatureException('Missing or invalid X-HubSpot-Request-Timestamp');
            }
            if (abs(($this->clock)() - (int) $timestamp) > $this->maxAgeSeconds * 1000) {
                throw new InvalidSignatureException('Request timestamp too old (possible replay)');
            }
            $expected = base64_encode(hash_hmac('sha256', $method . strtr($uri, self::V3_DECODE) . $body . $timestamp, $this->clientSecret, true));
            $this->compare($expected, $headers['x-hubspot-signature-v3']);

            return;
        }

        $signature = $headers['x-hubspot-signature'] ?? throw new InvalidSignatureException('No HubSpot signature header');
        $expected = match (strtolower($headers['x-hubspot-signature-version'] ?? 'v1')) {
            'v1' => hash('sha256', $this->clientSecret . $body),
            'v2' => hash('sha256', $this->clientSecret . $method . $uri . $body),
            default => throw new InvalidSignatureException('Unknown X-HubSpot-Signature-Version'),
        };
        $this->compare($expected, strtolower($signature));
    }

    /** @param array<string, string|list<string>> $headers */
    public function isValid(string $method, string $uri, string $body, array $headers): bool
    {
        try {
            $this->verifyRaw($method, $uri, $body, $headers);

            return true;
        } catch (InvalidSignatureException) {
            return false;
        }
    }

    private function compare(string $expected, string $actual): void
    {
        if (!hash_equals($expected, trim($actual))) {
            throw new InvalidSignatureException('Signature mismatch');
        }
    }
}
