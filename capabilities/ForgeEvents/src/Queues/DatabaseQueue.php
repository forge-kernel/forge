<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Queues;

use Capability\ForgeEvents\Contracts\ClockInterface;
use Capability\ForgeEvents\Contracts\QueueInterface;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Services\DatabaseClock;
use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\DI\Attributes\Injectable;
use PDO;

#[Injectable(singleton: true)]
class DatabaseQueue implements QueueInterface
{
    private const string TABLE = 'queue_jobs';

    /**
     * One predicate for both claim paths, so SQLite and mysql/pgsql cannot
     * drift in filtering. `reserved_until = 0` means free, and 0 is always
     * `<= now`, so the lease check needs no OR.
     */
    private const string CLAIM_WHERE = 'queue = :queue
                                    AND failed_at IS NULL
                                    AND available_at <= :now_ms
                                    AND reserved_until <= :now_ms';

    private const int DEFAULT_LEASE_SECONDS = 300;

    private ?string $workerId = null;
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly QueryBuilderInterface $queryBuilder,
        private readonly ?Config $config = null,
        ?ClockInterface $clock = null
    ) {
        $this->clock = $clock ?? new DatabaseClock($queryBuilder);
    }

    public function push(
        string $payload,
        int $priority = QueuePriority::NORMAL->value,
        int $delayMilliseconds = 0,
        int $maxRetries = 3,
        string $queue = 'default',
        ?string $eventClass = null
    ): void {
        $delayMilliseconds = max(0, $delayMilliseconds);

        $this->insertJob(
            queue: $queue,
            payload: $payload,
            priority: $priority,
            maxRetries: $maxRetries,
            availableAt: $this->nowMs() + $delayMilliseconds,
            attempts: 0,
            writeProcessAt: $delayMilliseconds > 0,
            eventClass: $eventClass,
        );
    }

    public function pop(string $queue = 'default'): ?array
    {
        $nowMs = $this->nowMs();
        $leaseUntil = $nowMs + $this->leaseSeconds() * 1000;
        $reservedAt = date('Y-m-d H:i:s');
        $workerId = $this->workerId();

        $this->queryBuilder->reset()->beginTransaction();

        try {
            if ($this->isSqlite()) {
                $sql = 'UPDATE queue_jobs
                           SET reserved_at    = :reserved,
                               reserved_until = :lease_until,
                               worker_id      = :worker_id,
                               attempts       = attempts + 1
                         WHERE id = (
                                 SELECT id
                                   FROM queue_jobs
                                  WHERE ' . self::CLAIM_WHERE . '
                               ORDER BY priority ASC, available_at ASC, id ASC
                                  LIMIT 1
                               )
                     RETURNING id, payload, queue, attempts, priority';

                $statement = $this->queryBuilder->getConnection()->prepare($sql);
                $statement->execute([
                    ':reserved' => $reservedAt,
                    ':lease_until' => $leaseUntil,
                    ':worker_id' => $workerId,
                    ':queue' => $queue,
                    ':now_ms' => $nowMs,
                ]);
                $row = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
                $statement->closeCursor();
            } else {
                // FOR UPDATE SKIP LOCKED: a waiting worker skips the row another
                // worker is claiming instead of blocking behind it.
                $row = $this->queryBuilder->reset()
                    ->setTable(self::TABLE)
                    ->select('id', 'payload', 'queue', 'attempts', 'priority')
                    ->whereRaw(self::CLAIM_WHERE, ['queue' => $queue, 'now_ms' => $nowMs])
                    ->orderBy('priority', 'ASC')
                    ->orderBy('available_at', 'ASC')
                    ->orderBy('id', 'ASC')
                    ->limit(1)
                    ->lockForUpdate()
                    ->skipLocked()
                    ->first();

                if ($row !== null) {
                    // The row is locked, so reading then writing attempts is safe.
                    $row['attempts'] = (int) ($row['attempts'] ?? 0) + 1;

                    $this->queryBuilder->reset()
                        ->setTable(self::TABLE)
                        ->where('id', '=', $row['id'])
                        ->update([
                            'reserved_at' => $reservedAt,
                            'reserved_until' => $leaseUntil,
                            'worker_id' => $workerId,
                            'attempts' => $row['attempts'],
                        ]);
                }
            }

            $this->queryBuilder->commit();

            return $row === null ? null : $this->normalizeRow($row);
        } catch (\Throwable $e) {
            $this->queryBuilder->rollback();

            throw $e;
        }
    }

    public function delete(int $jobId): bool
    {
        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->where('worker_id', '=', $this->workerId())
            ->delete() === 1;
    }

    /**
     * Ops path: remove a job whatever worker holds it. Not for workers.
     */
    public function deleteUnfenced(int $jobId): bool
    {
        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->delete() === 1;
    }

    public function fail(int $jobId, array $metadata = []): bool
    {
        $current = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id', 'metadata')
            ->where('id', '=', $jobId)
            ->first();

        if ($current === null) {
            return false;
        }

        $existing = $current['metadata'] ?? null;
        $merged = $this->mergeMetadata(is_string($existing) ? $existing : null, $metadata);

        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->where('worker_id', '=', $this->workerId())
            ->update([
                'failed_at' => date('Y-m-d H:i:s'),
                'metadata' => $merged === [] ? null : json_encode($merged, JSON_UNESCAPED_SLASHES),
                'reserved_until' => 0,
                'worker_id' => null,
            ]) === 1;
    }

    /**
     * Merge metadata onto the job row, but only while this worker holds it.
     */
    public function updateMetadata(int $jobId, array $metadata): bool
    {
        $current = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id', 'metadata')
            ->where('id', '=', $jobId)
            ->first();

        if ($current === null) {
            return false;
        }

        $existing = $current['metadata'] ?? null;
        $merged = $this->mergeMetadata(is_string($existing) ? $existing : null, $metadata);

        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->where('worker_id', '=', $this->workerId())
            ->update([
                'metadata' => json_encode($merged, JSON_UNESCAPED_SLASHES),
            ]) === 1;
    }

    public function requeue(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        return $this->replaceJob($jobId, $delayMilliseconds, $priority, fenced: true);
    }

    /**
     * Ops path: replace a job whatever worker holds it. Not for workers.
     */
    public function requeueUnfenced(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        return $this->replaceJob($jobId, $delayMilliseconds, $priority, fenced: false);
    }

    private function replaceJob(
        int $jobId,
        int $delayMilliseconds,
        ?int $priority,
        bool $fenced
    ): bool {
        $delayMilliseconds = max(0, $delayMilliseconds);
        $replaced = false;

        $this->queryBuilder->reset()->transaction(function (QueryBuilderInterface $queryBuilder) use (
            $jobId,
            $delayMilliseconds,
            $priority,
            $fenced,
            &$replaced
        ): void {
            $row = $queryBuilder->reset()
                ->setTable(self::TABLE)
                ->where('id', '=', $jobId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return;
            }

            if ($fenced && ($row['worker_id'] ?? null) !== $this->workerId()) {
                return;
            }

            $availableAt = $this->nowMs() + $delayMilliseconds;

            // Insert first: a crash between the two statements leaves the old
            // row in place instead of losing the job.
            $this->insertJob(
                queue: (string) ($row['queue'] ?? 'default'),
                payload: (string) $row['payload'],
                priority: $priority ?? (int) ($row['priority'] ?? QueuePriority::NORMAL->value),
                maxRetries: (int) ($row['max_retries'] ?? 1),
                availableAt: $availableAt,
                // The claim already counted this attempt; a retry keeps the count.
                attempts: (int) ($row['attempts'] ?? 0),
                writeProcessAt: $delayMilliseconds > 0,
                eventClass: isset($row['event_class']) ? (string) $row['event_class'] : null,
            );

            $queryBuilder->reset()
                ->setTable(self::TABLE)
                ->where('id', '=', $jobId)
                ->delete();

            $replaced = true;
        });

        return $replaced;
    }

    public function release(int $jobId, int $delayMilliseconds = 0): bool
    {
        $delayMilliseconds = max(0, $delayMilliseconds);
        $availableAt = $this->nowMs() + $delayMilliseconds;

        // The claim already counted this attempt, so release must not add one.
        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->where('worker_id', '=', $this->workerId())
            ->update([
                'reserved_at' => null,
                'reserved_until' => 0,
                'worker_id' => null,
                'available_at' => $availableAt,
                'process_at' => $delayMilliseconds > 0 ? $this->processAt($availableAt) : null,
            ]) === 1;
    }

    public function renewLease(int $jobId): bool
    {
        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('id', '=', $jobId)
            ->where('worker_id', '=', $this->workerId())
            ->where('reserved_until', '>', 0)
            ->update([
                'reserved_until' => $this->nowMs() + $this->leaseSeconds() * 1000,
            ]) === 1;
    }

    public function getNextJobDelay(string $queue = 'default'): ?float
    {
        $nowMs = $this->nowMs();

        $row = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('available_at')
            ->where('queue', '=', $queue)
            ->whereNull('failed_at')
            ->whereNull('reserved_at')
            ->whereRaw('available_at > :now_ms', ['now_ms' => $nowMs])
            ->orderBy('available_at', 'ASC')
            ->limit(1)
            ->first();

        if ($row === null) {
            return 0.0;
        }

        return max(0.0, ((int) $row['available_at'] - $nowMs) / 1000);
    }

    public function count(string $queue = 'default'): int
    {
        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('queue', '=', $queue)
            ->count();
    }

    public function clear(string $queue = 'default'): void
    {
        $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->where('queue', '=', $queue)
            ->delete();
    }

    private function insertJob(
        string $queue,
        string $payload,
        int $priority,
        int $maxRetries,
        int $availableAt,
        int $attempts,
        bool $writeProcessAt,
        ?string $eventClass = null,
    ): void {
        $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->insert([
                'queue' => $queue,
                'payload' => $payload,
                'priority' => $priority,
                'max_retries' => $maxRetries,
                'attempts' => $attempts,
                'failed_at' => null,
                'process_at' => $writeProcessAt ? $this->processAt($availableAt) : null,
                'available_at' => $availableAt,
                'event_class' => $eventClass,
                'created_at' => date('Y-m-d H:i:s'),
                'reserved_at' => null,
            ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, payload: string, queue: string, attempts: int, priority: int}
     */
    private function normalizeRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'payload' => (string) $row['payload'],
            'queue' => (string) ($row['queue'] ?? 'default'),
            'attempts' => (int) ($row['attempts'] ?? 0),
            'priority' => (int) ($row['priority'] ?? QueuePriority::NORMAL->value),
        ];
    }

    private function leaseSeconds(): int
    {
        $seconds = $this->config?->get('forge_events.lease_seconds', self::DEFAULT_LEASE_SECONDS);

        return max(1, (int) $seconds);
    }

    /**
     * Every claim from this process carries the same id.
     */
    public function setWorkerId(string $workerId): void
    {
        $this->workerId = substr($workerId, 0, 64);
    }

    private function workerId(): string
    {
        return $this->workerId ??= self::processWorkerId();
    }

    /**
     * The id a process claims under: host:pid:boot. The PID keeps forked
     * workers apart, and the boot id keeps a reused PID apart after a restart.
     * Pass an explicit id to override it.
     */
    public static function processWorkerId(?string $explicit = null): string
    {
        $explicit = trim((string) $explicit);

        if ($explicit !== '') {
            return substr($explicit, 0, 64);
        }

        return substr(
            sprintf('%s:%d:%s', gethostname() ?: 'unknown', getmypid(), self::bootId()),
            0,
            64
        );
    }

    private static function bootId(): string
    {
        $boot = @file_get_contents('/proc/sys/kernel/random/boot_id');

        if (is_string($boot) && trim($boot) !== '') {
            return substr(str_replace('-', '', trim($boot)), 0, 8);
        }

        // macOS has no boot_id file; kern.boottime gives the boot second.
        $sysctl = @shell_exec('sysctl -n kern.boottime 2>/dev/null');

        if (is_string($sysctl) && preg_match('/sec\s*=\s*(\d+)/', $sysctl, $matches) === 1) {
            return $matches[1];
        }

        return '0';
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function mergeMetadata(?string $existing, array $metadata): array
    {
        $decoded = $existing === null ? null : json_decode($existing, true);

        return array_replace_recursive(is_array($decoded) ? $decoded : [], $metadata);
    }

    /**
     * Return expired leases to the queue. The expiry predicate is repeated in
     * the UPDATE, so a lease renewed between the two statements is not stolen.
     */
    public function reapExpired(int $limit = 100): int
    {
        $limit = max(1, $limit);
        $nowMs = $this->nowMs();
        $expired = 'reserved_until > 0 AND reserved_until <= :now_ms';

        $rows = $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->select('id')
            ->whereRaw($expired, ['now_ms' => $nowMs])
            ->limit($limit)
            ->get();

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);

        if ($ids === []) {
            return 0;
        }

        return $this->queryBuilder->reset()
            ->setTable(self::TABLE)
            ->whereIn('id', $ids)
            ->whereRaw($expired, ['now_ms' => $nowMs])
            ->update([
                'reserved_at' => null,
                'reserved_until' => 0,
                'worker_id' => null,
            ]);
    }

    /**
     * The shared database clock, not this machine's: two nodes with different
     * clocks must still agree on when a lease ends.
     */
    private function nowMs(): int
    {
        return $this->clock->nowMs();
    }

    private function processAt(int $availableAtMs): string
    {
        return gmdate('Y-m-d H:i:s', intdiv($availableAtMs, 1000));
    }

    private function isSqlite(): bool
    {
        return $this->queryBuilder->getConnection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }
}
