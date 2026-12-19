<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\Column;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Attributes\MetaData;
use Capability\ForgeDatabaseSQL\DB\Attributes\SoftDelete;
use Capability\ForgeDatabaseSQL\DB\Attributes\Status;
use Capability\ForgeDatabaseSQL\DB\Attributes\Table;
use Capability\ForgeDatabaseSQL\DB\Attributes\Timestamps;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Enums\ConfirmedStatus;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

#[GroupMigration(name: "user")]
#[Table(name: "profiles")]
#[Index(columns: ["user_id"], name: "idx_profiles_user_id")]
#[Status(column: "email_confirmed", enum: ConfirmedStatus::class)]
#[Status(column: "phone_confirmed", enum: ConfirmedStatus::class)]
#[MetaData]
#[Timestamps]
#[SoftDelete]
class CreateProfilesTable extends Migration
{
    #[Column(name: "id", type: ColumnType::INTEGER, primaryKey: true)]
    public readonly int $id;

    #[Column(name: "user_id", type: ColumnType::INTEGER)]
    public readonly int $userId;

    #[Column(name: "first_name", type: ColumnType::STRING, length: 255)]
    public readonly string $firstName;

    #[
        Column(
            name: "last_name",
            type: ColumnType::STRING,
            length: 255,
            nullable: true,
        ),
    ]
    public readonly string $lastName;

    #[
        Column(
            name: "avatar",
            type: ColumnType::STRING,
            length: 255,
            nullable: true,
        ),
    ]
    public readonly string $avatar;

    #[
        Column(
            name: "email",
            type: ColumnType::STRING,
            length: 255,
            unique: true,
            nullable: true,
        ),
    ]
    public readonly string $email;

    #[
        Column(
            name: "phone",
            type: ColumnType::STRING,
            length: 255,
            unique: true,
            nullable: true,
        ),
    ]
    public readonly string $phone;

    #[
        Column(
            name: "pending_email",
            type: ColumnType::STRING,
            length: 255,
            nullable: true,
        ),
    ]
    public readonly string $pendingEmail;

    #[
        Column(
            name: "pending_phone",
            type: ColumnType::STRING,
            length: 255,
            nullable: true,
        ),
    ]
    public readonly string $pendingPhone;
}
