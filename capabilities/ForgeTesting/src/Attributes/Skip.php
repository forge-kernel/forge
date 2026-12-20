<?php

declare(strict_types=1);

namespace Capability\ForgeTesting\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS|Attribute::TARGET_METHOD)]
final class Skip
{
    public function __construct(
        public string $reason
    ) {
    }
}
