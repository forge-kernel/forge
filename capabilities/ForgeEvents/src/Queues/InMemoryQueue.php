<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Queues;

use Capability\ForgeEvents\Contracts\QueueInterface;
use Capability\ForgeEvents\Enums\QueuePriority;

/**
 * Process-local driver for tests and single-request work. Jobs live in memory
 * only, so they are lost when the process exits.
 */
final class InMemoryQueue implements QueueInterface
{
    /**
     * @var array<string, array<int, array{id: int, payload: string, queue: string, attempts: int, priority: int, availableAt: int, failed: bool}>>
     */
    private array $queues = [];

    private int $sequence = 0;

    public function push(
        string $payload,
        int $priority = QueuePriority::NORMAL->value,
        int $delayMilliseconds = 0,
        int $maxRetries = 3,
        string $queue = 'default',
        ?string $eventClass = null
    ): void {
        $this->insert($queue, $payload, $priority, 0, $delayMilliseconds);
    }

    public function pop(string $queue = 'default'): ?array
    {
        $nowMs = $this->nowMs();
        $selected = null;

        foreach ($this->queues[$queue] ?? [] as $id => $job) {
            if ($job['failed'] || $job['availableAt'] > $nowMs) {
                continue;
            }

            if ($selected === null) {
                $selected = $id;
                continue;
            }

            $current = $this->queues[$queue][$selected];
            if ($job['priority'] < $current['priority']
                || ($job['priority'] === $current['priority'] && $job['availableAt'] < $current['availableAt'])
                || ($job['priority'] === $current['priority']
                    && $job['availableAt'] === $current['availableAt']
                    && $id < $selected)
            ) {
                $selected = $id;
            }
        }

        if ($selected === null) {
            return null;
        }

        $job = $this->queues[$queue][$selected];
        unset($this->queues[$queue][$selected]);

        return [
            'id' => $job['id'],
            'payload' => $job['payload'],
            'queue' => $job['queue'],
            'attempts' => $job['attempts'],
            'priority' => $job['priority'],
        ];
    }

    public function delete(int $jobId): bool
    {
        $found = $this->find($jobId) !== null;

        foreach ($this->queues as $queue => $jobs) {
            unset($this->queues[$queue][$jobId]);
        }

        return $found;
    }

    public function deleteUnfenced(int $jobId): bool
    {
        // No lease exists, so both delete paths are the same.
        return $this->delete($jobId);
    }

    public function fail(int $jobId, array $metadata = []): bool
    {
        if ($this->find($jobId) === null) {
            return false;
        }

        $this->mutate($jobId, static function (array $job): array {
            $job['failed'] = true;

            return $job;
        });

        return true;
    }

    public function requeue(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        $row = $this->find($jobId);

        if ($row === null) {
            return false;
        }

        $this->delete($jobId);
        $this->insert($row['queue'], $row['payload'], $priority ?? $row['priority'], $row['attempts'], $delayMilliseconds);

        return true;
    }

    public function requeueUnfenced(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        // No lease exists, so both requeue paths are the same.
        return $this->requeue($jobId, $delayMilliseconds, $priority);
    }

    public function release(int $jobId, int $delayMilliseconds = 0): bool
    {
        if ($this->find($jobId) === null) {
            return false;
        }

        // The claim already counted this attempt, so release must not add one.
        $this->mutate($jobId, function (array $job) use ($delayMilliseconds): array {
            $job['availableAt'] = $this->nowMs() + max(0, $delayMilliseconds);

            return $job;
        });

        return true;
    }

    public function renewLease(int $jobId): bool
    {
        // An in-memory job is not leased.
        return true;
    }

    public function updateMetadata(int $jobId, array $metadata): bool
    {
        // An in-memory job has no metadata column.
        return true;
    }

    public function setWorkerId(string $workerId): void
    {
        // No leases, so no worker id is written.
    }

    public function reapExpired(int $limit = 100): int
    {
        // An in-memory job is not leased.
        return 0;
    }

    public function getNextJobDelay(string $queue = 'default'): ?float
    {
        $nowMs = $this->nowMs();
        $earliest = null;

        foreach ($this->queues[$queue] ?? [] as $job) {
            if ($job['failed'] || $job['availableAt'] <= $nowMs) {
                continue;
            }

            if ($earliest === null || $job['availableAt'] < $earliest) {
                $earliest = $job['availableAt'];
            }
        }

        return $earliest === null ? 0.0 : max(0.0, ($earliest - $nowMs) / 1000);
    }

    public function count(string $queue = 'default'): int
    {
        return count($this->queues[$queue] ?? []);
    }

    public function clear(string $queue = 'default'): void
    {
        unset($this->queues[$queue]);
    }

    private function insert(string $queue, string $payload, int $priority, int $attempts, int $delayMilliseconds): void
    {
        $id = ++$this->sequence;

        $this->queues[$queue][$id] = [
            'id' => $id,
            'payload' => $payload,
            'queue' => $queue,
            'attempts' => $attempts,
            'priority' => $priority,
            'availableAt' => $this->nowMs() + max(0, $delayMilliseconds),
            'failed' => false,
        ];
    }

    /**
     * @return array{id: int, payload: string, queue: string, attempts: int, priority: int, availableAt: int, failed: bool}|null
     */
    private function find(int $jobId): ?array
    {
        foreach ($this->queues as $jobs) {
            if (isset($jobs[$jobId])) {
                return $jobs[$jobId];
            }
        }

        return null;
    }

    private function mutate(int $jobId, callable $mutator): void
    {
        foreach ($this->queues as $queue => $jobs) {
            if (!isset($jobs[$jobId])) {
                continue;
            }

            $this->queues[$queue][$jobId] = $mutator($jobs[$jobId]);

            return;
        }
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
