<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Attributes\Event;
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

#[Group('forge-events')]
final class QueuePayloadTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;
    private DatabaseQueue $driver;
    private EventDispatcher $dispatcher;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->queue = $this->uniqueQueue();
        $this->driver = $this->databaseQueue();
        $this->dispatcher = new EventDispatcher(Container::getInstance()->get(Config::class));
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('a corrupt payload is failed, not thrown')]
    public function corrupt_payload_is_failed(): void
    {
        $id = $this->pushJob('this is not serialized', 2, 0, 1, $this->queue);

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row);
        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('Malformed payload', (string) $row['metadata']);
    }

    #[Test('an unknown event class is failed with the class name')]
    public function unknown_class_is_failed(): void
    {
        $payload = serialize([
            'event' => 'nothing',
            'class' => 'Capability\\ForgeEvents\\Tests\\Fixtures\\DoesNotExist',
            'metadata' => new Event(queue: $this->queue),
            'payload_version' => 1,
            'attempts' => 0,
        ]);

        $id = $this->pushJob($payload, 2, 0, 1, $this->queue);

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row);
        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('Unknown event class', (string) $row['metadata']);
    }

    #[Test('a payload without a class is failed')]
    public function missing_class_is_failed(): void
    {
        $id = $this->pushJob(serialize(['event' => 'x']), 2, 0, 1, $this->queue);

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('missing class', strtolower((string) $row['metadata']));
    }

    #[Test('a future payload version is rejected with a clear reason')]
    public function future_version_is_failed(): void
    {
        $payload = $this->queuePayload(QueueTestEvent::class, new Event(queue: $this->queue), 99);

        $id = $this->pushJob($payload, 2, 0, 1, $this->queue);

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('Unsupported payload version 99', (string) $row['metadata']);
    }

    #[Test('an event without listeners is kept as failed instead of silently dropped')]
    public function missing_listener_is_failed(): void
    {
        $payload = $this->queuePayload(QueueTestEvent::class, new Event(queue: $this->queue));

        $id = $this->pushJob($payload, 2, 0, 1, $this->queue);

        $this->dispatcher->processNextEvent($this->queue);

        $row = $this->queueRow($id);

        $this->assertNotNull($row);
        $this->assertNotNull($row['failed_at']);
        $this->assertStringContainsString('No listeners for', (string) $row['metadata']);
    }
}
