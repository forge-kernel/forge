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

#[Group('forge-events')]
final class QueueClaimTest extends TestCase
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

    #[Test('a claim writes a lease, a worker id and one attempt')]
    public function claim_writes_lease(): void
    {
        $id = $this->pushJob('leased', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $job = $this->driver->pop($this->queue);

        $this->assertNotNull($job);
        $this->assertSame($id, $job['id']);

        $row = $this->queueRow($id);
        $this->assertSame(1, (int) $row['attempts']);
        $this->assertNotNull($row['reserved_at']);
        $this->assertNotNull($row['worker_id']);
        $this->assertTrue((int) $row['reserved_until'] > (int) floor(microtime(true) * 1000));
    }

    #[Test('a leased job is not claimed again before the lease expires')]
    public function leased_job_is_skipped(): void
    {
        $this->pushJob('first', QueuePriority::NORMAL->value, 0, 1, $this->queue);
        $this->pushJob('second', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $first = $this->driver->pop($this->queue);
        $second = $this->driver->pop($this->queue);
        $third = $this->driver->pop($this->queue);

        $this->assertSame('first', $first['payload']);
        $this->assertSame('second', $second['payload']);
        $this->assertNull($third);
    }

    #[Test('a job is claimable again after its lease expires')]
    public function expired_lease_is_claimable(): void
    {
        $id = $this->pushJob('expired', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertNotNull($this->driver->pop($this->queue));

        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $id)
            ->update(['reserved_until' => (int) floor(microtime(true) * 1000) - 1000]);

        $again = $this->driver->pop($this->queue);

        $this->assertNotNull($again);
        $this->assertSame($id, $again['id']);
        $this->assertSame(2, $again['attempts']);
    }

    #[Test('a released job is claimable again right away')]
    public function release_clears_the_lease(): void
    {
        $id = $this->pushJob('released', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);
        $this->driver->release($id, 0);

        $again = $this->driver->pop($this->queue);

        $this->assertNotNull($again);
        $this->assertSame($id, $again['id']);
    }

    #[Test('the claim keeps priority, availability and id order')]
    public function claim_keeps_order(): void
    {
        $this->driver->push('later', QueuePriority::HIGH->value, 5000, 1, $this->queue);
        $this->driver->push('normal', QueuePriority::NORMAL->value, 0, 1, $this->queue);
        $this->driver->push('first', QueuePriority::HIGH->value, 0, 1, $this->queue);

        $job = $this->driver->pop($this->queue);

        $this->assertSame('first', $job['payload']);
    }

    #[Test('a stale claim cannot write a job another worker owns')]
    public function terminal_writes_are_fenced(): void
    {
        $id = $this->pushJob('fenced', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);

        // Stand in for a worker that reclaimed the expired lease.
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $id)
            ->update(['worker_id' => 'another-worker']);

        $this->assertFalse($this->driver->delete($id));
        $this->assertFalse($this->driver->fail($id));
        $this->assertFalse($this->driver->release($id));
        $this->assertFalse($this->driver->requeue($id));
        $this->assertFalse($this->driver->renewLease($id));
        $this->assertFalse($this->driver->updateMetadata($id, ['error' => 'stale']));

        $row = $this->queueRow($id);
        $this->assertNotNull($row);
        $this->assertNull($row['failed_at']);
        $this->assertNotNull($row['reserved_at']);
        $this->assertSame('another-worker', (string) $row['worker_id']);
        $this->assertCount(1, $this->queueRows($this->queue));
    }

    #[Test('renewLease pushes the lease of the own job forward')]
    public function renew_extends_the_own_lease(): void
    {
        $id = $this->pushJob('renew me', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);

        $before = (int) $this->queueRow($id)['reserved_until'];

        usleep(20_000);

        $this->assertTrue($this->driver->renewLease($id));
        $this->assertGreaterThan($before, (int) $this->queueRow($id)['reserved_until']);
    }

    #[Test('a job that runs past the lease renews it while it runs')]
    public function renewal_runs_during_a_long_job(): void
    {
        $config = Container::getInstance()->get(Config::class);
        $oldLease = $config->get('forge_events.lease_seconds');
        $oldRenew = $config->get('forge_events.renew_every_seconds');

        $config->set('forge_events.lease_seconds', 3);
        $config->set('forge_events.renew_every_seconds', 1);

        $samples = [];

        try {
            $id = $this->pushJob(
                $this->queuePayload(QueueTestEvent::class, new Event(queue: $this->queue)),
                QueuePriority::NORMAL->value,
                0,
                1,
                $this->queue,
            );

            $dispatcher = new EventDispatcher($config);
            $dispatcher->addListener(QueueTestEvent::class, function () use ($id, &$samples): void {
                $samples[] = (int) $this->queueRow($id)['reserved_until'];

                $deadline = microtime(true) + 2.2;

                while (microtime(true) < $deadline) {
                    usleep(50_000);
                    pcntl_signal_dispatch();
                }

                $samples[] = (int) $this->queueRow($id)['reserved_until'];
            });

            $dispatcher->processNextEvent($this->queue);
        } finally {
            $config->set('forge_events.lease_seconds', $oldLease);
            $config->set('forge_events.renew_every_seconds', $oldRenew);
        }

        $this->assertCount(2, $samples);
        $this->assertGreaterThan($samples[0], $samples[1]);
    }

    #[Test('an unleased row refuses worker writes')]
    public function unleased_rows_refuse_worker_writes(): void
    {
        $id = $this->pushJob('no owner', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertFalse($this->driver->delete($id));
        $this->assertFalse($this->driver->requeue($id));
        $this->assertFalse($this->driver->updateMetadata($id, ['error' => 'stale']));

        $row = $this->queueRow($id);

        $this->assertNotNull($row);
        $this->assertNull($row['metadata']);
    }

    #[Test('the ops calls ignore the lease')]
    public function ops_calls_ignore_the_lease(): void
    {
        $first = $this->pushJob('ops delete', QueuePriority::NORMAL->value, 0, 1, $this->queue);
        $second = $this->pushJob('ops requeue', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);
        $this->driver->pop($this->queue);

        // Stand in for another worker that took both leases over.
        foreach ([$first, $second] as $id) {
            $this->queueBuilder()->reset()
                ->setTable('queue_jobs')
                ->where('id', '=', $id)
                ->update(['worker_id' => 'another-worker']);
        }

        $this->assertTrue($this->driver->deleteUnfenced($first));
        $this->assertNull($this->queueRow($first));

        $this->assertTrue($this->driver->requeueUnfenced($second, 0));
        $this->assertNull($this->queueRow($second));

        $rows = $this->queueRows($this->queue);

        $this->assertCount(1, $rows);
        $this->assertSame('ops requeue', $rows[0]['payload']);
    }

    #[Test('the lease timer restores the async signal mode')]
    public function lease_timer_restores_the_async_signal_mode(): void
    {
        $previous = pcntl_async_signals();
        pcntl_async_signals(false);

        try {
            $this->pushJob(
                $this->queuePayload(QueueTestEvent::class, new Event(queue: $this->queue)),
                QueuePriority::NORMAL->value,
                0,
                1,
                $this->queue,
            );

            $dispatcher = new EventDispatcher(Container::getInstance()->get(Config::class));
            $dispatcher->addListener(QueueTestEvent::class, static function (): void {
            });

            $dispatcher->processNextEvent($this->queue);

            $this->assertFalse(pcntl_async_signals());
        } finally {
            pcntl_async_signals($previous);
        }
    }

    #[Test('a worker id can be set for the process')]
    public function worker_id_can_be_set(): void
    {
        $this->driver->setWorkerId('node-b:4242:boot7');
        $id = $this->pushJob('own id', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);

        $this->assertSame('node-b:4242:boot7', $this->queueRow($id)['worker_id']);

        $other = $this->databaseQueue();
        $other->setWorkerId('node-c:1:boot8');

        $this->assertFalse($other->delete($id));
        $this->assertNotNull($this->queueRow($id));
    }

    #[Test('the default worker id is host:pid:boot')]
    public function default_worker_id_is_host_pid_boot(): void
    {
        $this->assertSame(
            1,
            preg_match('/^.+:' . getmypid() . ':.+$/', DatabaseQueue::processWorkerId())
        );
    }
}
