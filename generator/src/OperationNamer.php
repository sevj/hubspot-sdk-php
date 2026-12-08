<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * Derives method names from HTTP method + path, because HubSpot's operationIds are not usable
 * ("get-/crm/objects/2026-09/contacts_/crm/objects/2026-09-beta/{objectType}").
 *
 *   GET    /contacts                 list        GET  /site-pages/{id}/revisions  listSitePageRevisions
 *   POST   /contacts                 create      POST /batch/create               batchCreate
 *   GET    /contacts/{id}            get         POST /gdpr-delete                gdprDelete
 *   PATCH  /contacts/{id}            update      PUT  (no PATCH on same path)     update..., else replace...
 *
 * Anything else, or a collision, is settled in generator/overrides.php.
 */
final class OperationNamer
{
    private const ACTIONS = [
        'create', 'read', 'update', 'upsert', 'archive', 'delete', 'search', 'merge', 'clone', 'publish', 'unpublish',
        'schedule', 'restore', 'purge', 'reset', 'validate', 'attach', 'detach', 'cancel', 'complete', 'send', 'import',
        'export', 'move', 'copy', 'replace', 'refresh', 'register', 'unregister', 'subscribe', 'unsubscribe', 'verify',
        'enable', 'disable', 'activate', 'deactivate', 'rollback', 'push-live', 'reset-draft', 'trigger', 'submit',
        'introspect', 'revoke',
    ];

    /** First words that make a multi-word segment an action ("detach-from-lang-group"). */
    private const VERBS = [
        'create', 'update', 'delete', 'archive', 'attach', 'detach', 'set', 'add', 'remove', 'move', 'rename',
        'reset', 'push', 'schedule', 'restore', 'publish', 'unpublish', 'clone', 'send', 'validate', 'cancel',
    ];

    /**
     * @param array<string, string> $overrides "METHOD /path/{version}/..." => method name
     * @param list<string> $ignoredSegments grouping segments left out of names (e.g. "multi-language")
     */
    public function __construct(private readonly string $version, private readonly array $overrides, private readonly array $ignoredSegments = [])
    {
    }

    public function name(ApiDefinition $api): void
    {
        $rests = $this->relativePaths($api);
        $byPath = [];
        foreach ($api->operations as $i => $op) {
            $byPath[implode('/', $rests[$i])][] = $op->method;
        }

        $names = [];
        foreach ($api->operations as $i => $op) {
            $rest = $rests[$i];
            $methodsHere = $byPath[implode('/', $rest)];
            $op->name = $this->overrides[$op->key($this->version)]
                ?? $this->derive($op, $rest, in_array('GET', $methodsHere, true), in_array('PATCH', $methodsHere, true));
            $names[$op->name][] = $op->key($this->version);
        }

        $clashes = array_filter($names, static fn (array $keys) => count($keys) > 1);
        if ($clashes !== []) {
            $msg = "Method name clash in {$api->fqcn()}, add entries to overrides.php 'operations':\n";
            foreach ($clashes as $name => $keys) {
                $msg .= "  {$name}: " . implode(' | ', $keys) . "\n";
            }
            throw new \RuntimeException($msg);
        }
    }

    /**
     * Path segments after the part every operation of the API shares (prefix, version, bound object type).
     *
     * @return array<int, list<string>>
     */
    private function relativePaths(ApiDefinition $api): array
    {
        $split = [];
        foreach ($api->operations as $i => $op) {
            $segments = array_values(array_filter(explode('/', $op->path), static fn ($s) => $s !== ''));
            $v = array_search($this->version, $segments, true);
            if ($v === false) {
                $split[$i] = [[], $segments];
                continue;
            }
            $after = array_slice($segments, $v + 1);
            if ($op->boundParam !== null && ($after[0] ?? null) === '{' . $op->boundParam . '}') {
                array_shift($after);
            }
            $split[$i] = [array_slice($segments, 0, $v), $after];
        }

        // Pre-version segments that differ between operations (e.g. /webhooks-journal/journal vs /subscriptions) stay in the name.
        $common = null;
        foreach ($split as [$before]) {
            $common ??= $before;
            $n = 0;
            while (isset($common[$n], $before[$n]) && $common[$n] === $before[$n]) {
                ++$n;
            }
            $common = array_slice($common, 0, $n);
        }
        $rests = [];
        foreach ($split as $i => [$before, $after]) {
            $rests[$i] = array_merge(array_slice($before, count($common ?? [])), $after);
        }

        // A literal first segment shared by every operation is the API itself (/scheduler/{v}/meetings/...).
        while (count($rests) > 1) {
            $first = array_unique(array_map(static fn (array $r) => $r[0] ?? '', $rests));
            if (count($first) !== 1 || $first[0] === '' || str_starts_with($first[0], '{') || in_array([], array_map(static fn (array $r) => array_slice($r, 1), $rests), true)) {
                break;
            }
            $rests = array_map(static fn (array $r) => array_slice($r, 1), $rests);
        }

        return $rests;
    }

