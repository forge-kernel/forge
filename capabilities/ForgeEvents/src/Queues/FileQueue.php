<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Queues;

use Capability\ForgeEvents\Contracts\QueueInterface;
use Capability\ForgeEvents\Enums\QueuePriority;
use Forge\Core\Helpers\FileExistenceCache;
use Forge\Traits\FileHelper;

/**
 * Single-host file driver.
 *
 * A popped job is removed from disk immediately, so it cannot be recovered:
 * release() and requeue() are unsupported by construction and throw instead of
 * pretending to work. Use DatabaseQueue when retries or graceful shutdown
 * matter. Delays are honoured by pop(); the worker polls at its normal backoff
 * because getNextJobDelay() cannot cheaply know the earliest file.
 */
final class FileQueue implements QueueInterface
{
    use FileHelper;

    private string $queuePath;

    public function __construct(string $queueName)
    {
        $this->queuePath = BASE_PATH . "/storage/queues/{$queueName}";
        $this->ensureDirectoryExists($this->queuePath);
    }

    public function push(
        string $payload,
        int $priority = QueuePriority::NORMAL->value,
        int $delayMilliseconds = 0,
        int $maxRetries = 3,
        string $queue = 'default',
        ?string $eventClass = null
    ): void {
        $processAfter = microtime(true) + (max(0, $delayMilliseconds) / 1000);

        $file = sprintf(
            '%s/%010d_%s_%s_%s.job',
            $this->queuePath,
            $priority,
            $queue,
            str_replace('.', '_', (string) $processAfter),
            uniqid()
        );

        file_put_contents($file, serialize([
            'payload' => $payload,
            'attempts' => 0,
            'queue' => $queue,
            'priority' => $priority,
            'processAfter' => $processAfter,
        ]), LOCK_EX);
    }

    public function pop(string $queue = 'default'): ?array
    {
        $files = glob("{$this->queuePath}/*_{$queue}_*.job");

        if (empty($files)) {
            return null;
        }

        usort($files, static function (string $a, string $b): int {
            $priorityA = (int) substr(basename($a), 0, strpos(basename($a), '_'));
            $priorityB = (int) substr(basename($b), 0, strpos(basename($b), '_'));

            return $priorityA === $priorityB ? strcmp($a, $b) : $priorityA <=> $priorityB;
        });

        FileExistenceCache::preload($files);

        foreach ($files as $file) {
            if (!FileExistenceCache::exists($file)) {
                continue;
            }

            $handle = @fopen($file, 'r+');
            if (!$handle) {
                continue;
            }

            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);
                continue;
            }

            $content = stream_get_contents($handle);
            $jobData = @unserialize((string) $content);

            if (!is_array($jobData)) {
                flock($handle, LOCK_UN);
                fclose($handle);
                error_log("Failed to unserialize job file: {$file}");
                @unlink($file);
                continue;
            }

            if (isset($jobData['processAfter']) && $jobData['processAfter'] > microtime(true)) {
                flock($handle, LOCK_UN);
                fclose($handle);
                continue;
            }

            $originalPayload = $jobData['payload'] ?? null;
            if (!is_string($originalPayload) || $originalPayload === '') {
                flock($handle, LOCK_UN);
                fclose($handle);
                error_log("Job file {$file} has no payload.");
                @unlink($file);
                continue;
            }

            @unlink($file);
            flock($handle, LOCK_UN);
            fclose($handle);

            $processedPayload = @unserialize($originalPayload);
            if (!is_array($processedPayload)) {
                error_log("Job file {$file} payload is not a serialized array.");
                continue;
            }

            $processedPayload['attempts'] = (int) ($jobData['attempts'] ?? 0);

            return [
                'id' => null,
                'payload' => serialize($processedPayload),
                'queue' => (string) ($jobData['queue'] ?? $queue),
                'attempts' => (int) ($jobData['attempts'] ?? 0),
                'priority' => (int) ($jobData['priority'] ?? QueuePriority::NORMAL->value),
            ];
        }

        return null;
    }

    public function delete(int $jobId): bool
    {
        // The job file is removed when it is claimed.
        return true;
    }

    public function deleteUnfenced(int $jobId): bool
    {
        // The job file is removed when it is claimed.
        return true;
    }

    public function fail(int $jobId, array $metadata = []): bool
    {
        // No row is kept for file jobs; a failure is only reported by the caller.
        return true;
    }

    public function requeue(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        throw new \LogicException(
            'FileQueue cannot requeue a job: the job file is removed when it is claimed. Use the database driver.'
        );
    }

    public function requeueUnfenced(int $jobId, int $delayMilliseconds = 0, ?int $priority = null): bool
    {
        throw new \LogicException(
            'FileQueue cannot requeue a job: the job file is removed when it is claimed. Use the database driver.'
        );
    }

    public function release(int $jobId, int $delayMilliseconds = 0): bool
    {
        throw new \LogicException(
            'FileQueue cannot release a job: the job file is removed when it is claimed. Use the database driver.'
        );
    }

    public function renewLease(int $jobId): bool
    {
        // A file job is not leased.
        return true;
    }

    public function updateMetadata(int $jobId, array $metadata): bool
    {
        // No row is kept for file jobs, so there is no metadata to merge.
        return true;
    }

    public function setWorkerId(string $workerId): void
    {
        // No leases, so no worker id is written.
    }

    public function reapExpired(int $limit = 100): int
    {
        // A file job is not leased.
        return 0;
    }

    public function getNextJobDelay(string $queue = 'default'): ?float
    {
        // Delayed files stay on disk and pop() skips them until due.
        return 0.0;
    }

    public function count(string $queue = 'default'): int
    {
        $files = glob("{$this->queuePath}/*_{$queue}_*.job") ?: [];

        return count($files);
    }

    public function clear(string $queue = 'default'): void
    {
        $files = glob("{$this->queuePath}/*_{$queue}_*.job") ?: [];

        if (!empty($files)) {
            FileExistenceCache::preload($files);
        }

        foreach ($files as $file) {
            if (FileExistenceCache::exists($file)) {
                unlink($file);
            }
        }
    }
}
