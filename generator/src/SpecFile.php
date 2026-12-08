<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

final class SpecFile
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly string $slug,
        public readonly string $group,
        public readonly string $name,
        public readonly string $stage,
        public readonly array $data,
    ) {
    }

    /** @return array<string, array<string, mixed>> */
    public function schemas(): array
    {
        return $this->data['components']['schemas'] ?? [];
    }

    /** @return array<string, mixed>|null */
    public function schema(string $name): ?array
    {
        return $this->schemas()[$name] ?? null;
    }

    /** @return \Generator<int, array{string, string, array<string, mixed>}> [HTTP method, path, operation] */
    public function operations(): \Generator
    {
        foreach ($this->data['paths'] ?? [] as $path => $item) {
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
                if (isset($item[$method])) {
                    $op = $item[$method];
                    $op['parameters'] = array_merge($item['parameters'] ?? [], $op['parameters'] ?? []);
                    yield [strtoupper($method), (string) $path, $op];
                }
            }
        }
    }

    public static function slugFor(string $group, string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($group . '-' . $name)), '-');
    }
}
