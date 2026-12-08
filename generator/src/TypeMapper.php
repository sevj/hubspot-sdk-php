<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

final class TypeMapper
{
    private const H = 'Hydrator';

    /** @var array<string, true> models reached while mapping, to generate */
    public array $models = [];

    public function __construct(private readonly SchemaRegistry $registry)
    {
    }

    public function registry(): SchemaRegistry
    {
        return $this->registry;
    }

    /** @param array<string, mixed> $schema */
    public function map(array $schema, SpecFile $spec): Type
    {
        if (isset($schema['$ref'])) {
            return $this->ref($schema['$ref'], $spec);
        }
        if (isset($schema['allOf']) && count($schema['allOf']) === 1) {
            return $this->map($schema['allOf'][0], $spec);
        }
        if (isset($schema['oneOf']) || isset($schema['anyOf']) || isset($schema['allOf'])) {
            return new Type('mixed', 'mixed');
        }

        $type = $schema['type'] ?? (isset($schema['properties']) ? 'object' : null);

        return match ($type) {
            'string' => $this->string($schema),
            'integer' => new Type('int', $this->enumDoc($schema) ?? 'int'),
            'number' => new Type('float', 'float', static fn (string $e) => self::H . "::float({$e})"),
            'boolean' => new Type('bool', 'bool'),
            'array' => $this->list($schema['items'] ?? [], $spec),
            'object' => $this->object($schema, $spec),
            default => new Type('mixed', 'mixed'),
        };
    }

    /**
     * Generated models referenced anywhere in $schema (through arrays, maps and non-model aliases).
     *
     * @param array<string, mixed> $schema
     * @return list<string> fqcns
     */
    public function referencedModels(array $schema, SpecFile $spec, array $seen = []): array
    {
        $found = [];
        array_walk_recursive($schema, function ($value, $key) use (&$found, $spec, $seen): void {
            if ($key !== '$ref' || !is_string($value)) {
                return;
            }
            $target = $spec->schema(SchemaRegistry::refName($value));
            if ($target === null || in_array($value, $seen, true)) {
                return;
            }
            if (self::isModelSchema($target)) {
                $found[] = $this->registry->fqcn($spec, $value);
            } else {
                array_push($found, ...$this->referencedModels($target, $spec, [...$seen, $value]));
            }
        });

        return array_values(array_unique($found));
    }

    /** True when the schema becomes a generated class (an object with declared properties). */
    public static function isModelSchema(array $schema): bool
    {
        return ($schema['type'] ?? 'object') === 'object' && !empty($schema['properties']) && !isset($schema['oneOf'], $schema['anyOf']);
    }

    private function ref(string $ref, SpecFile $spec): Type
    {
        $target = $spec->schema(SchemaRegistry::refName($ref)) ?? throw new \RuntimeException("Unresolvable {$ref} in {$spec->slug}");
        if (!self::isModelSchema($target)) {
            return $this->map($target, $spec);
        }
        $fqcn = '\\' . $this->registry->fqcn($spec, $ref);
        $this->models[ltrim($fqcn, '\\')] = true;

        return new Type($fqcn, $fqcn, static fn (string $e) => self::H . "::model({$e}, {$fqcn}::class)", ltrim($fqcn, '\\'));
    }

    private function string(array $schema): Type
    {
        return match ($schema['format'] ?? null) {
            'date-time' => new Type('\\DateTimeImmutable', '\\DateTimeImmutable', static fn (string $e) => self::H . "::dateTime({$e})"),
            'binary' => new Type('mixed', 'mixed'),
            default => new Type('string', $this->enumDoc($schema) ?? 'string'),
        };
    }

    private function list(array $items, SpecFile $spec): Type
    {
        $inner = $this->map($items, $spec);
        if ($inner->model !== null) {
            $class = $inner->php;

            return new Type('array', "list<{$inner->doc}>", static fn (string $e) => self::H . "::models({$e}, {$class}::class)");
        }
        $hydrator = $inner->needsHydration()
            ? static fn (string $e) => self::H . "::list({$e}, static fn (mixed \$v) => " . $inner->hydrate('$v') . ')'
            : null;

        return new Type('array', "list<{$inner->doc}>", $hydrator);
    }

    private function object(array $schema, SpecFile $spec): Type
    {
        $additional = $schema['additionalProperties'] ?? null;
        if (empty($schema['properties']) && is_array($additional) && $additional !== []) {
            $inner = $this->map($additional, $spec);
            if ($inner->model !== null) {
                $class = $inner->php;

                return new Type('array', "array<string, {$inner->doc}>", static fn (string $e) => self::H . "::modelMap({$e}, {$class}::class)");
            }
            // HubSpot sends null for empty values in maps (e.g. CRM properties), whatever the spec says.
            $hydrator = $inner->needsHydration()
                ? static fn (string $e) => self::H . "::map({$e}, static fn (mixed \$v) => " . $inner->hydrate('$v') . ')'
                : null;

            return new Type('array', "array<string, {$inner->nullableDoc()}>", $hydrator);
        }

        // Inline objects with properties stay plain arrays: naming generated classes for them is not worth it.
        return new Type('array', 'array<string, mixed>');
    }

    private function enumDoc(array $schema): ?string
    {
        if (empty($schema['enum'])) {
            return null;
        }

        return implode('|', array_map(static fn ($v) => is_string($v) ? "'" . addcslashes($v, "'\\") . "'" : (string) $v, $schema['enum']));
    }
}
