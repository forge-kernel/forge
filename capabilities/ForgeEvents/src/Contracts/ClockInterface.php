<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Contracts;

/**
 * Where the queue gets the time.
 *
 * `DatabaseClock` is the default: leases, delays and heartbeats belong to the
 * shared database, not to one node's clock.
 */
interface ClockInterface
{
    /**
     * Current time in epoch milliseconds.
     */
    public function nowMs(): int;
}
