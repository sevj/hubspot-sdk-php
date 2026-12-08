<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

final class ApiDefinition
{
    /**
     * @param list<Operation> $operations
     * @param list<string> $objectTypes CRM object families: types with a shortcut accessor
     */
    public function __construct(
        public readonly string $group,
        public readonly string $name,
        public readonly string $namespace,
        public readonly string $class,
        public readonly SpecFile $spec,
        public array $operations = [],
        public readonly ?string $boundParam = null,
        public array $objectTypes = [],
    ) {
    }

    public function fqcn(): string
    {
        return $this->namespace . '\\' . $this->class;
    }

    public function accessor(): string
    {
        return Names::camel($this->name);
    }
}
