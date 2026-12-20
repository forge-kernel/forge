<?php

declare(strict_types=1);

namespace Capability\ForgeSockets\Server;

enum ConnectionState: string
{
    case HANDSHAKING = 'handshaking';
    case OPEN = 'open';
    case CLOSING = 'closing';
    case CLOSED = 'closed';
}