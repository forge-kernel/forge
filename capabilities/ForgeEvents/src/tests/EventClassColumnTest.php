<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Tests\Fixtures\QueueTestEvent;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class EventClassColumnTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queue = $this->uniqueQueue();
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('push writes the event class into its own column')]
    public function push_writes_event_class(): void
    {
        $id = $this->pushJobWithClass(QueueTestEvent::class);

        $this->assertSame(QueueTestEvent::class, $this->queueRow($id)['event_class']);
    }

    #[Test('push without a class leaves the column empty')]
    public function push_without_class_leaves_null(): void
    {
        $id = $this->pushJob('no class', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertNull($this->queueRow($id)['event_class']);
    }

    #[Test('a requeued retry keeps the event class')]
    public function retry_keeps_event_class(): void
    {
        $this->pushJobWithClass(QueueTestEvent::class);

        $popped = $this->databaseQueue()->pop($this->queue);
        $this->assertNotNull($popped);

        $this->assertTrue($this->databaseQueue()->requeue($popped['id'], 0));

        $rows = $this->queueRows($this->queue);

        $this->assertCount(1, $rows);
        $this->assertSame(QueueTestEvent::class, $rows[0]['event_class']);
    }

    private function pushJobWithClass(string $class): int
    {
        $this->databaseQueue()->push(
            'payload for ' . $class,
            QueuePriority::NORMAL->value,
            0,
            1,
            $this->queue,
            $class
        );

        return (int) $this->queueBuilder()->getConnection()->getPdo()->lastInsertId();
    }
}
