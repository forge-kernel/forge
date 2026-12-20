<?php

declare(strict_types=1);

namespace Capability\ForgeTesting\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class BeforeEach
{
    public function __construct()
    {
    }
}
