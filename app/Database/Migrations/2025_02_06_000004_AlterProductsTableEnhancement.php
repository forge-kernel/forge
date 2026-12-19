<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\DropColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Attributes\RenameColumn;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * Example of comprehensive ALTER TABLE operations using attributes
 * 
 * This migration demonstrates:
 * - Adding columns with various types
 * - Dropping deprecated columns
 * - Renaming columns for better naming
 * - Adding indexes on new columns
 */
#[GroupMigration(name: 'products')]
#[AddColumn(table: 'products', name: 'sku', type: ColumnType::STRING, length: 50, nullable: false)]
#[AddColumn(table: 'products', name: 'weight', type: ColumnType::DECIMAL, precision: 10, scale: 3, nullable: true)]
#[AddColumn(table: 'products', name: 'is_featured', type: ColumnType::BOOLEAN, default: false)]
#[RenameColumn(table: 'products', old: 'prod_name', newName: 'name')]
#[DropColumn(table: 'products', name: 'legacy_field')]
#[Index(columns: ['sku'], name: 'idx_products_sku', unique: true)]
#[Index(columns: ['is_featured'], name: 'idx_products_featured')]
class AlterProductsTableEnhancement extends Migration
{
    // All operations defined declaratively via attributes
    // Clean, readable, and maintainable
}
