<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Model;

interface Model extends \JsonSerializable
{
    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static;

    /** @return array<string, mixed> the JSON shape HubSpot expects, unset optional fields omitted */
    public function toArray(): array;
}
