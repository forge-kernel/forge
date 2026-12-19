<?php
declare(strict_types=1);

namespace Capability\ForgeSqlOrm\ORM\Traits;

use Capability\ForgeSqlOrm\ORM\Attributes\Column;
use Capability\ForgeSqlOrm\ORM\Values\Cast;
use DateTimeImmutable;

trait SoftDeletes
{
    #[Column(cast: Cast::DATETIME)]
    public ?DateTimeImmutable $deleted_at = null;
}
