<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Contracts;

use Capability\ForgeEvents\Enums\QueuePriority;

/**
 * A queue driver.
 *
 * Time is milliseconds at this boundary. Drivers that persist delay store it as
 * epoch milliseconds, so a 1000 ms delay is one second on every database.
 */
interface QueueInterface
{
    /**
     * @param int $priority Lower runs first — use QueuePriority values.
     * @param int $delayMilliseconds Delay before the job becomes claimable.
     * @param string|null $eventClass Event class for the `event_class` column.
     */
    public function push(
        string $payload,
        int $priority = QueuePriority::NORMAL->value,
        int $delayMilliseconds = 0,
        int $maxRetries = 3,
        string $queue = 'default',
        ?string $eventClass = null
    ): void;

    /**
     * Claim the next runnable job.
     *
     * @return array{id: int|string|null, payload: string, queue: string, attempts: int, priority: int}|null
     */
    public function pop(string $queue = 'default'): ?array;

    /**
     * Terminal writes return false when the lease was lost: the job belongs to
     * another worker now, and the result must be dropped instead of written.
     */
    public function delete(int $jobId): bool;

    /**
     * Ops path: remove a job whatever worker holds it. Not for workers.
     */
    public function deleteUnfenced(int $jobId): bool;

    public function fail(int $jobId, array $metadata = []): bool;

    /**
     * Replace a job with an identical row that keeps the attempts count.
     * Must be atomic: never delete the old row before the replacement exists.
     */
    public function requeue(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool;

    /**
     * Ops path: replace a job whatever worker holds it. Not for workers.
     */
    public function requeueUnfenced(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool;

    /**
     * Give a reserved job back to the queue without replacing it.
     */
    public function release(int $jobId, int $delayMilliseconds = 0): bool;

    /**
     * Push the lease of a running job forward. Returns false when this worker no
     * longer owns the job. Drivers without leases always return true.
     */
    public function renewLease(int $jobId): bool;

    /**
     * Merge metadata onto the job row. Returns false when this worker no
     * longer owns the lease. Drivers without rows always return true.
     *
     * @param array<string, mixed> $metadata
     */
    public function updateMetadata(int $jobId, array $metadata): bool;

    /**
     * The id this process writes on every claim and every fenced write.
     * Defaults to host:pid:boot. Drivers without leases ignore it.
     */
    public function setWorkerId(string $workerId): void;

    /**
     * Clear expired leases so the jobs are claimable again. Returns the number
     * of rows reclaimed.
     */
    public function reapExpired(int $limit = 100): int;

    /**
     * Seconds until the next job becomes claimable; 0 when one is ready now or
     * the queue is empty.
     */
    public function getNextJobDelay(string $queue = 'default'): ?float;

    public function count(string $queue = 'default'): int;

    public function clear(string $queue = 'default'): void;
}
