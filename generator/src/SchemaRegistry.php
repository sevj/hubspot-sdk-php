<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * Deduplicates component schemas across every spec of a version.
 *
 * HubSpot repeats the same schemas (Error, SimplePublicObject...) in dozens of specs. A schema whose
 * structure (descriptions and examples ignored, referenced schemas compared deeply) is identical in
 * two specs or more becomes one shared class in {Version}\Model. Any other variant stays in its own
 * API namespace.
 */
final class SchemaRegistry
{
    /** @var array<string, array<string, string>> slug => schema name => fqcn */
    private array $fqcn = [];
    /** @var array<string, array{SpecFile, string}> fqcn => [spec, schema name] */
    private array $origin = [];
    /** @var array<string, string> "slug#name" => structural hash */
    private array $hashes = [];

    /**
     * @param array<string, SpecFile> $specs
     * @param \Closure(SpecFile): string $apiNamespace
     */
    public function __construct(array $specs, string $versionNamespace, \Closure $apiNamespace)
    {
        $variants = []; // name => hash => list<slug>
        foreach ($specs as $spec) {
            foreach (array_keys($spec->schemas()) as $name) {
                $variants[$name][$this->hash($spec, $name)][] = $spec->slug;
            }
        }

        $hashOwner = [];
        foreach ($variants as $name => $byHash) {
            uasort($byHash, static fn (array $a, array $b) => count($b) <=> count($a));
            $first = true;
            foreach ($byHash as $hash => $slugs) {
                $shared = $first && count($slugs) > 1;
                $first = false;
                foreach ($slugs as $slug) {
                    $ns = $shared ? $versionNamespace . '\\Model' : $apiNamespace($specs[$slug]) . '\\Model';
                    $fqcn = $ns . '\\' . Names::className($name);
                    if (isset($hashOwner[$fqcn]) && $hashOwner[$fqcn] !== $hash) {
                        throw new \RuntimeException("Two different schemas map to {$fqcn} (spec {$slug}): add an override");
                    }
                    $hashOwner[$fqcn] = $hash;
                    $this->fqcn[$slug][$name] = $fqcn;
                    $this->origin[$fqcn] ??= [$specs[$slug], $name];
                }
            }
        }
    }

    public function fqcn(SpecFile $spec, string $ref): string
    {
        $name = self::refName($ref);

        return $this->fqcn[$spec->slug][$name] ?? throw new \RuntimeException("Unknown schema {$ref} in {$spec->slug}");
    }

    /** @return array{SpecFile, string} */
    public function origin(string $fqcn): array
    {
        return $this->origin[$fqcn];
    }

    public static function refName(string $ref): string
    {
        return substr($ref, strrpos($ref, '/') + 1);
    }

    private function hash(SpecFile $spec, string $name, array $stack = []): string
    {
        $key = $spec->slug . '#' . $name;
        if (isset($this->hashes[$key])) {
            return $this->hashes[$key];
        }
        if (in_array($key, $stack, true)) {
            return 'cycle:' . $name;
        }
        $stack[] = $key;
        $normalized = $this->normalize($spec->schema($name) ?? [], $spec, $stack);

        return $this->hashes[$key] = md5($name . json_encode($normalized));
    }

    private function normalize(mixed $schema, SpecFile $spec, array $stack): mixed
    {
        if (!is_array($schema)) {
            return $schema;
        }
        $out = [];
        foreach ($schema as $k => $v) {
            if (in_array($k, ['description', 'example', 'examples', 'title', 'externalDocs'], true) && !array_is_list($schema)) {
                continue;
            }
            if ($k === '$ref') {
                $out['$ref'] = $this->hash($spec, self::refName($v), $stack);
            } elseif ($k === 'properties' && is_array($v)) {
                $props = [];
                foreach ($v as $prop => $propSchema) {
                    $props[$prop] = $this->normalize($propSchema, $spec, $stack);
                }
                ksort($props);
                $out[$k] = $props;
            } else {
                $out[$k] = $this->normalize($v, $spec, $stack);
            }
        }
        if (!array_is_list($out)) {
            ksort($out);
        }

        return $out;
    }
}