    /** @param list<string> $rest */
    private function derive(Operation $op, array $rest, bool $getOnSamePath, bool $patchOnSamePath): string
    {
        $isParam = static fn (string $s) => str_starts_with($s, '{');
        $endsWithParam = $rest !== [] && $isParam(end($rest));
        $literals = array_values(array_filter($rest, static fn ($s) => !$isParam($s)));

        if ($literals !== [] && !$endsWithParam && $this->isAction(end($literals), $getOnSamePath)) {
            $action = array_pop($literals);
            $nouns = $this->noun($rest, exclude: [$action, 'batch']);
            // "create-language-variation" => verb "create", complement "LanguageVariation" after the nouns.
            $words = Names::words($action);
            $verb = in_array($action, self::ACTIONS, true) ? Names::camel($action) : array_shift($words);
            $complement = in_array($action, self::ACTIONS, true) ? '' : implode('', array_map('ucfirst', $words));
            $prefix = in_array('batch', $literals, true) ? 'batch' . ucfirst($verb) : $verb;

            return $prefix . $nouns . $complement;
        }

        $noun = $this->noun($rest);

        return match ($op->method) {
            'GET' => ($this->returnsCollection($op) ? 'list' : 'get') . $noun,
            'POST' => 'create' . ($getOnSamePath ? $this->singularLast($noun) : $noun),
            'PATCH' => 'update' . $noun,
            'PUT' => ($patchOnSamePath ? 'replace' : 'update') . $noun,
            'DELETE' => 'delete' . $noun,
            default => strtolower($op->method) . $noun,
        };
    }

    /**
     * Pascal noun from the literal segments; a literal followed by a parameter names one item, so it is singularized.
     *
     * @param list<string> $rest
     * @param list<string> $exclude
     */
    private function noun(array $rest, array $exclude = []): string
    {
        $out = '';
        foreach ($rest as $i => $segment) {
            if (str_starts_with($segment, '{') || in_array($segment, $exclude, true) || in_array($segment, $this->ignoredSegments, true)) {
                continue;
            }
            $words = Names::words($segment);
            if (isset($rest[$i + 1]) && str_starts_with($rest[$i + 1], '{') && $words !== []) {
                $words[count($words) - 1] = Names::singular($words[count($words) - 1]);
            }
            $out .= implode('', array_map('ucfirst', $words));
        }

        return $out;
    }

    private function singularLast(string $pascal): string
    {
        if ($pascal === '') {
            return '';
        }
        $words = Names::words($pascal);
        $words[count($words) - 1] = Names::singular($words[count($words) - 1]);

        return implode('', array_map('ucfirst', $words));
    }

    /** A segment readable with GET is a resource, even when its name starts with a verb ("schedule-conversion"). */
    private function isAction(string $segment, bool $readable): bool
    {
        $words = Names::words($segment);

        return in_array($segment, self::ACTIONS, true)
            || in_array(end($words), self::ACTIONS, true)
            || (!$readable && count($words) > 1 && in_array($words[0], self::VERBS, true));
    }

    private function returnsCollection(Operation $op): bool
    {
        foreach ($op->op['responses'] ?? [] as $status => $response) {
            if ((int) $status < 200 || (int) $status >= 300) {
                continue;
            }
            $schema = $response['content']['application/json']['schema'] ?? null;
            if (isset($schema['$ref'])) {
                $schema = $op->spec->schema(SchemaRegistry::refName($schema['$ref']));
            }
            if (isset($schema['properties']['results']) || ($schema['type'] ?? null) === 'array') {
                return true;
            }
        }

        return false;
    }
}
