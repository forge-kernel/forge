<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\DI\Container;
use PDO;

/**
 * Test helpers.
 *
 * The test harness' refreshDatabase()/runMigrations() are empty stubs, so the
 * tests below insert their own fixtures and keep the schema they need. Each
 * test uses a unique queue name and clears it afterwards.
 */
trait QueueTestSupport
{
    private function queueBuilder(): QueryBuilderInterface
    {
        return Container::getInstance()->get(QueryBuilderInterface::class);
    }

    private function databaseQueue(): DatabaseQueue
    {
        return new DatabaseQueue($this->queueBuilder());
    }

    /**
     * push() is void on the contract; this returns the new row id for fixtures.
     */
    private function pushJob(string $payload, int $priority, int $delayMs, int $maxRetries, string $queue): int
    {
        $this->databaseQueue()->push($payload, $priority, $delayMs, $maxRetries, $queue);

        return (int) $this->queueBuilder()->getConnection()->getPdo()->lastInsertId();
    }

    private function uniqueQueue(): string
    {
        return 'test_' . bin2hex(random_bytes(4));
    }

    private function clearQueue(string $queue): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', $queue)
            ->delete();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function queueRow(int $id): ?array
    {
        return $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $id)
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function queueRows(string $queue): array
    {
        return $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', $queue)
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * @param class-string $class
     */
    private function queuePayload(string $class, Event $metadata, int $version = 1): string
    {
        return serialize([
            'event' => new $class('fixture'),
            'class' => $class,
            'metadata' => $metadata,
            'payload_version' => $version,
            'attempts' => 0,
        ]);
    }

    /**
     * The suite creates its own SQLite schema because the harness migrations
     * are stubs.
     */
    private function ensureWorkersSchema(): void
    {
        $pdo = $this->queueBuilder()->getConnection()->getPdo();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return;
        }

        $pdo->exec('CREATE TABLE IF NOT EXISTS queue_workers (
            id TEXT PRIMARY KEY,
            host TEXT NOT NULL,
            pid INTEGER NOT NULL,
            queues TEXT NULL,
            started_at INTEGER NOT NULL,
            last_seen_at INTEGER NOT NULL,
            jobs_processed INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT \'running\'
        )');
    }

    /**
     * Rows left by an interrupted test run would make a later run of
     * queue:status see a live worker. Test ids always start with `test_`.
     */
    private function clearTestWorkers(): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_workers')
            ->whereRaw("id LIKE 'test_%'")
            ->delete();
    }

    private function ensureQueueSchema(): void
    {
        $pdo = $this->queueBuilder()->getConnection()->getPdo();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            // The SQLite dev database is what the module suite runs against.
            return;
        }

        $pdo->exec('CREATE TABLE IF NOT EXISTS queue_jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            queue TEXT NOT NULL DEFAULT \'default\',
            payload TEXT NOT NULL,
            attempts INTEGER DEFAULT 0,
            max_retries INTEGER DEFAULT 1,
            priority INTEGER DEFAULT 100,
            process_at DATETIME NULL,
            available_at INTEGER NOT NULL DEFAULT 0,
            reserved_at DATETIME NULL,
            reserved_until INTEGER NOT NULL DEFAULT 0,
            worker_id TEXT NULL,
            event_class TEXT NULL,
            failed_at DATETIME NULL,
            metadata TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
        )');

        $columns = array_column($pdo->query('PRAGMA table_info(queue_jobs)')->fetchAll(PDO::FETCH_ASSOC), 'name');

        if (!in_array('available_at', $columns, true)) {
            $pdo->exec('ALTER TABLE queue_jobs ADD COLUMN available_at INTEGER NOT NULL DEFAULT 0');
        }

        if (!in_array('metadata', $columns, true)) {
            $pdo->exec('ALTER TABLE queue_jobs ADD COLUMN metadata TEXT NULL');
        }

        if (!in_array('reserved_until', $columns, true)) {
            $pdo->exec('ALTER TABLE queue_jobs ADD COLUMN reserved_until INTEGER NOT NULL DEFAULT 0');
        }

        if (!in_array('worker_id', $columns, true)) {
            $pdo->exec('ALTER TABLE queue_jobs ADD COLUMN worker_id TEXT NULL');
        }

        if (!in_array('event_class', $columns, true)) {
            $pdo->exec('ALTER TABLE queue_jobs ADD COLUMN event_class TEXT NULL');
        }
    }
}
