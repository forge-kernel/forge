<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Contracts\ClockInterface;

/**
 * This machine's clock. Only used to measure the offset against the database
 * clock, and as a fallback when the database cannot be asked.
 */
final class SystemClock implements ClockInterface
{
    public function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
