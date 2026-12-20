<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Enums;

enum Role: string
{
    case ADMIN = 'ADMIN';
    case USER = 'USER';
}
