<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Commands\QueueStatusCommand;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Services\QueueHubService;
use Capability\ForgeEvents\Services\WorkerRegistry;
use Forge\CLI\ArgumentBinder;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class QueueStatusCommandTest extends TestCase
{
    use QueueTestSupport;

    private string $queue;
    private WorkerRegistry $registry;
    private Config $config;

    /** @var array<int, string> */
    private array $workerIds = [];

    private mixed $previousQueues = null;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->ensureWorkersSchema();
        $this->clearTestWorkers();

        $this->queue = $this->uniqueQueue();
        $this->config = Container::getInstance()->get(Config::class);
        $this->registry = new WorkerRegistry($this->queueBuilder(), $this->config);

        // --check reads configured queues, so this test needs its own list.
        $this->previousQueues = $this->config->get('forge_events.queue_list', null);
        $this->config->set('forge_events.queue_list', [$this->queue]);
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue($this->queue);

        if ($this->workerIds !== []) {
            $this->queueBuilder()->reset()
                ->setTable('queue_workers')
                ->whereIn('id', $this->workerIds)
                ->delete();
        }

        $this->config->set(
            'forge_events.queue_list',
            $this->previousQueues ?? ['default', 'cron', 'pipelines']
        );
    }

    #[Test('the command lists every configured queue')]
    public function lists_configured_queues(): void
    {
        [$exit, $output] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString($this->queue, $output);
        $this->assertStringContainsString('No live workers.', $output);
        $this->assertStringContainsString('Stuck leases: 0', $output);
    }

    #[Test('--check exits 1 when a configured queue has no worker')]
    public function check_fails_without_a_worker(): void
    {
        [$exit, $output] = $this->runCommand(check: true);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Queues with no live worker', $output);
    }

    #[Test('--check exits 0 when every configured queue has a worker')]
    public function check_passes_with_a_worker(): void
    {
        $this->registerWorker();

        [$exit] = $this->runCommand(check: true);

        $this->assertSame(0, $exit);
    }

    #[Test('--json prints the documented keys')]
    public function json_output_has_the_documented_keys(): void
    {
        $this->registerWorker();

        [$exit, $output] = $this->runCommand(json: true);
        $data = json_decode($output, true);

        $this->assertSame(0, $exit);
        $this->assertTrue(is_array($data));

        foreach (['queues', 'workers', 'stuck_leases', 'unowned_queues', 'ok'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $queues = array_column($data['queues'], null, 'queue');

        $this->assertArrayHasKey($this->queue, $queues);
        $this->assertSame(1, $queues[$this->queue]['workers']);
        $this->assertTrue($data['ok']);
        $this->assertContains($this->workerIds[0], array_column($data['workers'], 'id'));
    }

    #[Test('--json reports a stuck lease')]
    public function json_counts_stuck_leases(): void
    {
        $id = $this->pushJob('stuck', QueuePriority::NORMAL->value, 0, 1, $this->queue);

        $this->assertNotNull($this->databaseQueue()->pop($this->queue));

        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $id)
            ->update(['reserved_until' => (int) floor(microtime(true) * 1000) - 1000]);

        [, $output] = $this->runCommand(json: true);
        $data = json_decode($output, true);

        $this->assertGreaterThanOrEqual(1, $data['stuck_leases']['count']);
        $this->assertGreaterThan(0, $data['stuck_leases']['oldest']);

        $this->databaseQueue()->reapExpired(1000);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runCommand(bool $json = false, bool $check = false, int $grace = 0): array
    {
        $command = new QueueStatusCommand(
            new QueueHubService($this->queueBuilder(), $this->databaseQueue()),
            $this->registry,
            $this->queueBuilder(),
            $this->config
        );

        $args = [];

        if ($json) {
            $args[] = '--json';
        }

        if ($check) {
            $args[] = '--check';
        }

        if ($grace > 0) {
            $args[] = '--grace=' . $grace;
        }

        ArgumentBinder::bind($command, $args);

        ob_start();
        $exit = $command->execute($args);
        $output = (string) ob_get_clean();

        return [$exit, $output];
    }

    private function registerWorker(): void
    {
        $id = 'test_' . bin2hex(random_bytes(6));
        $this->workerIds[] = $id;

        $this->registry->register($id, 'node-a', 4242, [$this->queue]);
    }

}
