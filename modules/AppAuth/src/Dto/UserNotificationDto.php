<?php

declare(strict_types=1);

namespace Modules\AppAuth\Dto;

use Capability\ForgeSqlOrm\Dto\BaseDto;

final class UserNotificationDto extends BaseDto
{
    public function __construct(
        public ?bool $email = false,
        public ?bool $mentions = false,
    ) {
        //
    }
}
