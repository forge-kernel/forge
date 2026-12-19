<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\Column;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Attributes\Table;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * Who is running right now.
 *
 * `id` is the same string a worker writes into `queue_jobs.worker_id`, so a
 * registry row joins to live work without a second identifier. `status` is
 * cosmetic: liveness is decided by `last_seen_at`, so a `kill -9` needs no
 * cleanup.
 */
#[GroupMigration(name: 'queues')]
#[Table(name: 'queue_workers')]
#[Index(columns: ['last_seen_at'], name: 'idx_queue_workers_seen')]
class CreateQueueWorkersTable extends Migration
{
    #[Column(name: 'id', type: ColumnType::STRING, length: 64, primaryKey: true)]
    public readonly string $id;

    #[Column(name: 'host', type: ColumnType::STRING, length: 255)]
    public readonly string $host;

    #[Column(name: 'pid', type: ColumnType::INTEGER)]
    public readonly int $pid;

    #[Column(name: 'queues', type: ColumnType::JSON, nullable: true)]
    public readonly ?string $queues;

    #[Column(name: 'started_at', type: ColumnType::INTEGER)]
    public readonly int $started_at;

    #[Column(name: 'last_seen_at', type: ColumnType::INTEGER)]
    public readonly int $last_seen_at;

    #[Column(name: 'jobs_processed', type: ColumnType::INTEGER, default: 0)]
    public readonly int $jobs_processed;

    #[Column(name: 'status', type: ColumnType::STRING, length: 16, default: 'running')]
    public readonly string $status;
}
