<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Models;

use Capability\ForgeSqlOrm\ORM\Values\Cast;
use Capability\ForgeSqlOrm\Traits\HasTimeStamps;
use Capability\ForgeSqlOrm\ORM\Attributes\{Table, Column};

#[Table("permissions")]
class Permission extends \Capability\ForgeSqlOrm\ORM\Model
{
    use HasTimeStamps;

    #[Column(primary: true, cast: Cast::INT)]
    public ?int $id = null;

    #[Column(cast: Cast::STRING)]
    public string $name;

    #[Column(cast: Cast::STRING)]
    public ?string $description = null;
}