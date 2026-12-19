<?php
declare(strict_types=1);

namespace Capability\ForgeSqlOrm\ORM\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Hidden
{
}