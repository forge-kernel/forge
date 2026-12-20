<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Services\WorkerRegistry;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class WorkerRegistryTest extends TestCase
{
    use QueueTestSupport;

    private WorkerRegistry $registry;

    /** @var array<int, string> */
    private array $ids = [];

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureWorkersSchema();
        $this->registry = new WorkerRegistry(
            $this->queueBuilder(),
            Container::getInstance()->get(Config::class)
        );
    }

    #[AfterEach]
    public function cleanup(): void
    {
        if ($this->ids !== []) {
            $this->queueBuilder()->reset()
                ->setTable('queue_workers')
                ->whereIn('id', $this->ids)
                ->delete();
        }
    }

    #[Test('a registered worker is alive with its queues')]
    public function register_makes_a_worker_alive(): void
    {
        $id = $this->workerId();

        $this->registry->register($id, 'node-a', 4242, ['default', 'cron']);

        $row = $this->workerRow($id);

        $this->assertNotNull($row);
        $this->assertSame('node-a', $row['host']);
        $this->assertSame(4242, (int) $row['pid']);
        $this->assertSame(['default', 'cron'], json_decode((string) $row['queues'], true));
        $this->assertSame('running', $row['status']);
        $this->assertSame(0, (int) $row['jobs_processed']);

        $alive = array_column($this->registry->alive(60), null, 'id');
        $this->assertArrayHasKey($id, $alive);
        $this->assertSame(['default', 'cron'], $alive[$id]['queues']);
    }

    #[Test('one heartbeat updates the timestamp and the job count')]
    public function heartbeat_updates_row(): void
    {
        $id = $this->workerId();
        $this->registry->register($id, 'node-a', 4242, ['default']);
        $this->age($id, 5);

        $before = time();
        $this->registry->heartbeat($id, 3);

        $row = $this->workerRow($id);
        $this->assertGreaterThanOrEqual($before, (int) $row['last_seen_at']);
        $this->assertSame(3, (int) $row['jobs_processed']);

        $this->registry->heartbeat($id, 2);

        $this->assertSame(5, (int) $this->workerRow($id)['jobs_processed']);
    }

    #[Test('a heartbeat for an unknown worker inserts the row')]
    public function heartbeat_inserts_an_unknown_worker(): void
    {
        $id = $this->workerId();

        $this->registry->heartbeat($id, 1);

        $row = $this->workerRow($id);
        $this->assertNotNull($row);
        $this->assertSame('running', $row['status']);
        $this->assertSame(1, (int) $row['jobs_processed']);
    }

    #[Test('deregister marks the worker stopped and keeps the row')]
    public function deregister_marks_stopped(): void
    {
        $id = $this->workerId();
        $this->registry->register($id, 'node-a', 4242, ['default']);

        $this->registry->deregister($id);

        $row = $this->workerRow($id);
        $this->assertNotNull($row);
        $this->assertSame('stopped', $row['status']);
    }

    #[Test('alive excludes a worker that stopped beating')]
    public function alive_excludes_a_stale_worker(): void
    {
        $id = $this->workerId();
        $this->registry->register($id, 'node-a', 4242, ['default']);
        $this->age($id, 120);

        $ids = array_column($this->registry->alive(60), 'id');

        $this->assertNotContains($id, $ids);
    }

    private function workerId(): string
    {
        $id = 'test_' . bin2hex(random_bytes(6));
        $this->ids[] = $id;

        return $id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function workerRow(string $id): ?array
    {
        return $this->queueBuilder()->reset()
            ->setTable('queue_workers')
            ->where('id', '=', $id)
            ->first();
    }

    private function age(string $id, int $seconds): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_workers')
            ->where('id', '=', $id)
            ->update(['last_seen_at' => time() - $seconds]);
    }
}
