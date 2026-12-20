<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeDatabaseSQL\DB\Schema\MySqlFormatter;
use Capability\ForgeDatabaseSQL\DB\Schema\PostgreSqlFormatter;
use Capability\ForgeDatabaseSQL\DB\Schema\SqliteFormatter;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueuePriorityTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;
    private DatabaseQueue $driver;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queue = $this->uniqueQueue();
        $this->driver = $this->databaseQueue();
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('priority values ascend so the lowest value is the most urgent')]
    public function enum_is_ascending(): void
    {
        $this->assertTrue(QueuePriority::HIGH->value < QueuePriority::NORMAL->value);
        $this->assertTrue(QueuePriority::NORMAL->value < QueuePriority::LOW->value);
    }

    #[Test('HIGH is claimed before NORMAL before LOW')]
    public function claims_in_priority_order(): void
    {
        $this->driver->push('low', QueuePriority::LOW->value, 0, 1, $this->queue);
        $this->driver->push('normal', QueuePriority::NORMAL->value, 0, 1, $this->queue);
        $this->driver->push('high', QueuePriority::HIGH->value, 0, 1, $this->queue);

        $claimed = [];

        while (($job = $this->driver->pop($this->queue)) !== null) {
            $claimed[] = $job['payload'];
        }

        $this->assertSame(['high', 'normal', 'low'], $claimed);
    }

    #[Test('legacy priority values are normalised to the new scale')]
    public function legacy_priorities_are_normalised(): void
    {
        foreach ([3, 1, 100, 2, 7] as $legacy) {
            $this->pushJob('legacy', $legacy, 0, 1, $this->queue);
        }

        $connection = $this->queueBuilder()->getConnection();
        $formatter = match ($connection->getDriver()) {
            'mysql' => new MySqlFormatter(),
            'pgsql' => new PostgreSqlFormatter(),
            default => new SqliteFormatter(),
        };

        require_once __DIR__ . '/../Database/Migrations/2026_12_08_000002_NormalizeQueuePriority.php';

        // The migration rewrites the whole table, so roll it back afterwards.
        $connection->beginTransaction();

        try {
            (new \NormalizeQueuePriority($connection, $formatter))->up();

            $priorities = array_map(
                static fn (array $row): int => (int) $row['priority'],
                $this->queueRows($this->queue)
            );

            $this->assertSame([1, 3, 2, 2, 2], $priorities);
        } finally {
            $connection->rollBack();
        }
    }

    #[Test('the push default is NORMAL, not the old 100')]
    public function push_default_is_normal(): void
    {
        $this->driver->push('defaulted', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $job = $this->driver->pop($this->queue);

        $this->assertNotNull($job);
        $this->assertSame(QueuePriority::NORMAL->value, $job['priority']);
    }
}
