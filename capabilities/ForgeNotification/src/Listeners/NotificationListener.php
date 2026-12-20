<?php

declare(strict_types=1);

namespace Capability\ForgeNotification\Listeners;

use Forge\Core\DI\Attributes\Injectable;
use Capability\ForgeEvents\Attributes\EventListener;
use Capability\ForgeNotification\Channels\EmailChannel;
use Capability\ForgeNotification\Channels\PushChannel;
use Capability\ForgeNotification\Channels\SmsChannel;
use Capability\ForgeNotification\Events\EmailNotificationEvent;
use Capability\ForgeNotification\Events\PushNotificationEvent;
use Capability\ForgeNotification\Events\SmsNotificationEvent;
use Capability\ForgeNotification\Services\ChannelManager;

/**
 * Event listener for notification events.
 * Handles queued notifications and routes them to appropriate channels.
 */
#[Injectable]
final class NotificationListener
{
    public function __construct(
        private readonly ChannelManager $channelManager
    ) {
    }

    /**
     * Handle email notification event.
     *
     * @param EmailNotificationEvent $event
     * @return void
     */
    #[EventListener(EmailNotificationEvent::class)]
    public function handleEmailNotification(EmailNotificationEvent $event): void
    {
        $channel = $this->channelManager->email();
        $channel->send($event->notification, $event->provider);
    }

    /**
     * Handle SMS notification event.
     *
     * @param SmsNotificationEvent $event
     * @return void
     */
    #[EventListener(SmsNotificationEvent::class)]
    public function handleSmsNotification(SmsNotificationEvent $event): void
    {
        $channel = $this->channelManager->sms();
        $channel->send($event->notification, $event->provider);
    }

    /**
     * Handle push notification event.
     *
     * @param PushNotificationEvent $event
     * @return void
     */
    #[EventListener(PushNotificationEvent::class)]
    public function handlePushNotification(PushNotificationEvent $event): void
    {
        $channel = $this->channelManager->push();
        $channel->send($event->notification, $event->provider);
    }
}
