<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests\Fixtures;

use Capability\ForgeEvents\Cron\MaintenanceResult;
use Capability\ForgeEvents\Cron\MaintenanceTask;

final class FixtureMaintenanceTask extends MaintenanceTask
{
    public function execute(): MaintenanceResult
    {
        return new MaintenanceResult();
    }
}
