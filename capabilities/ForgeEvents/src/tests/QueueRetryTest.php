<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Services\EventDispatcher;
use Capability\ForgeEvents\Tests\Fixtures\QueueTestEvent;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use RuntimeException;

#[Group('forge-events')]
final class QueueRetryTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;
    private DatabaseQueue $driver;
    private EventDispatcher $dispatcher;
    private Event $metadata;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queue = $this->uniqueQueue();
        $this->driver = $this->databaseQueue();
        $this->dispatcher = new EventDispatcher(Container::getInstance()->get(Config::class));
        $this->metadata = new Event(
            queue: $this->queue,
            maxRetries: 2,
            retryDelay: 1000,
            priority: QueuePriority::HIGH,
        );
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('a failing listener replaces the job once with the same priority and queue')]
    public function retry_preserves_priority_and_queue(): void
    {
        $this->dispatcher->addListener(QueueTestEvent::class, static function (): void {
            throw new RuntimeException('boom');
        });

        $originalId = $this->pushJob(
            $this->queuePayload(QueueTestEvent::class, $this->metadata),
            QueuePriority::HIGH->value,
            0,
            2,
            $this->queue,
        );

        $before = (int) floor(microtime(true) * 1000);
        $processed = $this->dispatcher->processNextEvent($this->queue);
        $after = (int) floor(microtime(true) * 1000);

        $this->assertSame((string) $originalId, $processed);
        $this->assertNull($this->queueRow($originalId));

        $rows = $this->queueRows($this->queue);

        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]['attempts']);
        $this->assertSame(QueuePriority::HIGH->value, (int) $rows[0]['priority']);
        $this->assertSame($this->queue, (string) $rows[0]['queue']);

        // The queue reads the time from the database clock, which reports whole
        // milliseconds, so allow 2 ms against this machine's clock.
        $availableAt = (int) $rows[0]['available_at'];
        $this->assertGreaterThanOrEqual($before + 998, $availableAt);
        $this->assertLessThanOrEqual($after + 1002, $availableAt);

        $payload = unserialize($rows[0]['payload']);
        $this->assertSame(
            ['event', 'class', 'metadata', 'payload_version', 'attempts'],
            array_keys($payload),
        );
    }

    #[Test('all listeners run and the row is deleted once')]
    public function listeners_fan_out(): void
    {
        $calls = 0;

        foreach ([1, 2, 3] as $ignored) {
            $this->dispatcher->addListener(QueueTestEvent::class, static function () use (&$calls): void {
                $calls++;
            });
        }

        $id = $this->pushJob(
            $this->queuePayload(QueueTestEvent::class, $this->metadata),
            QueuePriority::NORMAL->value,
            0,
            2,
            $this->queue,
        );

        $this->dispatcher->processNextEvent($this->queue);

        $this->assertSame(3, $calls);
        $this->assertNull($this->queueRow($id));
        $this->assertCount(0, $this->queueRows($this->queue));
    }

    #[Test('a throw in the second listener leaves no delete and stops later listeners')]
    public function throw_in_middle_listener_creates_retry_row(): void
    {
        $first = 0;
        $last = 0;

        $this->dispatcher->addListener(QueueTestEvent::class, static function () use (&$first): void {
            $first++;
        });
        $this->dispatcher->addListener(QueueTestEvent::class, static function (): void {
            throw new RuntimeException('second listener failed');
        });
        $this->dispatcher->addListener(QueueTestEvent::class, static function () use (&$last): void {
            $last++;
        });

        $this->driver->push(
            $this->queuePayload(QueueTestEvent::class, $this->metadata),
            QueuePriority::NORMAL->value,
            0,
            2,
            $this->queue,
        );

        $this->dispatcher->processNextEvent($this->queue);

        $rows = $this->queueRows($this->queue);

        $this->assertSame(1, $first);
        $this->assertSame(0, $last);
        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]['attempts']);
    }

    #[Test('maxRetries 2 runs the listener three times, then marks the job failed')]
    public function retries_run_exactly_three_times(): void
    {
        $runs = 0;

        $this->dispatcher->addListener(QueueTestEvent::class, static function () use (&$runs): void {
            $runs++;
            throw new RuntimeException('always fails');
        });

        $metadata = new Event(queue: $this->queue, maxRetries: 2, retryDelay: 0);

        $this->pushJob(
            $this->queuePayload(QueueTestEvent::class, $metadata),
            QueuePriority::NORMAL->value,
            0,
            2,
            $this->queue,
        );

        // Each retry replaces the row, so the loop must not stop on the old id.
        for ($i = 0; $i < 5; $i++) {
            if ($this->dispatcher->processNextEvent($this->queue) === null) {
                break;
            }
        }

        $this->assertSame(3, $runs);

        $rows = $this->queueRows($this->queue);
        $this->assertCount(1, $rows);
        $this->assertSame(3, (int) $rows[0]['attempts']);
        $this->assertNotNull($rows[0]['failed_at']);
    }

    #[Test('the terminal failure keeps the row as a diagnostic trail')]
    public function terminal_failure_keeps_row(): void
    {
        $this->dispatcher->addListener(QueueTestEvent::class, static function (): void {
            throw new RuntimeException('always fails');
        });

        $metadata = new Event(queue: $this->queue, maxRetries: 0, retryDelay: 0);

        $id = $this->pushJob(
            $this->queuePayload(QueueTestEvent::class, $metadata),
            QueuePriority::NORMAL->value,
            0,
            0,
            $this->queue,
        );

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row);
        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('always fails', (string) $row['metadata']);
    }
}
