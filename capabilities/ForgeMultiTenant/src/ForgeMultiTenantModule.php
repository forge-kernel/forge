<?php

declare(strict_types=1);

namespace Capability\ForgeMultiTenant;

use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\Module\Attributes\Requires;
use Forge\Core\ResetManager;
use Capability\ForgeMultiTenant\Services\RouteScopeFilter;
use Capability\ForgeMultiTenant\Services\TenantManager;
use Capability\ForgeMultiTenant\Services\TenantQueryRewriter;
use Capability\ForgeRouter\Contracts\RouteScopeFilterInterface;
use Forge\Core\DI\Container;
use Forge\Core\Module\Attributes\Compatibility;
use Forge\Core\Module\Attributes\ConfigDefaults;
use Forge\Core\Module\Attributes\Module;
use Forge\Core\Module\Attributes\PostInstall;
use Forge\Core\Module\Attributes\PostUninstall;
use Forge\Core\Module\Attributes\Repository;
use Forge\Core\Module\Traits\IncludesFiles;
use Forge\Core\Module\Traits\RegistersCommands;
use Forge\CLI\Traits\OutputHelper;
use Capability\ForgeRouter\ForgeRouterModule;
use Capability\ForgeRouter\Http\Middlewares\RateLimitMiddleware;
use Capability\ForgeRouter\Http\Middlewares\CircuitBreakerMiddleware;
use Capability\ForgeRouter\Http\Middlewares\ApiKeyMiddleware;

#[Module(
    name: 'ForgeMultiTenant',
    version: '0.4.12',
    description: 'A Multi Tenant Module by Forge',
    order: 2,
    author: 'Forge Team',
    license: 'MIT',
    type: 'multi-tenant',
    tags: ['multi-tenant', 'tenant', 'management', 'database', 'multi-tenant', 'multi-tenant-management']
)]
#[Compatibility(framework: '>=0.1.0', php: '>=8.3')]
#[Requires(module: "forge-database-sql")]
#[Requires(module: "forge-router")]
#[Repository(type: 'git', url: 'https://github.com/forge-kernel/kernel-module-registry')]
#[ConfigDefaults(defaults: [
    "forge_multi_tenant" => [
        'central_domain' => 'forge.localhost',
        'unknown_tenant_page' => null,
        'unknown_tenant_view' => null,
    ]
])]
#[PostInstall(command: 'db:migrate', args: ['--type=module', '--module=ForgeMultiTenant'])]
#[PostInstall(command: 'db:seed', args: ['--type=module', '--module=ForgeMultiTenant'])]
#[PostInstall(command: 'tenant:migrate', args: [''])]
#[PostInstall(command: 'tenant:seed', args: [''])]
#[PostUninstall(command: 'db:migrate:rollback', args: ['--type=module', '--module=ForgeMultiTenant', '--group=tenant'])]
#[PostUninstall(command: 'db:migrate:rollback', args: ['--type=module', '--module=ForgeMultiTenant'])]
#[PostUninstall(command: 'db:seed:rollback', args: ['--type=module', '--module=ForgeMultiTenant'])]
final class ForgeMultiTenantModule
{
    use IncludesFiles;
    use RegistersCommands;
    use OutputHelper;

    protected function includes(): array
    {
        return [
            __DIR__ . '/Support/helpers.php',
        ];
    }

    protected function commands(): array
    {
        return [
            \Capability\ForgeMultiTenant\Commands\TenantListCommand::class,
            \Capability\ForgeMultiTenant\Commands\TenantMigrateCommand::class,
            \Capability\ForgeMultiTenant\Commands\TenantSeedCommand::class,
        ];
    }

    public function register(Container $container): void
    {
        $this->setupConfigDefaults($container);

        $container->singleton(TenantManager::class, function (Container $container) {
            return new TenantManager($container->get(QueryBuilderInterface::class));
        });

        $container->singleton(TenantQueryRewriter::class, function () {
            return new TenantQueryRewriter();
        });

        $container->bind(RouteScopeFilterInterface::class, RouteScopeFilter::class);

        ResetManager::onBefore([RouteScopeFilter::class, 'reset']);

        ForgeRouterModule::registerMiddleware(\Capability\ForgeMultiTenant\Middlewares\TenantMiddleware::class, 'web', 1);
        ForgeRouterModule::registerMiddleware(\Capability\ForgeMultiTenant\Middlewares\ScopeMiddleware::class, 'web', 2);

        ForgeRouterModule::registerMiddleware(
            \Capability\ForgeMultiTenant\Middlewares\TenantAwareRateLimitMiddleware::class,
            'global',
            1,
            RateLimitMiddleware::class
        );
        ForgeRouterModule::registerMiddleware(
            \Capability\ForgeMultiTenant\Middlewares\TenantAwareCircuitBreakerMiddleware::class,
            'global',
            2,
            CircuitBreakerMiddleware::class
        );
        ForgeRouterModule::registerMiddleware(
            \Capability\ForgeMultiTenant\Middlewares\TenantAwareApiKeyMiddleware::class,
            'api',
            100,
            ApiKeyMiddleware::class
        );
    }

    private function setupConfigDefaults(Container $container): void
    {
        $config = $container->get(Config::class);
        $config->set('forge_multi_tenant.central_domain', env('FORGE_MULTI_TENANT_CENTRAL_DOMAIN', 'forge.localhost'));
        $config->set('forge_multi_tenant.unknown_tenant_page', env('FORGE_MULTI_TENANT_UNKNOWN_PAGE', null));
        $config->set('forge_multi_tenant.unknown_tenant_view', env('FORGE_MULTI_TENANT_UNKNOWN_VIEW', null));
    }
}
