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
final class WorkerPruneTest extends TestCase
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

    #[Test('prune deletes only rows older than the window')]
    public function prunes_only_stale_rows(): void
    {
        $old = [$this->staleWorker(7200), $this->staleWorker(7200), $this->staleWorker(7200)];
        $live = $this->staleWorker(5);

        $this->assertSame(3, $this->registry->prune(3600));

        foreach ($old as $id) {
            $this->assertNull($this->workerRow($id));
        }

        $this->assertNotNull($this->workerRow($live));
    }

    #[Test('prune respects the batch limit')]
    public function prune_respects_the_batch_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->staleWorker(7200);
        }

        $this->assertSame(2, $this->registry->prune(3600, 2));
        $this->assertSame(2, $this->registry->prune(3600, 2));
        $this->assertSame(1, $this->registry->prune(3600, 2));
        $this->assertSame(0, $this->registry->prune(3600, 2));
    }

    private function staleWorker(int $ageSeconds): string
    {
        $id = 'test_' . bin2hex(random_bytes(6));
        $this->ids[] = $id;
        $seen = time() - $ageSeconds;

        $this->queueBuilder()->getConnection()->getPdo()
            ->prepare('INSERT INTO queue_workers
                (id, host, pid, queues, started_at, last_seen_at, jobs_processed, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, 'node-a', 1, null, $seen, $seen, 0, 'running']);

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
}
