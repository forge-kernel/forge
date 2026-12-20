<?php

declare(strict_types=1);

namespace Capability\ForgeLogger\Drivers;

use Capability\ForgeLogger\Contracts\LogDriverInterface;

final class NullDriver implements LogDriverInterface
{
    public function write(string $message): void
    {
    }
}
