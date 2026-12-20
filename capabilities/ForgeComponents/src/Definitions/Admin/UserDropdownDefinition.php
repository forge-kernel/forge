<?php
declare(strict_types=1);

namespace Capability\ForgeComponents\Definitions\Admin;

final readonly class UserDropdownDefinition
{
    /** @param DropdownItemDefinition[] $items */
    public function __construct(
        public string $name = '',
        public string $email = '',
        public string $avatar = '',
        public array $items = [],
    ) {
    }
}
