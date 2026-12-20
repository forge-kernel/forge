<?php

declare(strict_types=1);

namespace Capability\ForgeTesting\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class Test
{
    public function __construct(
        public ?string $description = null
    ) {
    }
}
