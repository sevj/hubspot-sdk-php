<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

final class Operation
{
    /**
     * @param string $path request path, version included, path params as {name} (already renamed)
     * @param array<string, mixed> $op OpenAPI operation, parameters merged and renamed
     */
    public function __construct(
        public readonly SpecFile $spec,
        public readonly string $method,
        public readonly string $path,
        public readonly array $op,
        public string $name = '',
        /** path parameter bound to the API instance (CRM objects: objectType) */
        public readonly ?string $boundParam = null,
    ) {
    }

    /** Key used in overrides: "METHOD /path/with/{version}/placeholder". */
    public function key(string $version): string
    {
        return $this->method . ' ' . preg_replace('#/' . preg_quote($version, '#') . '(?=/|$)#', '/{version}', $this->path);
    }
}
