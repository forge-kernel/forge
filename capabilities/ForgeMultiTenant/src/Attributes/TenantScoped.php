<?php
declare(strict_types=1);

namespace Capability\ForgeMultiTenant\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class TenantScoped {}