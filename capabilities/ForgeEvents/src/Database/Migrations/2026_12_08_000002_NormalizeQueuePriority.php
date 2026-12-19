<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * QueuePriority used to be HIGH=3, NORMAL=2, LOW=1 while jobs were claimed with
 * `ORDER BY priority ASC`, so the most urgent job ran last. The enum is now
 * HIGH=1, NORMAL=2, LOW=3; this one-pass statement rewrites existing rows and
 * folds the old `100` schema default into NORMAL.
 */
#[GroupMigration(name: 'queues')]
final class NormalizeQueuePriority extends Migration
{
    public function up(): void
    {
        $this->execute(
            "UPDATE queue_jobs
                SET priority = CASE
                    WHEN priority = 3 THEN 1
                    WHEN priority = 1 THEN 3
                    ELSE 2
                END"
        );
    }

    public function down(): void
    {
        // The mapping is symmetric: 1 <-> 3, everything else becomes NORMAL.
        $this->execute(
            "UPDATE queue_jobs
                SET priority = CASE
                    WHEN priority = 1 THEN 3
                    WHEN priority = 3 THEN 1
                    ELSE 2
                END"
        );
    }
}
