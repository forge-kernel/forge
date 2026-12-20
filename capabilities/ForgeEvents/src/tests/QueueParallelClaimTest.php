<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use PDO;
use Throwable;

/**
 * Proves that several worker processes can claim from one shared queue without
 * double-claiming or dropping a job. This is the only test that exercises
 * SKIP LOCKED, so it needs a real mysql or pgsql database.
 *
 * Run it like the worker runs: DB_PERSISTENT=false, so a forked child opens
 * its own handle instead of reusing the parent's persistent one.
 */
#[Group('forge-events')]
final class QueueParallelClaimTest extends TestCase
{
    use QueueTestSupport;

    private const int JOBS = 200;
    private const int WORKERS = 4;
    private const int CHILD_TIMEOUT_SECONDS = 60;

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

    #[Test('four forked claimers claim every job exactly once')]
    public function four_claimers_claim_each_job_once(): void
    {
        $driverName = $this->queueBuilder()->getConnection()->getPdo()
            ->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driverName === 'sqlite') {
            $this->markTestIncomplete(
                'SKIP LOCKED exists only on mysql/pgsql; run with DB_DRIVER=mysql or pgsql.',
            );

            return;
        }

        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl_fork unavailable');

            return;
        }

        if (filter_var(getenv('DB_PERSISTENT') ?: 'true', FILTER_VALIDATE_BOOLEAN)) {
            $this->markTestIncomplete(
                'A forked child must not reuse a persistent handle; run with DB_PERSISTENT=false.',
            );

            return;
        }

        $this->seedJobs();

        $files = [];
        $errors = [];
        $pids = [];

        for ($worker = 0; $worker < self::WORKERS; $worker++) {
            $file = sys_get_temp_dir() . '/forge_queue_claim_' . bin2hex(random_bytes(4)) . '.txt';
            $files[$worker] = $file;
            $errors[$worker] = $file . '.err';
            touch($file);

            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->markTestSkipped('pcntl_fork failed');

                return;
            }

            if ($pid === 0) {
                $this->claimInChild($worker, $file, $errors[$worker]);
            }

            $pids[$worker] = $pid;
        }

        $statuses = [];
        $deadline = microtime(true) + self::CHILD_TIMEOUT_SECONDS;

        foreach ($pids as $worker => $pid) {
            $statuses[$worker] = $this->waitForChild($pid, $deadline);
        }

        // A child closed its copy of the inherited MySQL socket, so the parent
        // opens its own handle again before it reads the queue.
        $connection = $this->queueBuilder()->getConnection();

        if (method_exists($connection, 'reconnect')) {
            $connection->reconnect();
        }

        $claimed = $this->collectClaimed($files, $errors);

        foreach ($files as $file) {
            @unlink($file);
        }

        foreach ($errors as $file) {
            @unlink($file);
        }

        $this->assertNotContains(
            null,
            array_values($statuses),
            'every child must exit within ' . self::CHILD_TIMEOUT_SECONDS . ' seconds',
        );
        $this->assertSame(
            array_fill(0, self::WORKERS, 0),
            array_values($statuses),
            'every child must exit 0',
        );
        $this->assertCount(self::JOBS, $claimed, 'every seeded job must be claimed once');
        $this->assertCount(
            self::JOBS,
            array_unique($claimed),
            'no job id may be claimed by two workers',
        );
        $this->assertSame(0, $this->driver->count($this->queue), 'the queue is empty afterwards');
    }

    /**
     * Wait at most until the shared deadline. A stuck child is killed, so it
     * cannot hang the whole suite; the null status fails the test.
     */
    private function waitForChild(int $pid, float $deadline): ?int
    {
        $status = 0;

        while (microtime(true) < $deadline) {
            $result = pcntl_waitpid($pid, $status, WNOHANG);

            if ($result === $pid) {
                return pcntl_wexitstatus($status);
            }

            if ($result === -1) {
                return null;
            }

            usleep(20000);
        }

        if (function_exists('posix_kill')) {
            posix_kill($pid, SIGKILL);
        }

        return null;
    }

    private function seedJobs(): void
    {
        for ($job = 0; $job < self::JOBS; $job++) {
            $this->driver->push('parallel-' . $job, QueuePriority::NORMAL->value, 0, 1, $this->queue);
        }

        $this->assertSame(self::JOBS, $this->driver->count($this->queue), 'fixture is complete');
    }

    /**
     * Child process: claim and delete until the queue is empty, then write the
     * ids it owned to its own file. Never returns.
     */
    private function claimInChild(int $worker, string $file, string $errorFile): never
    {
        try {
            $connection = $this->queueBuilder()->getConnection();

            if (method_exists($connection, 'reconnect')) {
                $connection->reconnect();
            }

            $driver = $this->databaseQueue();
            $driver->setWorkerId((gethostname() ?: 'host') . ':child:' . $worker);

            for ($claimed = 0; $claimed < self::JOBS; $claimed++) {
                $job = $driver->pop($this->queue);

                if ($job === null) {
                    break;
                }

                if (!$driver->delete((int) $job['id'])) {
                    throw new \RuntimeException('fenced delete refused job ' . $job['id']);
                }

                file_put_contents($file, $job['id'] . "\n", FILE_APPEND);
            }

            exit(0);
        } catch (Throwable $error) {
            file_put_contents($errorFile, get_class($error) . ': ' . $error->getMessage());

            exit(1);
        }
    }

    /**
     * @param array<int, string> $files
     * @param array<int, string> $errors
     * @return array<int, int>
     */
    private function collectClaimed(array $files, array $errors): array
    {
        $claimed = [];

        foreach ($files as $worker => $file) {
            if (is_file($errors[$worker])) {
                $this->assertTrue(false, 'child failed: ' . file_get_contents($errors[$worker]));
            }

            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

            foreach ($lines as $line) {
                $claimed[] = (int) $line;
            }
        }

        return $claimed;
    }
}
