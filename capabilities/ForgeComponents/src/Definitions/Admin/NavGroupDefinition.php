<?php
declare(strict_types=1);

namespace Capability\ForgeComponents\Definitions\Admin;

final readonly class NavGroupDefinition
{
    /** @param NavItemDefinition[] $items */
    public function __construct(
        public string $heading = '',
        public array $items = [],
    ) {
    }
}
