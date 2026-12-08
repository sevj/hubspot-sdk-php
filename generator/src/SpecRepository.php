<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * HubSpot's OpenAPI specs, cached locally in specs-cache/ (never committed: HubSpot does not license them for redistribution).
 */
final class SpecRepository
{
    public const INDEX_URL = 'https://api.hubspot.com/public/api/spec/v1/specs';

    public function __construct(private readonly string $cacheDir)
    {
    }

    /** Downloads the index and every spec published for $version. */
    public function fetch(string $version, callable $log): void
    {
        @mkdir($this->cacheDir . '/' . $version, 0777, true);
        $index = self::get(self::INDEX_URL);
        file_put_contents($this->cacheDir . '/index.json', $index);

        $meta = [];
        foreach (json_decode($index, true, flags: JSON_THROW_ON_ERROR)['results'] as $entry) {
            foreach ($entry['versions'] as $v) {
                if ($v['version'] !== $version) {
                    continue;
                }
                $slug = SpecFile::slugFor($entry['group'], $entry['name']);
                file_put_contents("{$this->cacheDir}/{$version}/{$slug}.json", self::get($v['openApi']));
                $meta[$slug] = ['group' => $entry['group'], 'name' => $entry['name'], 'stage' => $v['stage']];
                $log("  {$slug} ({$v['stage']})");
            }
        }
        ksort($meta);
        file_put_contents("{$this->cacheDir}/{$version}/_meta.json", json_encode($meta, JSON_PRETTY_PRINT));
    }

    /** @return array<string, SpecFile> by slug */
    public function load(string $version): array
    {
        $metaFile = "{$this->cacheDir}/{$version}/_meta.json";
        if (!is_file($metaFile)) {
            throw new \RuntimeException("No specs cached for {$version}: run generator/bin/fetch-specs {$version}");
        }
        $specs = [];
        foreach (json_decode((string) file_get_contents($metaFile), true) as $slug => $m) {
            $data = json_decode((string) file_get_contents("{$this->cacheDir}/{$version}/{$slug}.json"), true, flags: JSON_THROW_ON_ERROR);
            $specs[$slug] = new SpecFile($slug, $m['group'], $m['name'], $m['stage'], $data);
        }

        return $specs;
    }

    private static function get(string $url): string
    {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60, 'user_agent' => 'hubspot-php-sdk-generator']]));
        if ($body === false) {
            throw new \RuntimeException("Download failed: {$url}");
        }

        return $body;
    }
}
