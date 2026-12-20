<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Routing;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Endpoint
{
    public function __construct(
        public string $path = '',
        public string $method = "GET",
        public array $middleware = [],
        public array $permissions = [],
        public bool $override = false,
    ) {}
}
