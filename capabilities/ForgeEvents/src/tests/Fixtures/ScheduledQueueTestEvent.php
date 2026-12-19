<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests\Fixtures;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Attributes\Schedule;
use Capability\ForgeEvents\Enums\QueuePriority;

#[Event(queue: 'cron', priority: QueuePriority::NORMAL)]
#[Schedule(every: '1h', task: FixtureMaintenanceTask::class)]
final class ScheduledQueueTestEvent
{
    public function __construct(public string $label = 'scheduled_queue_test_fixture')
    {
    }
}
