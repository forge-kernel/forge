<?php

namespace Capability\ForgeNotification\Contracts;

interface NotificationDriverInterface
{
    public function send(array $data): bool;
}
