<?php

declare(strict_types=1);

namespace Capability\ForgeSqlOrm\Traits;


use Capability\ForgeSqlOrm\ORM\Attributes\Column;
use Capability\ForgeSqlOrm\ORM\Values\Cast;
use DateTimeImmutable;

trait HasTimeStamps
{
    #[Column(cast: Cast::DATETIME)]
    public ?DateTimeImmutable $created_at = null;

    #[Column(cast: Cast::DATETIME)]
    public ?DateTimeImmutable $updated_at = null;
}
