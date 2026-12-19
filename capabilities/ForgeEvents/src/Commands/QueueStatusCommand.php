<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Commands;

use Capability\ForgeEvents\Contracts\ClockInterface;
use Capability\ForgeEvents\Services\DatabaseClock;
use Capability\ForgeEvents\Services\QueueHubService;
use Capability\ForgeEvents\Services\WorkerRegistry;
use Forge\CLI\Attributes\Arg;
use Forge\CLI\Attributes\Cli;
use Forge\CLI\Command;
use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\QueryBuilderInterface;

#[Cli(
    command: 'queue:status',
    description: 'Show queue depths, live workers and stuck leases',
    usage: 'queue:status [--json] [--check] [--grace=60]',
    examples: [
        'queue:status',
        'queue:status --json',
        'queue:status --check',
        'queue:status --check --grace=60 --json',
    ]
)]
final class QueueStatusCommand extends Command
{
    #[Arg(
        name: 'json',
        description: 'Print machine-readable JSON',
        default: false,
        required: false
    )]
    private bool $json = false;

    #[Arg(
        name: 'check',
        description: 'Exit 1 when a configured queue has no live worker',
        default: false,
        required: false
    )]
    private bool $check = false;

    #[Arg(
        name: 'grace',
        description: 'Extra seconds a worker may be silent before it counts as dead',
        default: 0,
        required: false
    )]
    private int|string $grace = 0;

    public function __construct(
        private readonly QueueHubService $hub,
        private readonly WorkerRegistry $registry,
        private readonly QueryBuilderInterface $queryBuilder,
        private readonly Config $config,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new DatabaseClock($queryBuilder);
    }

    private readonly ClockInterface $clock;

    public function execute(array $args): int
    {
        $json = $this->json;
        $check = $this->check;

        $heartbeat = $this->registry->heartbeatInterval();
        $window = $heartbeat * 2 + max(0, (int) $this->grace);

        $stats = $this->hub->getStatsByQueue();
        $workers = $this->registry->alive($window);
        $leases = $this->stuckLeases();

        $owned = [];
        foreach ($workers as $worker) {
            foreach ($worker['queues'] as $queue) {
                $owned[$queue] = ($owned[$queue] ?? 0) + 1;
            }
        }

        $named = array_unique([...$this->configuredQueues(), ...array_keys($stats)]);
        sort($named);

        $queues = [];
        foreach ($named as $queue) {
            $row = $stats[$queue] ?? ['pending' => 0, 'processing' => 0, 'failed' => 0];
            $queues[] = [
                'queue' => $queue,
                'pending' => (int) $row['pending'],
                'processing' => (int) $row['processing'],
                'failed' => (int) $row['failed'],
                'workers' => $owned[$queue] ?? 0,
            ];
        }

        $unowned = array_values(array_filter(
            $this->configuredQueues(),
            static fn (string $queue): bool => !isset($owned[$queue])
        ));

        $ok = $unowned === [];

        if ($json) {
            $this->line(json_encode([
                'queues' => $queues,
                'workers' => $workers,
                'stuck_leases' => $leases,
                'unowned_queues' => $unowned,
                'ok' => $ok,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

            return $check && !$ok ? 1 : 0;
        }

        $this->info('Queue status');
        $this->table(
            ['queue', 'pending', 'processing', 'failed', 'workers'],
            $queues
        );

        $this->line('');
        $this->info(sprintf('Live workers (heartbeat %ds, window %ds)', $heartbeat, $window));

        if ($workers === []) {
            $this->warning('No live workers.');
        } else {
            $this->table(
                ['id', 'host', 'pid', 'queues', 'last seen', 'jobs'],
                array_map(static fn (array $worker): array => [
                    'id' => $worker['id'],
                    'host' => $worker['host'],
                    'pid' => $worker['pid'],
                    'queues' => implode(',', $worker['queues']),
                    'last seen' => gmdate('Y-m-d H:i:s', $worker['last_seen_at']),
                    'jobs' => $worker['jobs_processed'],
                ], $workers)
            );
        }

        $this->line('');
        $oldest = $leases['oldest'] > 0
            ? gmdate('Y-m-d H:i:s', intdiv($leases['oldest'], 1000))
            : 'none';

        $this->line("Stuck leases: {$leases['count']} (oldest: {$oldest})");

        if ($unowned !== []) {
            $this->warning('Queues with no live worker: ' . implode(', ', $unowned));
        } else {
            $this->success('Every configured queue has a live worker.');
        }

        return $check && !$ok ? 1 : 0;
    }

    /**
     * @return array{count: int, oldest: int}
     */
    private function stuckLeases(): array
    {
        $nowMs = $this->clock->nowMs();

        $row = $this->queryBuilder->reset()
            ->setTable('queue_jobs')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('MIN(reserved_until) as oldest')
            ->whereRaw('reserved_until > 0 AND reserved_until <= :now_ms', ['now_ms' => $nowMs])
            ->first();

        return [
            'count' => (int) ($row['count'] ?? 0),
            'oldest' => (int) ($row['oldest'] ?? 0),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function configuredQueues(): array
    {
        $configured = $this->config->get('forge_events.queue_list', ['default']);

        return is_array($configured)
            ? array_values(array_map('strval', $configured))
            : ['default'];
    }
}
