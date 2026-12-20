<?php

declare(strict_types=1);

namespace Capability\ForgeNotification\Traits;

use Forge\Core\DI\Container;
use Capability\ForgeNotification\Enums\NotificationChannel;
use Capability\ForgeNotification\Payload\EmailPayload;
use Capability\ForgeNotification\Payload\PushPayload;
use Capability\ForgeNotification\Payload\SmsPayload;
use Capability\ForgeNotification\Services\ForgeNotificationService;

trait SendsNotifications
{
    protected function sendNotification(NotificationChannel $channel, EmailPayload|SmsPayload|PushPayload $payload): void
    {
        try {
            Container::getInstance()
                ->get(ForgeNotificationService::class)
                ->send($channel, $payload);
        } catch (\Throwable $e) {
            if (function_exists('collect_exception')) {
                collect_exception($e);
            }
        }
    }
}
