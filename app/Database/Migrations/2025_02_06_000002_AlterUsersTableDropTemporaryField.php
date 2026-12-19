<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\DropColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

#[GroupMigration(name: 'users')]
#[DropColumn(table: 'users', name: 'temporary_field')]
class AlterUsersTableDropTemporaryField extends Migration
{
    // Declarative migration - removes the temporary_field column
}
