<?php
declare(strict_types=1);

namespace Capability\ForgeMultiTenant\Migration;

use Capability\ForgeMultiTenant\Enums\Strategy;

final class TenantSchema
{
    public static function addTenantColumn(array &$columns): void
    {
        if (!class_exists(\Capability\ForgeMultiTenant\ForgeMultiTenantModule::class)) {
            return;
        }
        $tenant = tenant();
        if ($tenant !== null && Strategy::COLUMN === $tenant->strategy) {
            $columns['tenant_id'] = 'CHAR(36) NOT NULL';
        }
    }
}