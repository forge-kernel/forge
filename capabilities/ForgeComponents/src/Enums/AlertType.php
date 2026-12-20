<?php
declare(strict_types=1);

namespace Capability\ForgeComponents\Enums;

enum AlertType: string
{
    case Success = 'success';
    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';
}
