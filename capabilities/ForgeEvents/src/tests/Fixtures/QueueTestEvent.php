<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests\Fixtures;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Enums\QueuePriority;

#[Event(priority: QueuePriority::NORMAL)]
final class QueueTestEvent
{
    public function __construct(public string $label = 'fixture')
    {
    }
}
