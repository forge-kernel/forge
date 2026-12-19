<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Contracts\QueueInterface;

/**
 * Reclaims expired leases in bounded batches, so one sweep cannot hold the
 * connection for long.
 */
final class QueueReaper
{
    public const int DEFAULT_BATCH_SIZE = 100;
    public const int MAX_BATCHES = 10;

    public function __construct(private readonly QueueInterface $queue)
    {
    }

    /**
     * Returns the number of reclaimed rows.
     */
    public function sweep(int $batchSize = self::DEFAULT_BATCH_SIZE): int
    {
        $batchSize = max(1, $batchSize);
        $reclaimed = 0;

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $count = $this->queue->reapExpired($batchSize);
            $reclaimed += $count;

            if ($count < $batchSize) {
                break;
            }
        }

        return $reclaimed;
    }
}
