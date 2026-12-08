<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * Turns specs into API classes: one per spec, except CRM object specs (contacts, deals...) which share
 * an identical shape and are merged into a single generic API bound to an object type.
 */
final class ApiPlanner
{
    /** @var array<string, string> slug => spec name */
    private array $specNames = [];

    /** @param array<string, mixed> $overrides */
    public function __construct(
        private readonly string $version,
        private readonly string $versionNamespace,
        private readonly array $overrides,
    ) {
    }

    public function groupName(SpecFile $spec): string
    {
        return $this->overrides['groups'][$spec->group] ?? Names::className($spec->group);
    }

    public function apiName(SpecFile $spec): string
    {
        if ($this->familyOf($spec) !== null) {
            return $this->overrides['families'][$this->familyOf($spec)]['name'];
        }

        return $this->overrides['apis'][$spec->slug] ?? Names::className($spec->name);
    }

    public function apiNamespace(SpecFile $spec): string
    {
        return $this->versionNamespace . '\\' . $this->groupName($spec) . '\\' . $this->apiName($spec);
    }

    /**
     * @param array<string, SpecFile> $specs
     * @return array<string, ApiDefinition> by fqcn
     */
    public function plan(array $specs): array
    {
        $apis = [];
        // The canonical spec of a family goes first: its operations and summaries win the deduplication.
        $canonical = array_column($this->overrides['families'] ?? [], 'canonical');
        uasort($specs, static fn (SpecFile $a, SpecFile $b) => [!in_array($a->slug, $canonical, true), $a->slug] <=> [!in_array($b->slug, $canonical, true), $b->slug]);
        [$owners, $homes] = $this->ownership($specs);
        foreach ($specs as $spec) {
            $family = $this->familyOf($spec);
            $ns = $this->apiNamespace($spec);
            $class = $this->apiName($spec) . 'Api';
            $fqcn = $ns . '\\' . $class;
            $apis[$fqcn] ??= new ApiDefinition(
                $this->groupName($spec), $this->apiName($spec), $ns, $class, $spec,
                boundParam: $family === null ? null : 'objectType',
            );
            $api = $apis[$fqcn];

            foreach ($spec->operations() as [$method, $path, $op]) {
                if (!$this->isHome($spec, $method, $path, $owners, $homes)) {
                    continue;
                }
                // Other specs repeat the generic /crm/objects/... endpoints: they belong to the family API.
                $target = $api;
                $targetFamily = $family ?? $this->familyOfPath($path);
                if ($family === null && $targetFamily !== null) {
                    $target = $this->familyApi($apis, $targetFamily, $spec);
                }
                $operation = $targetFamily === null
                    ? new Operation($spec, $method, $path, $op)
                    : $this->familyOperation($spec, $method, $path, $op, $target, $targetFamily);
                $dedupKey = $operation->method . ' ' . preg_replace('/\{[^}]+\}/', '{}', $operation->path);
                foreach ($target->operations as $existing) {
                    if ($existing->method . ' ' . preg_replace('/\{[^}]+\}/', '{}', $existing->path) === $dedupKey) {
                        continue 2;
                    }
                }
                $target->operations[] = $operation;
            }
        }

        $apis = array_filter($apis, static fn (ApiDefinition $a) => $a->operations !== []);
        $errors = [];
        foreach ($apis as $api) {
            sort($api->objectTypes);
            $api->objectTypes = array_values(array_unique($api->objectTypes));
            try {
                (new OperationNamer($this->version, $this->overrides['operations'] ?? [], $this->overrides['ignoredSegments'] ?? []))->name($api);
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($errors !== []) {
            throw new \RuntimeException(implode("\n", $errors));
        }
        ksort($apis);

        return $apis;
    }

    /**
     * Some specs repeat another spec's endpoints (Webhooks repeats Webhooks Journal). Each spec's "home" is
     * its most frequent path prefix before the version.
     *
     * @param array<string, SpecFile> $specs
     * @return array{array<string, list<string>>, array<string, string>} [op key => slugs, slug => home prefix]
     */
    private function ownership(array $specs): array
    {
        $owners = [];
        $homes = [];
        foreach ($specs as $spec) {
            $this->specNames[$spec->slug] = $spec->name;
            $prefixes = [];
            foreach ($spec->operations() as [$method, $path]) {
                $owners[$method . ' ' . $path][] = $spec->slug;
                $prefix = $this->prefixOf($path);
                $prefixes[$prefix] = ($prefixes[$prefix] ?? 0) + 1;
            }
            arsort($prefixes);
            $homes[$spec->slug] = (string) array_key_first($prefixes);
        }

        return [$owners, $homes];
    }

    /**
     * A duplicated operation is kept only in the one spec it clearly belongs to; when unclear, in all of them.
     *
     * @param array<string, list<string>> $owners
     * @param array<string, string> $homes
     */
    private function isHome(SpecFile $spec, string $method, string $path, array $owners, array $homes): bool
    {
        $slugs = $owners[$method . ' ' . $path] ?? [];
        if (count($slugs) < 2 || $this->familyOfPath($path) !== null) {
            return true;
        }
        $prefix = $this->prefixOf($path);
        // First choice: the spec named like a segment of the path ("Webhooks Journal" for /webhooks-journal/...).
        $segments = explode('/', $prefix);
        $matching = array_values(array_filter($slugs, fn (string $slug) => in_array(implode('-', Names::words($this->specNames[$slug])), $segments, true)));
        if (count($matching) !== 1) {
            // Otherwise: the spec whose most frequent prefix is this one.
            $matching = array_values(array_filter($slugs, static fn (string $slug) => $homes[$slug] === $prefix));
        }

        return count($matching) !== 1 || $matching[0] === $spec->slug;
    }

    private function prefixOf(string $path): string
    {
        $pos = strpos($path, '/' . $this->version);

        return $pos === false ? $path : substr($path, 0, $pos);
    }

    private function familyOfPath(string $path): ?string
    {
        foreach ($this->overrides['families'] ?? [] as $id => $family) {
            if (str_starts_with($path, str_replace('{version}', $this->version, $family['prefix']))) {
                return $id;
            }
        }

        return null;
    }

    /** @param array<string, ApiDefinition> $apis */
    private function familyApi(array &$apis, string $familyId, SpecFile $spec): ApiDefinition
    {
        $family = $this->overrides['families'][$familyId];
        $group = $this->groupName($spec);
        $ns = $this->versionNamespace . '\\' . $group . '\\' . $family['name'];
        $fqcn = $ns . '\\' . $family['name'] . 'Api';

        return $apis[$fqcn] ??= new ApiDefinition($group, $family['name'], $ns, $family['name'] . 'Api', $spec, boundParam: 'objectType');
    }

    /** A spec belongs to a family when all its paths live under the family prefix. */
    public function familyOf(SpecFile $spec): ?string
    {
        foreach ($this->overrides['families'] ?? [] as $id => $family) {
            if (in_array($spec->slug, $family['exclude'] ?? [], true)) {
                continue;
            }
            $prefix = str_replace('{version}', $this->version, $family['prefix']);
            $paths = array_keys($spec->data['paths'] ?? []);
            if ($paths === []) {
                continue;
            }
            $literalTypes = 0;
            foreach ($paths as $path) {
                if (!str_starts_with($path, $prefix)) {
                    continue 2;
                }
                $rest = explode('/', substr($path, strlen($prefix)));
                if ($rest[0][0] !== '{') {
                    ++$literalTypes;
                    // Only the standard object operations: /x, /x/{id}, /x/batch/..., /x/search, /x/{id}/associations/...
                    if (isset($rest[1]) && $rest[1][0] !== '{' && !in_array($rest[1], $family['literalOps'], true)) {
                        continue 2;
                    }
                }
            }
            if ($literalTypes > 0) {
                return $id;
            }
        }

        return null;
    }

    /** Rewrites /crm/objects/{v}/contacts/{contactId}/... into /crm/objects/{v}/{objectType}/{objectId}/... */
    private function familyOperation(SpecFile $spec, string $method, string $path, array $op, ApiDefinition $api, string $familyId): Operation
    {
        $family = $this->overrides['families'][$familyId];
        $prefix = str_replace('{version}', $this->version, $family['prefix']);
        $rest = explode('/', substr($path, strlen($prefix)));
        $renames = [];

        if ($rest[0][0] === '{') {
            $renames[trim($rest[0], '{}')] = 'objectType';
        } elseif (preg_match('/^\d+-\d+$/', $rest[0])) {
            // Some specs use the numeric type id (0-3 for deals): the shortcut is named after the spec.
            $api->objectTypes[] = strtolower(implode('_', Names::words($spec->name)));
        } else {
            $api->objectTypes[] = $rest[0];
        }
        $rest[0] = '{objectType}';
        if (isset($rest[1]) && $rest[1][0] === '{') {
            $renames[trim($rest[1], '{}')] = 'objectId';
            $rest[1] = '{objectId}';
        }

        $params = [];
        foreach ($op['parameters'] as $param) {
            if (($param['in'] ?? '') === 'path' && isset($renames[$param['name']])) {
                $param['name'] = $renames[$param['name']];
            }
            $params[] = $param;
        }
        if (!in_array('objectType', $renames, true)) {
            $params[] = ['name' => 'objectType', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
        }
        $op['parameters'] = $params;
        // Summaries come from one object spec ("Retrieve contacts"): make them generic.
        $plural = strtolower($spec->name);
        $op['summary'] = $this->familyOf($spec) === null ? ($op['summary'] ?? '') : str_ireplace([$plural, Names::singular($plural)], ['objects', 'object'], (string) ($op['summary'] ?? ''));

        return new Operation($spec, $method, $prefix . implode('/', $rest), $op, boundParam: 'objectType');
    }
}
