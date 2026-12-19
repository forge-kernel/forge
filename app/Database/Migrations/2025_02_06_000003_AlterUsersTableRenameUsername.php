<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\RenameColumn;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

#[GroupMigration(name: 'users')]
#[RenameColumn(table: 'users', old: 'username', newName: 'user_name')]
class AlterUsersTableRenameUsername extends Migration
{
    // Declarative migration - renames username to user_name
}
