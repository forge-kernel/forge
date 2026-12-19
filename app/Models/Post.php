<?php

declare(strict_types=1);

namespace App\Models;

use Capability\ForgeSqlOrm\ORM\Attributes\Column;
use Capability\ForgeSqlOrm\ORM\Attributes\Table;
use Capability\ForgeSqlOrm\ORM\Model;
use Capability\ForgeSqlOrm\ORM\Values\Cast;
use Capability\ForgeSqlOrm\Traits\HasMetaData;
use Capability\ForgeSqlOrm\Traits\HasTimeStamps;

#[Table("posts")]
class Post extends Model
{
    use HasTimeStamps;
    use HasMetaData;

    #[Column(primary: true, cast: Cast::STRING)]
    public int $id;

    #[Column(cast: Cast::STRING)]
    public string $title;

    #[Column(cast: Cast::STRING)]
    public string $content;
    #[Column(cast: Cast::STRING)]
    public string $tenant_id;

    public function metadata(): array
    {
        return [];
    }

}
