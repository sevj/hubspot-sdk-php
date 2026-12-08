<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Sevj\HubSpot\Runtime\Model\Hydrator;
use Sevj\HubSpot\Runtime\Model\Model;

/**
 * Encodes request bodies for the content types HubSpot's APIs use.
 *
 * @internal
 */
final class Body
{
    public const JSON = 'application/json';
    public const MULTIPART = 'multipart/form-data';
    public const FORM = 'application/x-www-form-urlencoded';
    public const TEXT = 'text/plain';

    /** @return array{StreamInterface, string} the body and its Content-Type header */
    public static function encode(mixed $body, string $contentType, StreamFactoryInterface $streams): array
    {
        return match ($contentType) {
            self::MULTIPART => self::multipart(self::fields($body), $streams),
            self::FORM => [$streams->createStream(self::form(self::fields($body))), self::FORM],
            self::TEXT => [$streams->createStream((string) $body), 'text/plain; charset=utf-8'],
            default => [$streams->createStream(self::json($body)), self::JSON],
        };
    }

    public static function json(mixed $value): string
    {
        return json_encode(Hydrator::serialize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return array<string, mixed> */
    private static function fields(mixed $body): array
    {
        $fields = $body instanceof Model ? $body->toArray() : (array) $body;

        return array_filter($fields, static fn ($v) => $v !== null);
    }

    /** @param array<string, mixed> $fields */
    private static function form(array $fields): string
    {
        $pairs = [];
        foreach ($fields as $name => $value) {
            $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode(self::scalar($value));
        }

        return implode('&', $pairs);
    }

    /**
     * Files become file parts (a list of files gives several parts with the same name); arrays and models
     * become JSON parts, since HubSpot expects JSON in fields like "options" or "importRequest".
     *
     * @param array<string, mixed> $fields
     * @return array{StreamInterface, string}
     */
    private static function multipart(array $fields, StreamFactoryInterface $streams): array
    {
        $boundary = 'hubspot-sdk-' . bin2hex(random_bytes(12));
        $buffer = fopen('php://temp', 'w+b');
        foreach ($fields as $name => $value) {
            $values = is_array($value) && array_is_list($value) && $value !== [] && $value[0] instanceof File ? $value : [$value];
            foreach ($values as $item) {
                $disposition = 'form-data; name="' . addcslashes((string) $name, "\"\\") . '"';
                fwrite($buffer, "--{$boundary}\r\n");
                if ($item instanceof File) {
                    fwrite($buffer, "Content-Disposition: {$disposition}; filename=\"" . addcslashes($item->filename, "\"\\") . "\"\r\n");
                    fwrite($buffer, "Content-Type: {$item->contentType}\r\n\r\n");
                    $item->writeTo($buffer);
                } elseif (is_array($item) || $item instanceof Model || $item instanceof \JsonSerializable) {
                    fwrite($buffer, "Content-Disposition: {$disposition}\r\nContent-Type: application/json\r\n\r\n" . self::json($item));
                } else {
                    fwrite($buffer, "Content-Disposition: {$disposition}\r\n\r\n" . self::scalar($item));
                }
                fwrite($buffer, "\r\n");
            }
        }
        fwrite($buffer, "--{$boundary}--\r\n");
        rewind($buffer);

        return [$streams->createStreamFromResource($buffer), self::MULTIPART . '; boundary=' . $boundary];
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof \DateTimeInterface => (string) Hydrator::serialize($value),
            $value instanceof \BackedEnum => (string) $value->value,
            is_array($value) => self::json($value),
            default => (string) $value,
        };
    }
}
