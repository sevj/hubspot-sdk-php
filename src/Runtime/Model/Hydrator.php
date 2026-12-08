<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Model;

/**
 * Helpers used by generated models. Not part of the public API.
 *
 * @internal
 */
final class Hydrator
{
    /** HubSpot sends ISO 8601 strings, and epoch milliseconds on a few legacy fields. */
    public static function dateTime(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (new \DateTimeImmutable('@' . intdiv((int) $value, 1000)))
                ->modify(sprintf('+%d milliseconds', (int) $value % 1000));
        }

        return new \DateTimeImmutable((string) $value);
    }

    public static function float(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /**
     * @template T
     * @param callable(mixed): T $item
     * @return list<T>|null
     */
    public static function list(mixed $value, callable $item): ?array
    {
        return is_array($value) ? array_values(array_map($item, $value)) : null;
    }

    /**
     * @template T
     * @param callable(mixed): T $item
     * @return array<string, T>|null
     */
    public static function map(mixed $value, callable $item): ?array
    {
        return is_array($value) ? array_map($item, $value) : null;
    }

    /**
     * @template T of Model
     * @param class-string<T> $class
     * @return T|null
     */
    public static function model(mixed $value, string $class): ?Model
    {
        return is_array($value) ? $class::fromArray($value) : null;
    }

    /**
     * A list of models; entries that are not objects (null...) are dropped.
     *
     * @template T of Model
     * @param class-string<T> $class
     * @return list<T>|null
     */
    public static function models(mixed $value, string $class): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $models = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                $models[] = $class::fromArray($item);
            }
        }

        return $models;
    }

    /**
     * A map of models; entries that are not objects are dropped.
     *
     * @template T of Model
     * @param class-string<T> $class
     * @return array<string, T>|null
     */
    public static function modelMap(mixed $value, string $class): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $models = [];
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $models[(string) $key] = $class::fromArray($item);
            }
        }

        return $models;
    }

    /** Turns models, dates and nested arrays into plain JSON-ready values. */
    public static function serialize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Model => $value->toArray(),
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            $value instanceof \BackedEnum => $value->value,
            is_array($value) => array_map(self::serialize(...), $value),
            default => $value,
        };
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function withoutNulls(array $fields): array
    {
        return array_map(self::serialize(...), array_filter($fields, static fn ($v) => $v !== null));
    }
}
