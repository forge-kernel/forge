<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Services\ConnectionRecovery;
use Capability\ForgeEvents\Services\EventDispatcher;
use Capability\ForgeEvents\Tests\Fixtures\QueueTestEvent;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use PDOException;
use RuntimeException;

#[Group('forge-events')]
final class QueueWorkerLoopTest extends TestCase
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

    #[Test('a job that throws does not escape the worker and the next one still runs')]
    public function throwing_job_does_not_stop_the_loop(): void
    {
        $metadata = new Event(queue: $this->queue, maxRetries: 0, retryDelay: 0);
        $handled = 0;

        $this->dispatcher->addListener(QueueTestEvent::class, static function () use (&$handled): void {
            $handled++;

            if ($handled === 1) {
                throw new RuntimeException('first job fails');
            }
        });

        $this->driver->push($this->queuePayload(QueueTestEvent::class, $metadata), 2, 0, 0, $this->queue);
        $this->driver->push($this->queuePayload(QueueTestEvent::class, $metadata), 2, 0, 0, $this->queue);

        $first = $this->dispatcher->processNextEvent($this->queue);
        $second = $this->dispatcher->processNextEvent($this->queue);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame(2, $handled);
        $this->assertSame(1, $this->driver->count($this->queue));
    }

    #[Test('an empty queue returns null so the loop can sleep')]
    public function empty_queue_returns_null(): void
    {
        $this->assertNull($this->dispatcher->processNextEvent($this->queue));
    }

    #[Test('connection errors are recognised and trigger reconnect when available')]
    public function connection_recovery(): void
    {
        $gone = new PDOException('SQLSTATE[HY000] [2006] MySQL server has gone away');
        $this->assertTrue(ConnectionRecovery::isConnectionError($gone));
        $this->assertFalse(ConnectionRecovery::isConnectionError(new RuntimeException('listener failed')));

        $connection = new class {
            public int $reconnects = 0;

            public function reconnect(): void
            {
                $this->reconnects++;
            }
        };

        $this->assertTrue(ConnectionRecovery::recover($connection, $gone));
        $this->assertSame(1, $connection->reconnects);
        $this->assertFalse(ConnectionRecovery::recover($connection, new RuntimeException('listener failed')));
        $this->assertSame(1, $connection->reconnects);
    }

    #[Test('a lost connection keeps the job so the worker can release it')]
    public function connection_error_keeps_the_job_for_release(): void
    {
        $metadata = new Event(queue: $this->queue, maxRetries: 0, retryDelay: 0);
        $id = $this->pushJob(
            $this->queuePayload(QueueTestEvent::class, $metadata),
            QueuePriority::NORMAL->value,
            0,
            0,
            $this->queue,
        );

        $this->dispatcher->addListener(QueueTestEvent::class, static function (): void {
            throw new PDOException('SQLSTATE[HY000] [2006] MySQL server has gone away');
        });

        $thrown = null;

        try {
            $this->dispatcher->processNextEvent($this->queue);
        } catch (PDOException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertSame($id, $this->dispatcher->currentJobId());
        $this->assertSame($id, $this->dispatcher->releaseCurrentJob());
        $this->assertNull($this->dispatcher->currentJobId());

        $row = $this->queueRow($id);
        $this->assertSame(0, (int) $row['reserved_until']);
        $this->assertNull($row['worker_id']);
    }
}
