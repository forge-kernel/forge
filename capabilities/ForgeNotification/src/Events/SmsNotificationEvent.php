<?php

declare(strict_types=1);

namespace Capability\ForgeNotification\Events;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeNotification\Dto\SmsNotificationDto;

/**
 * Event for queued SMS notifications.
 * Dispatched when an SMS notification should be sent asynchronously.
 */
#[Event(queue: 'notifications', maxRetries: 3, delay: '0s', priority: QueuePriority::NORMAL)]
final readonly class SmsNotificationEvent
{
    public function __construct(
        public SmsNotificationDto $notification,
        public ?string $provider = null,
    ) {}
}
