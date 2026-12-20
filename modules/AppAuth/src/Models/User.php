<?php

declare(strict_types=1);

namespace Modules\AppAuth\Models;

use Modules\AppAuth\Dto\UserMetadataDto;
use Capability\ForgeAuth\Contracts\AuthUserInterface;
use Capability\ForgeAuth\Traits\HasRoles;
use Capability\ForgeSqlOrm\ORM\CanLoadRelations;
use Capability\ForgeSqlOrm\ORM\Values\Cast;
use Capability\ForgeSqlOrm\ORM\Values\Relate;
use Capability\ForgeSqlOrm\ORM\Values\Relation;
use Capability\ForgeSqlOrm\ORM\Values\RelationKind;
use Capability\ForgeSqlOrm\Traits\{HasTimeStamps};
use Capability\ForgeSqlOrm\ORM\Attributes\{Table, Column, ProtectedFields};
use Capability\ForgeSqlOrm\ORM\Model;

#[Table("users")]
#[ProtectedFields(["password"])]
class User extends Model implements AuthUserInterface
{
    use HasTimeStamps;
    use CanLoadRelations;
    use HasRoles;

    #[Column(primary: true, cast: Cast::INT)]
    public ?int $id = null;

    #[Column(cast: Cast::STRING)]
    public string $status;

    #[Column(cast: Cast::STRING)]
    public string $identifier;

    #[Column(cast: Cast::STRING)]
    public string $email;

    #[Column(cast: Cast::STRING)]
    public string $password;

    #[Column(cast: Cast::JSON)]
    public ?UserMetadataDto $metadata;

    #[Relate(RelationKind::HasOne, Profile::class, "user_id")]
    public function profile(): Relation
    {
        return self::describe(__FUNCTION__);
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getEmail(): string
    {
        return $this->email;
    }
}
