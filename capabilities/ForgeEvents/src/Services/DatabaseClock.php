<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Contracts\ClockInterface;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Throwable;

/**
 * The database clock, with the machine clock used only as a ticker.
 *
 * Two nodes with different clocks must agree on when a lease ends. One `SELECT`
 * per process per minute gives the offset between the database time and the
 * local time, and every call adds that offset to the local clock. So a call
 * costs O(1) and no query.
 *
 * When the database cannot be asked, the last good offset stays in use, and a
 * process that never got one falls back to local time. A clock never breaks the
 * worker.
 */
final class DatabaseClock implements ClockInterface
{
    /**
     * How often the offset is re-read. One query per minute per process keeps
     * both the cost and the drift small.
     */
    private const int RESYNC_EVERY_MS = 60_000;

    private ?int $offsetMs = null;
    private ?int $lastSyncMs = null;
    private readonly ClockInterface $local;

    public function __construct(
        private readonly QueryBuilderInterface $queryBuilder,
        ?ClockInterface $local = null,
    ) {
        $this->local = $local ?? new SystemClock();
    }

    public function nowMs(): int
    {
        $localMs = $this->local->nowMs();

        if ($this->needsSync($localMs)) {
            $this->sync($localMs);
        }

        return $localMs + ($this->offsetMs ?? 0);
    }

    /**
     * A failed sync also waits one window before the next try, so a database
     * that is down is not asked again on every call. A backward jump forces a
     * sync, because the stored offset no longer describes this clock.
     */
    private function needsSync(int $localMs): bool
    {
        if ($this->lastSyncMs === null) {
            return true;
        }

        $elapsedMs = $localMs - $this->lastSyncMs;

        return $elapsedMs < 0 || $elapsedMs >= self::RESYNC_EVERY_MS;
    }

    /**
     * The offset is measured against the middle of the round trip, so a slow
     * query does not look like a slow clock.
     */
    private function sync(int $startedMs): void
    {
        $databaseMs = $this->databaseMs();
        $finishedMs = $this->local->nowMs();
        $this->lastSyncMs = $finishedMs;

        if ($databaseMs !== null) {
            $this->offsetMs = $databaseMs - intdiv($startedMs + $finishedMs, 2);
        }
    }

    private function databaseMs(): ?int
    {
        $sql = match ($this->queryBuilder->getConnection()->getDriver()) {
            'sqlite' => "SELECT CAST((julianday('now') - 2440587.5) * 86400000 AS INTEGER)",
            'mysql' => 'SELECT ROUND(UNIX_TIMESTAMP(NOW(3)) * 1000)',
            'pgsql' => 'SELECT (EXTRACT(EPOCH FROM clock_timestamp()) * 1000)::bigint',
            default => null,
        };

        if ($sql === null) {
            return null;
        }

        try {
            $value = $this->queryBuilder->getConnection()->getPdo()->query($sql)?->fetchColumn();
        } catch (Throwable) {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
