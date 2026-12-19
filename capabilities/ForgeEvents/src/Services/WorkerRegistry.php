<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Contracts\ClockInterface;
use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\QueryBuilderInterface;

/**
 * Who is running right now.
 *
 * Writes one heartbeat row per worker, not per job: one `UPDATE` every
 * `forge_events.heartbeat_seconds`. `status` is cosmetic; liveness is decided
 * by `last_seen_at`, so a worker killed with `kill -9` needs no cleanup, only
 * patience.
 */
final class WorkerRegistry
{
    public const string TABLE = 'queue_workers';
    public const int PRUNE_BATCH = 100;
    public const int PRUNE_AFTER_SECONDS = 86400;

    private readonly ClockInterface $clock;

    public function __construct(
        private readonly QueryBuilderInterface $queryBuilder,
        private readonly Config $config,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new DatabaseClock($queryBuilder);
    }

    public function heartbeatInterval(): int
    {
        return max(1, (int) $this->config->get('forge_events.heartbeat_seconds', 10));
    }

    /**
     * @param array<int, string> $queues
     */
    public function register(string $id, string $host, int $pid, array $queues): void
    {
        $now = $this->nowSeconds();

        $this->insertRow([
            'id' => substr($id, 0, 64),
            'host' => substr($host, 0, 255),
            'pid' => $pid,
            'queues' => json_encode(array_values(array_map('strval', $queues))),
            'started_at' => $now,
            'last_seen_at' => $now,
            'jobs_processed' => 0,
            'status' => 'running',
        ]);
    }

    /**
     * One UPDATE in the steady state. A worker that has no row yet (the first
     * beat arrived before `register()`, or a row was pruned) gets one INSERT.
     */
    public function heartbeat(string $id, int $jobsDelta = 0): void
    {
        $id = substr($id, 0, 64);
        $now = $this->nowSeconds();
        $delta = max(0, $jobsDelta);

        $statement = $this->queryBuilder->getConnection()->getPdo()->prepare(
            'UPDATE ' . self::TABLE
            . ' SET last_seen_at = ?, jobs_processed = jobs_processed + ? WHERE id = ?'
        );
        $statement->execute([$now, $delta, $id]);

        if ($statement->rowCount() > 0) {
            return;
        }

        // No row changed. Either the row does not exist, or the values were
        // already what we tried to write (same second, no jobs). Check before
        // inserting so a repeated beat cannot break the primary key.
        $known = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id')
            ->where('id', '=', $id)
            ->first();

        if ($known !== null) {
            return;
        }

        $this->insertRow([
            'id' => $id,
            'host' => gethostname() ?: 'unknown',
            'pid' => (int) getmypid(),
            'queues' => null,
            'started_at' => $now,
            'last_seen_at' => $now,
            'jobs_processed' => $delta,
            'status' => 'running',
        ]);
    }

    /**
     * A clean stop. The row stays for one prune cycle; `alive()` still decides
     * by `last_seen_at`, so the window has to pass first.
     */
    public function deregister(string $id): void
    {
        $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', substr($id, 0, 64))
            ->update([
                'status' => 'stopped',
                'last_seen_at' => $this->nowSeconds(),
            ]);
    }

    /**
     * The table has a string primary key and no sequence, so the query
     * builder's insert id (lastInsertId) does not apply on PostgreSQL. One
     * prepared statement, no id read back.
     *
     * @param array<string, mixed> $row
     */
    private function insertRow(array $row): void
    {
        $columns = array_keys($row);

        $statement = $this->queryBuilder->getConnection()->getPdo()->prepare(
            'INSERT INTO ' . self::TABLE . ' (' . implode(', ', $columns) . ')'
            . ' VALUES (:' . implode(', :', $columns) . ')'
        );
        $statement->execute($row);
    }

    /**
     * `last_seen_at` is written and read through the same database clock, so a
     * node whose local clock is wrong still sees every live worker.
     */
    private function nowSeconds(): int
    {
        return intdiv($this->clock->nowMs(), 1000);
    }

    /**
     * Workers seen within the window, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function alive(int $maxAgeSeconds): array
    {
        $cutoff = $this->nowSeconds() - max(0, $maxAgeSeconds);

        $rows = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id', 'host', 'pid', 'queues', 'started_at', 'last_seen_at', 'jobs_processed', 'status')
            ->where('last_seen_at', '>=', $cutoff)
            ->orderBy('last_seen_at', 'DESC')
            ->get();

        return array_map(static function (array $row): array {
            $queues = $row['queues'] ?? null;
            $decoded = is_string($queues) && $queues !== '' ? json_decode($queues, true) : [];

            return [
                'id' => (string) $row['id'],
                'host' => (string) $row['host'],
                'pid' => (int) $row['pid'],
                'queues' => is_array($decoded) ? array_values(array_map('strval', $decoded)) : [],
                'started_at' => (int) $row['started_at'],
                'last_seen_at' => (int) $row['last_seen_at'],
                'jobs_processed' => (int) $row['jobs_processed'],
                'status' => (string) $row['status'],
            ];
        }, $rows);
    }

    /**
     * Delete rows older than the window in one bounded batch.
     */
    public function prune(int $maxAgeSeconds, int $limit = self::PRUNE_BATCH): int
    {
        $cutoff = $this->nowSeconds() - max(0, $maxAgeSeconds);

        $rows = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id')
            ->where('last_seen_at', '<', $cutoff)
            ->limit(max(1, $limit))
            ->get();

        if ($rows === []) {
            return 0;
        }

        $ids = array_map(static fn (array $row): string => (string) $row['id'], $rows);

        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->whereIn('id', $ids)
            ->delete();
    }
}
