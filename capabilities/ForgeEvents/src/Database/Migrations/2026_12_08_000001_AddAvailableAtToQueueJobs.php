<?php

declare(strict_types=1);

use Modules\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Modules\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Modules\ForgeDatabaseSQL\DB\Attributes\Index;
use Modules\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Modules\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * Delays are stored as epoch milliseconds in `available_at`. NOT NULL DEFAULT 0
 * means existing rows are immediately runnable and avoids the driver split on
 * NULL ordering. `process_at` keeps being written for rollback compatibility.
 */
#[GroupMigration(name: 'queues')]
#[AddColumn(table: 'queue_jobs', name: 'available_at', type: ColumnType::BIGINT, nullable: false, default: 0)]
#[Index(columns: ['queue', 'priority', 'available_at', 'id'], name: 'idx_queue_claim', table: 'queue_jobs')]
class AddAvailableAtToQueueJobs extends Migration
{
}
