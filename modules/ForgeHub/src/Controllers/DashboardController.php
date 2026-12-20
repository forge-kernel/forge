<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Controllers;

use Capability\ForgeAuth\Enums\Permission;
use Capability\ForgeAuth\Enums\Role;
use Modules\ForgeHub\Services\HubItemRegistry;
use Modules\ForgeHub\Services\LogService;
use Modules\ForgeHub\Services\CacheService;
use Forge\Core\DI\Container;
use Forge\Core\Helpers\Version;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Attributes\RequiresRole;
use Capability\ForgeRouter\Http\Response;
use Forge\Core\Module\ModuleLoader\Loader;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/hub')]
#[UseMiddleware(['web', 'auth', 'role', 'hub-permissions'])]
#[RequiresRole(Role::ADMIN->value)]

final class DashboardController
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly HubItemRegistry $registry,
        private readonly Loader $loader,
        private readonly LogService $logService,
        private readonly Container $container
    ) {
    }

    #[Endpoint(permissions: [Permission::HUB_PERMISSIONS->value])]
    #[Layout('ForgeHub:hub')]
    public function index(): Response
    {
        $modules = $this->loader->getSortedModuleRegistry();
        $hubItems = $this->registry->getHubItems();
        $logFiles = $this->logService->getLogFiles();

        $cacheStats = null;
        if ($this->container->has(CacheService::class)) {
            try {
                $cacheService = $this->container->get(CacheService::class);
                $cacheStats = $cacheService->getStats();
            } catch (\Throwable) {
            }
        }

        $queueStats = null;
        if ($this->container->has(\Capability\ForgeEvents\Services\QueueHubService::class)) {
            try {
                $queueService = $this->container->get(\Capability\ForgeEvents\Services\QueueHubService::class);
                $queueStats = $queueService->getStats();
            } catch (\Throwable) {
            }
        }

        $data = [
            'title' => 'Dashboard',
            'phpVersion' => phpversion(),
            'kernelVersion' => Version::version(),
            'moduleCount' => count($modules),
            'hubItemCount' => count($hubItems),
            'logFileCount' => count($logFiles),
            'cacheStats' => $cacheStats,
            'queueStats' => $queueStats,
            'hubItems' => $hubItems,
        ];

        return $this->view(view: "dashboard", data: $data);
    }
}
