<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\DropColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

#[GroupMigration(name: 'users')]
#[AddColumn(table: 'users', name: 'phone', type: ColumnType::STRING, length: 20, nullable: true)]
#[Index(columns: ['phone'], name: 'idx_users_phone')]
class AlterUsersTableAddPhoneColumn extends Migration
{
    // Declarative migration - no code needed!
    // The attributes above define the ALTER TABLE operations
}
