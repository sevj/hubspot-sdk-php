<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

/**
 * A PHP type mapped from an OpenAPI schema, with the code to hydrate it from decoded JSON.
 */
final class Type
{
    /**
     * @param string $php native type for signatures ("string", "array", "\Foo\Bar", "mixed")
     * @param string $doc phpdoc type ("list<\Foo\Bar>", "'a'|'b'")
     * @param \Closure(string): string|null $hydrator builds the hydration expression from a source expression; null = value used as is
     * @param string|null $model fqcn when the type is a generated model
     */
    public function __construct(
        public readonly string $php,
        public readonly string $doc,
        public readonly ?\Closure $hydrator = null,
        public readonly ?string $model = null,
    ) {
    }

    public function hydrate(string $expr): string
    {
        return $this->hydrator === null ? $expr : ($this->hydrator)($expr);
    }

    public function needsHydration(): bool
    {
        return $this->hydrator !== null;
    }

    /** Native type for an optional (nullable) slot. */
    public function nullablePhp(): string
    {
        return $this->php === 'mixed' ? 'mixed' : '?' . $this->php;
    }

    public function nullableDoc(): string
    {
        return $this->php === 'mixed' ? $this->doc : $this->doc . '|null';
    }
}
