<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * Leases replace "reserved forever".
 *
 * `reserved_until` is epoch milliseconds and 0 means free, the same convention
 * as `available_at`, so no driver has to sort NULLs. `worker_id` is written at
 * claim; it identifies the process that holds the job.
 */
#[GroupMigration(name: 'queues')]
#[AddColumn(table: 'queue_jobs', name: 'reserved_until', type: ColumnType::BIGINT, nullable: false, default: 0)]
#[AddColumn(table: 'queue_jobs', name: 'worker_id', type: ColumnType::STRING, length: 64, nullable: true)]
#[Index(columns: ['reserved_until'], name: 'idx_queue_lease', table: 'queue_jobs')]
class AddLeasesToQueueJobs extends Migration
{
}
