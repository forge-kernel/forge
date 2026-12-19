<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Contracts\QueueInterface;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeSqlOrm\ORM\Paginator;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\Helpers\Url;

class QueueHubService
{
    public function __construct(
        private readonly QueryBuilderInterface $queryBuilder,
        private readonly QueueInterface $queue,
    ) {
    }

    public function getJobs(
        array $filters,
        string $sortColumn,
        string $sortDirection,
        int $page,
        int $perPage,
        bool $includeDetails = false
    ): Paginator {
        $countQuery = $this->buildFilteredQuery($filters);
        $total = $countQuery->count();

        $dataQuery = $this->buildFilteredQuery($filters);
        $offset = ($page - 1) * $perPage;
        $items = $dataQuery
            ->orderBy($sortColumn, $sortDirection)
            ->limit($perPage)
            ->offset($offset)
            ->get();

        $processedItems = [];
        foreach ($items as $item) {
            $processedItems[] = $this->enrichJobData($item, $includeDetails);
        }

        return new Paginator(
            items: $processedItems,
            total: $total,
            perPage: $perPage,
            currentPage: $page,
            cursor: null,
            sortColumn: $sortColumn,
            sortDirection: $sortDirection,
            filters: $filters,
            search: $filters['search'] ?? null,
            searchFields: [],
            baseUrl: Url::baseUrl() . '/hub/queues',
            queryParams: []
        );
    }

    public function getJobDetails(int $jobId): ?array
    {
        $job = $this->queryBuilder->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $jobId)
            ->first();

        if (!$job) {
            return null;
        }

