<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Queues\InMemoryQueue;
use Capability\ForgeEvents\Services\QueueReaper;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueueReapTest extends TestCase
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

        // The suite shares the dev database, so start from a clean lease state.
        $this->driver->reapExpired(1000);
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);
    }

    #[Test('the reaper clears only expired leases')]
    public function only_expired_leases_are_reaped(): void
    {
        $expired = $this->pushJob('expired', QueuePriority::NORMAL->value, 0, 1, $this->queue);
        $live = $this->pushJob('live', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertSame($expired, $this->driver->pop($this->queue)['id']);
        $this->assertSame($live, $this->driver->pop($this->queue)['id']);

        $this->expire($expired);

        $this->assertSame(1, $this->driver->reapExpired());
        $this->assertSame(0, (int) $this->queueRow($expired)['reserved_until']);
        $this->assertNull($this->queueRow($expired)['worker_id']);
        $this->assertNull($this->queueRow($expired)['reserved_at']);
        $this->assertGreaterThan(0, (int) $this->queueRow($live)['reserved_until']);
        $this->assertNotNull($this->queueRow($live)['worker_id']);

        // Nothing is left to reap.
        $this->assertSame(0, $this->driver->reapExpired());
    }

    #[Test('the reaper clears the reservation timestamp')]
    public function reap_clears_reserved_at(): void
    {
        $id = $this->pushJob('no longer processing', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->driver->pop($this->queue);
        $this->assertNotNull($this->queueRow($id)['reserved_at']);

        $this->expire($id);
        $this->driver->reapExpired();

        $row = $this->queueRow($id);

        $this->assertNull($row['reserved_at']);
        $this->assertSame(0, (int) $row['reserved_until']);
        $this->assertNull($row['worker_id']);
    }

    #[Test('a reaped job is claimable again')]
    public function a_reaped_job_is_claimable(): void
    {
        $id = $this->pushJob('come back', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertSame($id, $this->driver->pop($this->queue)['id']);

        $this->expire($id);
        $this->driver->reapExpired();

        $again = $this->driver->pop($this->queue);

        $this->assertSame($id, $again['id']);
        $this->assertSame(2, $again['attempts']);
    }

    #[Test('the reaper respects the batch limit')]
    public function batch_limit_is_respected(): void
    {
        $this->expireAll($this->pushClaimed(3));

        $this->assertSame(2, $this->driver->reapExpired(2));
        $this->assertSame(1, $this->driver->reapExpired(2));
    }

    #[Test('a sweep stops after ten batches')]
    public function a_sweep_stops_after_ten_batches(): void
    {
        $this->expireAll($this->pushClaimed(11));

        $reaper = new QueueReaper($this->driver);

        $this->assertSame(10, $reaper->sweep(1));
        $this->assertSame(1, $this->driver->reapExpired(1));
    }

    #[Test('drivers without leases reclaim nothing')]
    public function drivers_without_leases_reclaim_nothing(): void
    {
        $queue = new InMemoryQueue();

        $queue->push('memory', QueuePriority::NORMAL->value, 0, 1, 'memory');

        $this->assertSame(0, $queue->reapExpired());
        $this->assertSame(0, (new QueueReaper($queue))->sweep());
    }

    /**
     * Push and claim all jobs first, then expire them, so no claim in between
     * can take a row that an earlier iteration already expired.
     *
     * @return array<int, int>
     */
    private function pushClaimed(int $count): array
    {
        $ids = [];

        for ($i = 0; $i < $count; $i++) {
            $ids[] = $this->pushJob("job {$i}", QueuePriority::NORMAL->value, 0, 1, $this->queue);
        }

        for ($i = 0; $i < $count; $i++) {
            $this->assertNotNull($this->driver->pop($this->queue));
        }

        return $ids;
    }

    /**
     * @param array<int, int> $jobIds
     */
    private function expireAll(array $jobIds): void
    {
        foreach ($jobIds as $jobId) {
            $this->expire($jobId);
        }
    }

    private function expire(int $jobId): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $jobId)
            ->update(['reserved_until' => (int) floor(microtime(true) * 1000) - 1000]);
    }
}
