<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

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
