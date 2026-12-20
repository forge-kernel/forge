<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Exceptions;

use Forge\Exceptions\BaseException;

final class JwtRefreshTokenInvalidException extends BaseException
{
    public function __construct(string $message = "Unauthorized: Invalid refresh token")
    {
        parent::__construct($message);
    }
}

