<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Queues\InMemoryQueue;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueueContractTest extends TestCase
{
    use QueueTestSupport;

    private string $queueA;
    private string $queueB;
    private DatabaseQueue $driver;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queueA = $this->uniqueQueue();
        $this->queueB = $this->uniqueQueue();
        $this->driver = $this->databaseQueue();
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queueA);
        $this->clearQueue($this->queueB);
    }

    #[Test('count and clear honour their queue argument')]
    public function count_and_clear_use_the_argument(): void
    {
        $this->driver->push('a', 2, 0, 1, $this->queueA);
        $this->driver->push('b', 2, 0, 1, $this->queueB);

        $this->assertSame(1, $this->driver->count($this->queueA));
        $this->assertSame(1, $this->driver->count($this->queueB));

        $this->driver->clear($this->queueA);

        $this->assertSame(0, $this->driver->count($this->queueA));
        $this->assertSame(1, $this->driver->count($this->queueB));
    }

    #[Test('pop returns id, payload, queue, attempts and priority')]
    public function pop_shape(): void
    {
        $this->driver->push('payload', 2, 0, 4, $this->queueA);

        $job = $this->driver->pop($this->queueA);

        $this->assertNotNull($job);
        $this->assertSame(['id', 'payload', 'queue', 'attempts', 'priority'], array_keys($job));
        $this->assertSame('payload', $job['payload']);
        $this->assertSame($this->queueA, $job['queue']);
        $this->assertSame(1, $job['attempts']);
        $this->assertSame(2, $job['priority']);
    }

    #[Test('requeue replaces the row atomically and keeps its queue')]
    public function requeue_replaces_row(): void
    {
        $id = $this->pushJob('payload', 2, 0, 4, $this->queueA);

        // A worker may only requeue a job it holds.
        $this->driver->pop($this->queueA);

        $this->assertTrue($this->driver->requeue($id, 0));

        $this->assertNull($this->queueRow($id));

        $rows = $this->queueRows($this->queueA);

        $this->assertCount(1, $rows);
        $this->assertSame('payload', $rows[0]['payload']);
        $this->assertSame(1, (int) $rows[0]['attempts']);
    }

    #[Test('the in-memory driver supports delays and the queue argument')]
    public function in_memory_contract(): void
    {
        $queue = new InMemoryQueue();
        $queue->push('later', 2, 5000, 1, 'secondary');

        $this->assertSame(1, $queue->count('secondary'));
        $this->assertSame(0, $queue->count('default'));
        $this->assertNull($queue->pop('secondary'));
        $this->assertGreaterThan(4.0, $queue->getNextJobDelay('secondary'));

        $queue->clear('secondary');

        $this->assertSame(0, $queue->count('secondary'));
    }
}
