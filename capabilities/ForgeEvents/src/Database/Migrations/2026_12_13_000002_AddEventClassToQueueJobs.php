<?php

declare(strict_types=1);

use Modules\ForgeDatabaseSQL\DB\Attributes\AddColumn;
use Modules\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Modules\ForgeDatabaseSQL\DB\Attributes\Index;
use Modules\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Modules\ForgeDatabaseSQL\DB\Migrations\Migration;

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
