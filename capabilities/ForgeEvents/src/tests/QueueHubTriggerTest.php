<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Services\QueueHubService;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueueHubTriggerTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;
    private DatabaseQueue $driver;
    private QueueHubService $hub;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queue = $this->uniqueQueue();
        $this->driver = $this->databaseQueue();
        $this->hub = new QueueHubService($this->queueBuilder(), $this->driver);
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('trigger replaces a running job with a runnable copy')]
    public function trigger_makes_a_running_job_runnable(): void
    {
        $this->pushJob('trigger-payload', 100, 0, 1, $this->queue);

        $claimed = $this->driver->pop($this->queue);
        $this->assertNotNull($claimed);

        $this->assertTrue($this->hub->triggerJob((int) $claimed['id']));

        $triggered = $this->driver->pop($this->queue);
        $this->assertNotNull($triggered);
        $this->assertSame('trigger-payload', $triggered['payload']);
        // The trigger kept the first attempt; the new claim adds one.
        $this->assertSame(2, $triggered['attempts']);
        $this->assertNotSame((int) $claimed['id'], $triggered['id']);
    }

    #[Test('trigger clears a failed job and a missing job reports false')]
    public function trigger_clears_failure_and_missing_returns_false(): void
    {
        $this->pushJob('failed-payload', 100, 0, 1, $this->queue);
        $claimed = $this->driver->pop($this->queue);
        $this->assertNotNull($claimed);
        $this->assertTrue($this->driver->fail((int) $claimed['id'], ['error' => 'boom']));

        $this->assertTrue($this->hub->triggerJob((int) $claimed['id']));

        $triggered = $this->driver->pop($this->queue);
        $this->assertNotNull($triggered);
        $this->assertNull($this->queueRow((int) $triggered['id'])['failed_at']);

        $this->assertFalse($this->hub->triggerJob(999999999));
    }
}
