<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueueDelayTest extends TestCase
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

    #[Test('available_at is now plus the delay in milliseconds')]
    public function available_at_uses_milliseconds(): void
    {
        $before = (int) floor(microtime(true) * 1000);

        $this->driver->push('immediate', 2, 0, 1, $this->queue);
        $this->driver->push('just under a second', 2, 999, 1, $this->queue);
        $this->driver->push('one second', 2, 1000, 1, $this->queue);

        $after = (int) floor(microtime(true) * 1000);
        $rows = $this->queueRows($this->queue);

        $this->assertCount(3, $rows);

        // The queue reads the time from the database clock, which reports whole
        // milliseconds, so allow 2 ms against this machine's clock.
        $this->assertGreaterThanOrEqual($before - 2, (int) $rows[0]['available_at']);
        $this->assertLessThanOrEqual($after + 2, (int) $rows[0]['available_at']);
        $this->assertGreaterThanOrEqual($before + 998, (int) $rows[1]['available_at']);
        $this->assertLessThanOrEqual($after + 1001, (int) $rows[1]['available_at']);
        $this->assertGreaterThanOrEqual($before + 999, (int) $rows[2]['available_at']);
        $this->assertLessThanOrEqual($after + 1002, (int) $rows[2]['available_at']);
    }

    #[Test('a job in the future is not claimable and reports its remaining time')]
    public function future_job_is_not_claimable(): void
    {
        $this->driver->push('later', 2, 5000, 1, $this->queue);

        $this->assertNull($this->driver->pop($this->queue));

        $delay = $this->driver->getNextJobDelay($this->queue);

        $this->assertNotNull($delay);
        $this->assertGreaterThanOrEqual(4.0, $delay);
        $this->assertLessThanOrEqual(5.0, $delay);
    }

    #[Test('getNextJobDelay is zero when a job is runnable')]
    public function next_delay_is_zero_when_runnable(): void
    {
        $this->driver->push('now', 2, 0, 1, $this->queue);

        $this->assertSame(0.0, $this->driver->getNextJobDelay($this->queue));
        $this->assertSame(0.0, $this->driver->getNextJobDelay($this->uniqueQueue()));
    }

    #[Test('a job becomes claimable once available_at has passed')]
    public function due_job_is_claimable(): void
    {
        $this->driver->push('later', 2, 60000, 1, $this->queue);

        $this->assertNull($this->driver->pop($this->queue));

        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', $this->queue)
            ->update(['available_at' => (int) floor(microtime(true) * 1000) - 1]);

        $job = $this->driver->pop($this->queue);

        $this->assertNotNull($job);
        $this->assertSame('later', $job['payload']);
    }
}
