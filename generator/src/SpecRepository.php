<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * HubSpot's OpenAPI specs, cached locally in specs-cache/ (never committed: HubSpot does not license them
 * for redistribution). specs.lock.json, committed, records which spec (release URL + content hash) each
 * generated version was built from, so regeneration is reproducible and spec changes are detected.
 */
final class SpecRepository
{
    public const INDEX_URL = 'https://api.hubspot.com/public/api/spec/v1/specs';

    /** @var array<string, mixed>|null */
    private ?array $index = null;

    public function __construct(private readonly string $cacheDir, private readonly string $lockFile)
    {
    }

    /** @return array<string, mixed> */
    public function index(): array
    {
        if ($this->index === null) {
            $raw = self::get(self::INDEX_URL);
            @mkdir($this->cacheDir, 0777, true);
            file_put_contents($this->cacheDir . '/index.json', $raw);
            $this->index = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        }

        return $this->index;
    }

    /**
     * Stable date versions published by HubSpot (betas excluded), oldest first.
     *
     * @return list<string>
     */
    public function publishedVersions(): array
    {
        $versions = [];
        foreach ($this->index()['results'] as $entry) {
            foreach ($entry['versions'] as $v) {
                if (preg_match('/^\d{4}-\d{2}$/', (string) $v['version']) && in_array($v['stage'], ['LATEST', 'STABLE'], true)) {
                    $versions[$v['version']] = true;
                }
            }
        }
        $versions = array_keys($versions);
        sort($versions);

        return $versions;
    }

    /** @return list<string> versions present in the lock file */
    public function lockedVersions(): array
    {
        $versions = array_keys($this->lock());
        sort($versions);

        return $versions;
    }

    /**
     * Downloads every spec published for $version and records them in the lock file.
     *
     * @return array{added: list<string>, removed: list<string>, changed: list<string>}
     */
    public function fetch(string $version, callable $log): array
    {
        $dir = "{$this->cacheDir}/{$version}";
        foreach (glob($dir . '/*.json') ?: [] as $old) {
            unlink($old);
        }
        @mkdir($dir, 0777, true);

        $meta = [];
        $locked = [];
        foreach ($this->index()['results'] as $entry) {
            foreach ($entry['versions'] as $v) {
                if ($v['version'] !== $version) {
                    continue;
                }
                $slug = SpecFile::slugFor($entry['group'], $entry['name']);
                $raw = self::get($v['openApi']);
                file_put_contents("{$dir}/{$slug}.json", $raw);
                $meta[$slug] = ['group' => $entry['group'], 'name' => $entry['name'], 'stage' => $v['stage']];
                $locked[$slug] = ['url' => $v['openApi'], 'stage' => $v['stage'], 'sha256' => self::hash($raw)];
                $log("  {$slug} ({$v['stage']})");
            }
        }
        if ($meta === []) {
            throw new \RuntimeException("HubSpot publishes no spec for version {$version}");
        }
        ksort($meta);
        ksort($locked);
        file_put_contents("{$dir}/_meta.json", json_encode($meta, JSON_PRETTY_PRINT));

        $previous = $this->lock()[$version] ?? [];
        $lock = $this->lock();
        $lock[$version] = $locked;
        ksort($lock);
        file_put_contents($this->lockFile, json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return [
            'added' => array_values(array_diff(array_keys($locked), array_keys($previous))),
            'removed' => array_values(array_diff(array_keys($previous), array_keys($locked))),
            'changed' => array_keys(array_filter(
                $locked,
                static fn (array $s, string $slug) => isset($previous[$slug]) && $previous[$slug]['sha256'] !== $s['sha256'],
                ARRAY_FILTER_USE_BOTH,
            )),
        ];
    }

    /**
     * Loads the cached specs of $version, checking they are exactly the ones in the lock file.
     *
     * @return array<string, SpecFile> by slug
     */
    public function load(string $version): array
    {
        $metaFile = "{$this->cacheDir}/{$version}/_meta.json";
        $locked = $this->lock()[$version] ?? null;
        if ($locked === null) {
            throw new \RuntimeException("{$version} is not in specs.lock.json: run generator/bin/fetch-specs {$version}");
        }
        if (!is_file($metaFile)) {
            throw new \RuntimeException("No specs cached for {$version}: run generator/bin/fetch-specs {$version} --locked");
        }

        $specs = [];
        foreach (json_decode((string) file_get_contents($metaFile), true) as $slug => $m) {
            $raw = (string) file_get_contents("{$this->cacheDir}/{$version}/{$slug}.json");
            if (($locked[$slug]['sha256'] ?? null) !== self::hash($raw)) {
                throw new \RuntimeException("Cached spec {$version}/{$slug} differs from specs.lock.json: run fetch-specs {$version} (updates the lock) or fetch-specs {$version} --locked");
            }
            $specs[$slug] = new SpecFile($slug, $m['group'], $m['name'], $m['stage'], json_decode($raw, true, flags: JSON_THROW_ON_ERROR));
        }
        if ($missing = array_diff(array_keys($locked), array_keys($specs))) {
            throw new \RuntimeException("Specs locked but not cached for {$version}: " . implode(', ', $missing));
        }

        return $specs;
    }

    /**
     * Re-downloads exactly the locked specs (CI, fresh clone). Fails if HubSpot changed one since.
     */
    public function fetchLocked(string $version, callable $log): void
    {
        $locked = $this->lock()[$version] ?? throw new \RuntimeException("{$version} is not in specs.lock.json");
        $dir = "{$this->cacheDir}/{$version}";
        @mkdir($dir, 0777, true);
        $meta = [];
        $byUrl = [];
        foreach ($this->index()['results'] as $entry) {
            foreach ($entry['versions'] as $v) {
                $byUrl[$v['openApi']] = $entry;
            }
        }
        foreach ($locked as $slug => $spec) {
            $raw = self::get($spec['url']);
            if (self::hash($raw) !== $spec['sha256']) {
                throw new \RuntimeException("HubSpot changed {$version}/{$slug} since it was locked: run fetch-specs {$version} to update");
            }
            file_put_contents("{$dir}/{$slug}.json", $raw);
            $entry = $byUrl[$spec['url']] ?? ['group' => '?', 'name' => $slug];
            $meta[$slug] = ['group' => $entry['group'], 'name' => $entry['name'], 'stage' => $spec['stage']];
            $log("  {$slug}");
        }
        file_put_contents("{$dir}/_meta.json", json_encode($meta, JSON_PRETTY_PRINT));
    }

    /** Hash of the JSON content, independent of key order and formatting. */
    public static function hash(string $json): string
    {
        $canonical = static function (mixed $v) use (&$canonical): mixed {
            if (!is_array($v)) {
                return $v;
            }
            $v = array_map($canonical, $v);
            if (!array_is_list($v)) {
                ksort($v);
            }

            return $v;
        };

        return hash('sha256', json_encode($canonical(json_decode($json, true, flags: JSON_THROW_ON_ERROR)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, array<string, array{url: string, stage: string, sha256: string}>> */
    private function lock(): array
    {
        return is_file($this->lockFile) ? json_decode((string) file_get_contents($this->lockFile), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private static function get(string $url): string
    {
        for ($attempt = 1; ; ++$attempt) {
            $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60, 'user_agent' => 'hubspot-php-sdk-generator']]));
            if ($body !== false) {
                return $body;
            }
            if ($attempt >= 3) {
                throw new \RuntimeException("Download failed: {$url}");
            }
            sleep($attempt * 2);
        }
    }
}
