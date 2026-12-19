<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Enums;

/**
 * Queue priority.
 *
 * Claims order by `priority ASC`, so the lowest value is processed first. Keep
 * this ordering monotonic: HIGH < NORMAL < LOW.
 */
enum QueuePriority: int
{
    case HIGH = 1;
    case NORMAL = 2;
    case LOW = 3;

    public static function default(): self
    {
        return self::NORMAL;
    }
}