        return $this->enrichJobData($job, true);
    }

    public function getJobStatus(array $job): string
    {
        if (!empty($job['failed_at'])) {
            return 'failed';
        }
        if (!empty($job['reserved_at'])) {
            return 'processing';
        }
        if ($this->availableAt($job) > $this->nowMs()) {
            return 'scheduled';
        }
        return 'pending';
    }

    public function getQueues(): array
    {
        return array_column($this->queryBuilder->reset()
            ->setTable('queue_jobs')
            ->select('DISTINCT queue')
            ->get(), 'queue');
    }

    /**
     * Totals over every queue, summed from the grouped query so the SQL lives
     * in one place.
     */
    public function getStats(): array
    {
        $stats = ['total' => 0, 'pending' => 0, 'processing' => 0, 'failed' => 0];

        foreach ($this->getStatsByQueue() as $row) {
            $stats['total'] += $row['total'];
            $stats['pending'] += $row['pending'];
            $stats['processing'] += $row['processing'];
            $stats['failed'] += $row['failed'];
        }

        return $stats;
    }

    /**
     * Counts per queue in one aggregate query.
     *
     * @return array<string, array{total: int, pending: int, processing: int, failed: int}>
     */
    public function getStatsByQueue(): array
    {
        $nowMs = $this->nowMs();

        $rows = $this->queryBuilder->reset()
            ->setTable('queue_jobs')
            ->selectRaw('queue')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN failed_at IS NOT NULL THEN 1 END) as failed')
            ->selectRaw('COUNT(CASE WHEN reserved_at IS NOT NULL AND failed_at IS NULL THEN 1 END) as processing')
            ->selectRaw("
            COUNT(CASE WHEN
                reserved_at IS NULL AND
                failed_at IS NULL AND
                available_at <= :now_ms
            THEN 1 END) as pending",
                ['now_ms' => $nowMs]
            )
            ->groupBy('queue')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            $stats[(string) $row['queue']] = [
                'total' => (int) $row['total'],
                'pending' => (int) $row['pending'],
                'processing' => (int) $row['processing'],
                'failed' => (int) $row['failed'],
            ];
        }

        return $stats;
    }

    public function retryJob(int $jobId): bool
    {
        try {
            $job = $this->queryBuilder->reset()
                ->setTable('queue_jobs')
                ->where('id', '=', $jobId)
                ->first();

            if (!$job || empty($job['failed_at'])) {
                return false;
            }

            // One transaction in the driver: replacement inserted, old row
            // deleted, attempts carried over, priority preserved.
            return $this->queue->requeueUnfenced($jobId, 0);
        } catch (\Throwable) {
            return false;
        }
    }

    public function deleteJob(int $jobId): bool
    {
        try {
            return $this->queue->deleteUnfenced($jobId);
        } catch (\Throwable) {
            return false;
        }
    }

    public function triggerJob(int $jobId): bool
    {
        try {
            // Ops path: a runnable copy replaces the row, whatever worker holds
            // it. The old lease dies with the row, so its owner loses the fence.
            return $this->queue->requeueUnfenced($jobId, 0);
        } catch (\Throwable) {
            return false;
        }
    }

    public function parsePayload(string $payload): ?array
    {
        try {
            $data = @unserialize($payload);
            if ($data === false) {
                return null;
            }

            if (!is_array($data)) {
                return null;
            }

            return [
                'class' => $data['class'] ?? null,
                'event' => $data['event'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'attempts' => $data['attempts'] ?? 0,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function buildFilteredQuery(array $filters): QueryBuilderInterface
    {
        $query = $this->queryBuilder->reset()->setTable('queue_jobs');
        $nowMs = $this->nowMs();

        if (!empty($filters['status'])) {
            $status = $filters['status'];
            $query = match ($status) {
                'pending' => $query->whereNull('reserved_at')
                    ->whereNull('failed_at')
                    ->whereRaw('available_at <= :now_ms', ['now_ms' => $nowMs]),
                'processing' => $query->whereNotNull('reserved_at')
                    ->whereNull('failed_at'),
                'failed' => $query->whereNotNull('failed_at'),
                'scheduled' => $query->whereRaw('available_at > :now_ms', ['now_ms' => $nowMs])
                    ->whereNull('reserved_at')
                    ->whereNull('failed_at'),
                default => $query,
            };
        }

        if (!empty($filters['queue'])) {
            $query = $query->where('queue', '=', $filters['queue']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query = $query->whereRaw('(payload LIKE :search OR queue LIKE :search)', [
                'search' => "%{$search}%"
            ]);
        }

        return $query;
    }

    private function enrichJobData(array $job, bool $includeDetails = false): array
    {
        $status = $this->getJobStatus($job);
        $payloadData = $this->parsePayload($job['payload'] ?? '');

        $enriched = [
            'id' => (int) $job['id'],
            'queue' => $job['queue'] ?? 'default',
            'status' => $status,
            'priority' => (int) ($job['priority'] ?? QueuePriority::NORMAL->value),
            'attempts' => (int) ($job['attempts'] ?? 0),
            'max_retries' => (int) ($job['max_retries'] ?? 1),
            'created_at' => $job['created_at'] ?? null,
            'available_at' => $this->availableAt($job),
            'process_at' => $job['process_at'] ?? null,
            'reserved_at' => $job['reserved_at'] ?? null,
            'failed_at' => $job['failed_at'] ?? null,
            'event_class' => $payloadData['class'] ?? null,
        ];

        if ($includeDetails) {
            $enriched['details'] = [
                'payload' => $payloadData,
                'metadata' => [
                    'queue' => $job['queue'] ?? 'default',
                    'priority' => (int) ($job['priority'] ?? QueuePriority::NORMAL->value),
                    'attempts' => (int) ($job['attempts'] ?? 0),
                    'max_retries' => (int) ($job['max_retries'] ?? 1),
                ],
            ];
        }

        return $enriched;
    }

    /**
     * Scheduling instant in epoch milliseconds. Rows written before the
     * available_at migration fall back to process_at.
     */
    private function availableAt(array $job): int
    {
        $availableAt = $job['available_at'] ?? null;

        if ($availableAt !== null && $availableAt !== '') {
            return (int) $availableAt;
        }

        $processAt = $job['process_at'] ?? null;

        if (is_string($processAt) && $processAt !== '') {
            return (int) strtotime($processAt) * 1000;
        }

        return 0;
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
