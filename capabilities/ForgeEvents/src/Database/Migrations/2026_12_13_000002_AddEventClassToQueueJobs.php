<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * The event class as its own column.
 *
 * Before this, maintenance seeding found a chain with `payload LIKE
 * '%ClassName%'`, which is O(rows x classes) on every request, matches
 * substrings, and cannot use an index. Rows written before this migration have
 * NULL; the seeding code treats NULL as live and lets the rows drain.
 */
#[GroupMigration(name: 'queues')]
#[AddColumn(table: 'queue_jobs', name: 'event_class', type: ColumnType::STRING, length: 255, nullable: true)]
#[Index(columns: ['queue', 'event_class'], name: 'idx_queue_event_class', table: 'queue_jobs')]
class AddEventClassToQueueJobs extends Migration
{
}
