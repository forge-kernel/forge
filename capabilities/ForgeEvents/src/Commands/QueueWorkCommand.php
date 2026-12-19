<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Commands;

use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Services\ConnectionRecovery;
use Capability\ForgeEvents\Services\EventDispatcher;
use Capability\ForgeEvents\Services\QueueReaper;
use Capability\ForgeEvents\Services\WorkerRegistry;
use Forge\CLI\Attributes\Arg;
use Forge\CLI\Attributes\Cli;
use Forge\CLI\Command;
use Forge\CLI\Traits\Wizard;
use Forge\Core\Config\Config;
use Throwable;

#[Cli(
    command: 'queue:work',
    description: 'Process queued events',
    usage: 'queue:work [--workers=1] [--queues=queue1,queue2] [--worker-id=NAME] [--once] [--max-jobs=N] [--max-time=SECONDS] [--memory=256M]',
    examples: [
        'queue:work --workers=2',
        'queue:work --queues=emails,notifications',
        'queue:work --workers=2 --queues=emails,notifications',
        'queue:work --once',
        'queue:work --max-jobs=100 --max-time=3600 --memory=256M',
        'queue:work --worker-id=node-b',
        'queue:work  (starts wizard)'
    ]
)]
final class QueueWorkCommand extends Command
{
    use Wizard;

    private static bool $shutdown = false;

