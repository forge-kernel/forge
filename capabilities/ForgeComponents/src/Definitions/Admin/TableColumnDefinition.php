<?php
declare(strict_types=1);

namespace Capability\ForgeComponents\Definitions\Admin;

final readonly class TableColumnDefinition
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $sortable = false,
    ) {
    }
}
