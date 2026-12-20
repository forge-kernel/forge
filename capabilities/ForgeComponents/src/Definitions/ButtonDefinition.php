<?php
declare(strict_types=1);

namespace Capability\ForgeComponents\Definitions;

use Capability\ForgeComponents\Enums\ButtonSize;
use Capability\ForgeComponents\Enums\ButtonVariant;

final readonly class ButtonDefinition
{
    public function __construct(
        public string $type = 'submit',
        public ButtonVariant $variant = ButtonVariant::PRIMARY,
        public ButtonSize $size = ButtonSize::MD,
        public bool $block = false,
    ) {
    }
}