    #[Arg(
        name: 'workers',
        description: 'Number of workers per queue',
        default: 1,
        required: false,
        validate: '/^\d+$/'
    )]
    private int $workers = 1;

    #[Arg(
        name: 'queues',
        description: 'Comma-separated list of queue names (overrides QUEUE_LIST)',
        default: null,
        required: false
    )]
    private ?string $queues = null;

    #[Arg(
        name: 'worker-id',
        description: 'Worker id prefix for claims (default host:pid:boot)',
        default: null,
        required: false
    )]
    private ?string $workerId = null;

    #[Arg(
        name: 'once',
        description: 'Process at most one job and exit (no forking)',
        default: false,
        required: false
    )]
    private bool $once = false;

    #[Arg(
        name: 'max-jobs',
        description: 'Exit after processing N jobs (0 = unlimited)',
        default: 0,
        required: false
    )]
    private int|string $maxJobs = 0;

    #[Arg(
        name: 'max-time',
        description: 'Exit after N seconds (0 = unlimited)',
        default: 0,
        required: false
    )]
    private int|string $maxTime = 0;

    #[Arg(
        name: 'memory',
        description: 'Memory ceiling before the worker exits, e.g. 256M',
        default: '256M',
        required: false
    )]
    private string $memory = '256M';

    public function __construct(
        private readonly EventDispatcher $dispatcher,
        private readonly Config $config,
        private readonly WorkerRegistry $registry
    ) {
    }

    public function execute(array $args): int
    {
        $this->wizard($args);

        $queues = $this->resolveQueues();

        if ($queues === []) {
            $this->error('Invalid queue list provided');
            return 1;
        }

        if ($this->once) {
            return $this->processOne($queues);
        }

        $workers = max(1, $this->workers);

        // No global async signals: the loop calls pcntl_signal_dispatch().
        pcntl_signal(SIGINT, fn() => self::$shutdown = true);
        pcntl_signal(SIGTERM, fn() => self::$shutdown = true);

        foreach ($queues as $queue) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->error("Unable to fork worker for queue {$queue}");
                return 1;
            }
            if ($pid === 0) {
                $this->spawnWorkers($queue, $workers);
                exit(0);
            }
        }

        while (pcntl_wait($status) !== -1) {
        }

        $this->info('All workers terminated.');
        return 0;
    }

    /**
     * @param array<int, string> $queues
     */
    private function processOne(array $queues): int
    {
        $this->dispatcher->queue()->setWorkerId($this->workerIdForProcess());

        foreach ($queues as $queue) {
            $id = $this->dispatcher->processNextEvent($queue);

            if ($id !== null) {
                $this->info("Queue {$queue} processed job {$id}");
                return 0;
            }
        }

        return 0;
    }

    private function spawnWorkers(string $queue, int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->error("Unable to fork worker {$i}/{$count} for queue {$queue}");
                continue;
            }
            if ($pid === 0) {
                $this->workerLoop($queue);
                exit(0);
            }
        }

        while (pcntl_wait($status) !== -1) {
        }
    }

    private function workerLoop(string $queue): void
    {
        $pid = getmypid();
        $workerId = $this->workerIdForProcess();
        $this->dispatcher->queue()->setWorkerId($workerId);
        $this->info("Worker for queue '{$queue}' started (PID {$pid}, id {$workerId})");

        try {
            $this->registry->register($workerId, gethostname() ?: 'unknown', (int) $pid, [$queue]);
        } catch (Throwable $e) {
            $this->warning("Worker for queue '{$queue}' could not register: {$e->getMessage()}");
        }

        $jobsHandled = 0;
        $backOff = 0.1;
        $maxBackOff = 5.0;
        $gcCycle = 50;
        $startedAt = time();
        $maxJobs = (int) $this->maxJobs;
        $maxTime = (int) $this->maxTime;
        $memoryLimit = $this->memoryLimitBytes($this->memory);
        $reapEvery = (int) $this->config->get('forge_events.reap_interval_seconds', 30);
        $reaper = new QueueReaper($this->dispatcher->queue());
        $lastReap = time();
        $heartbeatEvery = $this->registry->heartbeatInterval();
        $lastHeartbeat = time();
        $reportedJobs = 0;

        // Finish the job in flight, then exit: the claim that would be lost by
        // exiting inside the handler is exactly the row the 600s heuristic
        // would otherwise have to reclaim.
        pcntl_signal(SIGTERM, fn() => self::$shutdown = true);
        pcntl_signal(SIGINT, fn() => self::$shutdown = true);

        while (!self::$shutdown) {
            pcntl_signal_dispatch();

            if ($maxTime > 0 && (time() - $startedAt) >= $maxTime) {
                $this->warning("Worker for queue '{$queue}' reached --max-time, exiting.");
                break;
            }

            if ($memoryLimit > 0 && memory_get_usage(true) >= $memoryLimit) {
                $this->warning("Worker for queue '{$queue}' reached --memory, exiting.");
                break;
            }

            try {
                if ((time() - $lastHeartbeat) >= $heartbeatEvery) {
                    // Move the timer before the write: a failing registry must
                    // retry next interval, not on every loop.
                    $lastHeartbeat = time();
                    $this->registry->heartbeat($workerId, $jobsHandled - $reportedJobs);
                    $reportedJobs = $jobsHandled;
                }

                if ($reapEvery > 0 && (time() - $lastReap) >= $reapEvery) {
                    $lastReap = time();
                    $reaped = $reaper->sweep();

                    if ($reaped > 0) {
                        $this->info("Worker for queue '{$queue}' reclaimed {$reaped} expired job lease(s).");
                    }

                    $pruned = $this->registry->prune(WorkerRegistry::PRUNE_AFTER_SECONDS);

                    if ($pruned > 0) {
                        $this->info("Worker for queue '{$queue}' pruned {$pruned} old registry row(s).");
                    }
                }

                $id = $this->dispatcher->processNextEvent($queue);

                if ($id === null) {
                    $next = $this->dispatcher->getNextJobDelay($queue) ?? 0;
                    $sleep = $next > 0 ? min($next, $maxBackOff) : $backOff;
                    usleep((int) ($sleep * 1_000_000));
                    $backOff = min($backOff * 2, $maxBackOff);
                    continue;
                }

                $this->info("Queue {$queue} processed job {$id}");
                $jobsHandled++;
                $backOff = 0.1;

                if ($jobsHandled % $gcCycle === 0) {
                    gc_collect_cycles();
                }

                if ($maxJobs > 0 && $jobsHandled >= $maxJobs) {
                    $this->warning("Worker for queue '{$queue}' reached --max-jobs, exiting.");
                    break;
                }
            } catch (Throwable $e) {
                $this->error("Worker for queue '{$queue}' error: {$e->getMessage()}");

                if (ConnectionRecovery::recover($this->dispatcher->connection(), $e)) {
                    $this->warning("Worker for queue '{$queue}' reconnected to the database.");

                    // The job in flight still holds this worker's lease. Give
                    // it back so another worker can run it now, not after the
                    // lease expires.
                    $released = $this->dispatcher->releaseCurrentJob();

                    if ($released !== null) {
                        $this->warning("Worker for queue '{$queue}' released job {$released} after the reconnect.");
                    }
                }

                usleep((int) ($backOff * 1_000_000));
                $backOff = min($backOff * 2, $maxBackOff);
            }
        }

        $this->warning("Worker for queue '{$queue}' (PID {$pid}) exiting gracefully.");

        try {
            $this->registry->deregister($workerId);
        } catch (Throwable $e) {
            $this->warning("Worker for queue '{$queue}' could not deregister: {$e->getMessage()}");
        }
    }

    /**
     * The id this process claims under. An explicit --worker-id is a base: the
     * PID is appended, so forked workers never share a fence id.
     */
    private function workerIdForProcess(): string
    {
        $explicit = trim((string) $this->workerId);

        return DatabaseQueue::processWorkerId(
            $explicit === '' ? null : $explicit . ':' . getmypid()
        );
    }

    /**
     * @return array<int, string>
     */
    private function resolveQueues(): array
    {
        if ($this->queues !== null && $this->queues !== '') {
            return array_values(array_filter(
                array_map('trim', explode(',', $this->queues)),
                fn(string $queue): bool => $queue !== ''
            ));
        }

        $configured = $this->config->get('forge_events.queue_list', ['default']);

        return is_array($configured) ? array_values($configured) : ['default'];
    }

    private function memoryLimitBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
