<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

/**
 * @internal
 */
final class Query
{
    /**
     * Builds "?a=1&b=x&b=y": arrays are sent as repeated keys (OpenAPI form style, explode=true),
     * which is what HubSpot's specs declare.
     *
     * @param array<string, mixed> $params
     */
    public static function build(array $params): string
    {
        $parts = [];
        foreach ($params as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item === null) {
                    continue;
                }
                $parts[] = rawurlencode((string) $name) . '=' . rawurlencode(self::scalar($item));
            }
        }

        return $parts === [] ? '' : '?' . implode('&', $parts);
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339_EXTENDED),
            $value instanceof \BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }
}
