<?php

declare(strict_types=1);

namespace Capability\ForgeMultiTenant\Tests;

use Capability\ForgeMultiTenant\DTO\Tenant;
use Capability\ForgeMultiTenant\Enums\Strategy;
use Capability\ForgeMultiTenant\Services\TenantConnectionFactory;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use Forge\Core\Contracts\Database\DatabaseConnectionInterface;
use Forge\Core\DI\Container;
use ReflectionClass;

#[Group('multi-tenant')]
final class TenantConnectionFactoryTest extends TestCase
{
    private Container $container;
    private TenantConnectionFactory $factory;

    #[BeforeEach]
    public function setup(): void
    {
        // The stub must not be bound on the shared container: it would leak
        // into every later test that resolves DatabaseConnectionInterface.
        $this->container = (new ReflectionClass(Container::class))
            ->newInstanceWithoutConstructor();
        $this->factory = new TenantConnectionFactory($this->container);
    }

    #[Test('COLUMN strategy returns central connection from container')]
    public function column_returns_central(): void
    {
        $stub = new DatabaseConnectionStub();
        $this->container->setInstance(DatabaseConnectionInterface::class, $stub);

        $tenant = new Tenant('tenant-alpha', 'example.com', null, Strategy::COLUMN);
        $connection = $this->factory->forTenant($tenant);

        $this->assertSame($stub, $connection);
    }
}

final class DatabaseConnectionStub implements DatabaseConnectionInterface
{
    public function getPdo(): \PDO { throw new \RuntimeException('Not implemented in stub'); }
    public function exec(string $statement): int|false { return 0; }
    public function prepare(string $statement): \PDOStatement { throw new \RuntimeException('Not implemented in stub'); }
    public function query(string $statement): \PDOStatement { throw new \RuntimeException('Not implemented in stub'); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollBack(): bool { return true; }
    public function getDriver(): string { return 'mysql'; }
}
