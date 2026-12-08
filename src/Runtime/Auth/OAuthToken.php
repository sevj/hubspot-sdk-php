<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Auth;

/**
 * An OAuth access token with its refresh token. Persist it (TokenStore) between requests and processes.
 */
final class OAuthToken
{
    public function __construct(
        public readonly string $accessToken,
        public readonly string $refreshToken,
        public readonly \DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * From HubSpot's token endpoint response. HubSpot may or may not return a new refresh token on refresh:
     * when it does not, the previous one is kept.
     *
     * @param array<string, mixed> $response
     */
    public static function fromTokenResponse(array $response, ?string $previousRefreshToken = null, ?\DateTimeImmutable $now = null): self
    {
        $access = $response['access_token'] ?? null;
        $refresh = $response['refresh_token'] ?? $previousRefreshToken;
        if (!is_string($access) || $access === '' || !is_string($refresh) || $refresh === '') {
            throw new \UnexpectedValueException('HubSpot token response without access_token or refresh_token');
        }
        $expiresIn = is_numeric($response['expires_in'] ?? null) ? (int) $response['expires_in'] : 1800;

        return new self($access, $refresh, ($now ?? new \DateTimeImmutable())->modify("+{$expiresIn} seconds"));
    }

    public function expiresWithin(int $seconds, ?\DateTimeImmutable $now = null): bool
    {
        return ($now ?? new \DateTimeImmutable())->modify("+{$seconds} seconds") >= $this->expiresAt;
    }

    /** @return array{accessToken: string, refreshToken: string, expiresAt: string} for storage */
    public function toArray(): array
    {
        return ['accessToken' => $this->accessToken, 'refreshToken' => $this->refreshToken, 'expiresAt' => $this->expiresAt->format(DATE_ATOM)];
    }

    /** @param array{accessToken: string, refreshToken: string, expiresAt: string} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['accessToken'], $data['refreshToken'], new \DateTimeImmutable($data['expiresAt']));
    }
}
