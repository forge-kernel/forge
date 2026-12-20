<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Contracts\ClockInterface;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Services\DatabaseClock;
use Capability\ForgeEvents\Services\WorkerRegistry;
use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\DatabaseConnectionInterface;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeSqlOrm\ORM\QueryBuilder;
use Capability\ForgeTesting\TestCase;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * The two-node run found that a wrong local clock breaks leases and the worker
 * registry. These tests pin the two halves of the fix: `DatabaseClock` reports
 * the database time even with a skewed local clock, and the queue and the
 * registry take their time from the clock they are given, not from the process
 * clock.
 */
#[Group('forge-events')]
final class DatabaseClockTest extends TestCase
{
    use QueueTestSupport;

    /** A fixed epoch in milliseconds, far from now, so a bypass is visible. */
    private const int FIXED_MS = 1_764_000_000_000;

    /** The skew the two-node run used: ten minutes. */
    private const int SKEW_MS = -600_000;

    private string $queue;
    private string $workerId;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->ensureWorkersSchema();
        $this->queue = $this->uniqueQueue();
        $this->workerId = 'test_' . bin2hex(random_bytes(4));
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
        $this->queueBuilder()->reset()
            ->setTable('queue_workers')
            ->where('id', '=', $this->workerId)
            ->delete();
    }

    #[Test('a slow local clock still reports the database time')]
    public function skewed_clock_reports_database_time(): void
    {
        $clock = new DatabaseClock($this->queueBuilder(), new OffsetClock(self::SKEW_MS));
        $databaseMs = (int) floor(microtime(true) * 1000);

        $this->assertLessThan(2000, abs($clock->nowMs() - $databaseMs));
    }

    #[Test('the queue takes its push time from its clock')]
    public function queue_takes_time_from_its_clock(): void
    {
        $queue = new DatabaseQueue($this->queueBuilder(), null, new FixedClock(self::FIXED_MS));

        $queue->push('clock-push', QueuePriority::NORMAL->value, 60_000, 1, $this->queue);

        $rows = $this->queueRows($this->queue);

        $this->assertCount(1, $rows);
        $this->assertSame(self::FIXED_MS + 60_000, (int) $rows[0]['available_at']);
    }

    #[Test('the worker registry takes its time from its clock')]
    public function registry_takes_time_from_its_clock(): void
    {
        $registry = new WorkerRegistry(
            $this->queueBuilder(),
            Container::getInstance()->get(Config::class),
            new FixedClock(self::FIXED_MS),
        );

        $registry->register($this->workerId, 'node-b', 4242, ['default']);

        $row = $this->queueBuilder()->reset()
            ->setTable('queue_workers')
            ->where('id', '=', $this->workerId)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(intdiv(self::FIXED_MS, 1000), (int) $row['last_seen_at']);
    }

    #[Test('the default queue clock follows the database')]
    public function default_clock_follows_the_database(): void
    {
        $queue = new DatabaseQueue($this->queueBuilder());

        $queue->push('default-clock', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $rows = $this->queueRows($this->queue);
        $localMs = (int) floor(microtime(true) * 1000);

        $this->assertCount(1, $rows);
        $this->assertLessThan(2000, abs((int) $rows[0]['available_at'] - $localMs));
    }

    /**
     * A busy worker must not ask the database for the time on every job. One
     * query per window, and a failed query waits for the next window too.
     */
    #[Test('the clock asks the database once per window, not on every call')]
    public function clock_asks_the_database_once_per_window(): void
    {
        $connection = new CountingConnection($this->queueBuilder()->getConnection());
        $local = new ManualClock(self::FIXED_MS);
        $clock = new DatabaseClock(new QueryBuilder($connection), $local);

        $clock->nowMs();
        $this->assertSame(1, $connection->queries, 'the first call has no offset yet');

        for ($i = 0; $i < 10; $i++) {
            $local->advance(5_000);
            $clock->nowMs();
        }

        $this->assertSame(1, $connection->queries, 'calls inside the window must not query');

        $local->advance(10_000);
        $clock->nowMs();

        $this->assertSame(2, $connection->queries, 'the first call after 60 s must query');

        $connection->fail = true;
        $local->advance(60_000);
        $clock->nowMs();

        $this->assertSame(3, $connection->queries, 'a failed sync is tried once');

        for ($i = 0; $i < 5; $i++) {
            $local->advance(1_000);
            $clock->nowMs();
        }

        $this->assertSame(3, $connection->queries, 'a failed sync must wait one window');

        $connection->fail = false;
        $local->advance(-30_000);
        $clock->nowMs();

        $this->assertSame(4, $connection->queries, 'a backward jump must query again');
    }
}

/**
 * A local clock that is `$offsetMs` away from the real one. Stands in for a
 * node whose clock is wrong.
 */
final class OffsetClock implements ClockInterface
{
    public function __construct(private readonly int $offsetMs)
    {
    }

    public function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000) + $this->offsetMs;
    }
}

/**
 * A clock that always returns the same time, so a caller that bypasses it is
 * easy to see.
 */
final class FixedClock implements ClockInterface
{
    public function __construct(private readonly int $nowMs)
    {
    }

    public function nowMs(): int
    {
        return $this->nowMs;
    }
}

/**
 * A clock whose time only moves when the test moves it, so the 60 second window
 * does not need a real wait.
 */
final class ManualClock implements ClockInterface
{
    public function __construct(private int $nowMs)
    {
    }

    public function nowMs(): int
    {
        return $this->nowMs;
    }

    public function advance(int $ms): void
    {
        $this->nowMs += $ms;
    }
}

/**
 * Wraps the real connection and counts the queries the clock makes on it.
 * `$fail` makes `getPdo()->query()` throw, to stand in for a database that is
 * down.
 */
final class CountingConnection implements DatabaseConnectionInterface
{
    public int $queries = 0;
    public bool $fail = false;

    private readonly CountingPdo $pdo;

    public function __construct(private readonly DatabaseConnectionInterface $inner)
    {
        $this->pdo = new CountingPdo($inner->getPdo(), $this);
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function exec(string $statement): int|false
    {
        return $this->inner->exec($statement);
    }

    public function prepare(string $statement): PDOStatement
    {
        return $this->inner->prepare($statement);
    }

    public function query(string $statement): PDOStatement
    {
        return $this->inner->query($statement);
    }

    public function beginTransaction(): bool
    {
        return $this->inner->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->inner->commit();
    }

    public function rollBack(): bool
    {
        return $this->inner->rollBack();
    }

    public function getDriver(): string
    {
        return $this->inner->getDriver();
    }
}

/** Counts every `query()` the clock makes, and can make it throw. */
final class CountingPdo extends PDO
{
    public function __construct(
        private readonly PDO $inner,
        private readonly CountingConnection $connection,
    ) {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->connection->queries++;

        if ($this->connection->fail) {
            throw new RuntimeException('database is down');
        }

        return $this->inner->query($query, $fetchMode, ...$fetchModeArgs);
    }
}
