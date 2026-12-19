<?php

declare(strict_types=1);

namespace Capability\ForgeSqlOrm\Traits;

use Capability\ForgeSqlOrm\ORM\Attributes\Column;
use Capability\ForgeSqlOrm\ORM\Values\Cast;

trait HasMetaData
{
    #[Column(cast: Cast::JSON)]
    public ?array $metadata = null;
}
