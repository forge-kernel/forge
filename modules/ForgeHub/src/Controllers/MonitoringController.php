<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Controllers;

use Capability\ForgeAuth\Enums\Role;
use Modules\ForgeHub\Services\MonitoringService;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Attributes\RequiresRole;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/hub')]
#[UseMiddleware(['web', 'auth', 'role', 'hub-permissions'])]
#[RequiresRole(Role::ADMIN->value)]

final class MonitoringController
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly MonitoringService $monitoringService
    ) {
    }

    #[Endpoint("/monitoring")]
    #[Layout("ForgeHub:hub")]
    public function index(Request $request): Response
    {
        $metrics = $this->monitoringService->getAllMetrics();

        $data = [
            'title' => 'Monitoring',
            'metrics' => $metrics,
        ];

        return $this->view(view: "monitoring", data: $data);
    }

    #[Endpoint("/monitoring/refresh", "POST")]
    public function refresh(Request $request): Response
    {
        $metrics = $this->monitoringService->getAllMetrics();

        return $this->jsonResponse([
            'success' => true,
            'metrics' => $metrics,
        ]);
    }
}
