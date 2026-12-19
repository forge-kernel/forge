<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\Column;
use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Attributes\Index;
use Capability\ForgeDatabaseSQL\DB\Attributes\Table;
use Capability\ForgeDatabaseSQL\DB\Attributes\Timestamps;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

#[GroupMigration('central')]
#[Table(name: 'payment_methods')]
#[Index(columns: ['tenant_id'], name: 'idx_payment_methods_tenant_id')]
#[Timestamps]
class CreatePaymentMethodsTable extends Migration
{
    #[Column(name: 'id', type: ColumnType::STRING, primaryKey: true, length: 36)]
    public readonly string $id;

    #[Column(name: 'tenant_id', type: ColumnType::STRING, nullable: false, length: 36)]
    public readonly string $tenantId;

    #[Column(name: 'provider_name', type: ColumnType::STRING, nullable: false, length: 50)]
    public readonly string $providerName;

    #[Column(name: 'token', type: ColumnType::STRING, nullable: false, length: 255)]
    public readonly string $token;

    #[Column(name: 'type', type: ColumnType::STRING, nullable: false, length: 20)]
    public readonly string $type;

    #[Column(name: 'last_four', type: ColumnType::STRING, nullable: true, length: 4)]
    public readonly ?string $lastFour;

    #[Column(name: 'is_default', type: ColumnType::BOOLEAN, default: false)]
    public readonly bool $isDefault;
}
