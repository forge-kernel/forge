<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Http;

use Capability\ForgeDebugBar\Services\DebugBarHubService;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/hub')]
#[UseMiddleware(['web', 'auth'])]
final class Debugbar
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly DebugBarHubService $hubService
    ) {
    }

    #[Endpoint(path: "/debugbar")]
    #[Layout("ForgeHub:hub")]
    public function index(Request $request): Response
    {
        $latestData = $this->hubService->getLatestData();
        $formattedData = $this->hubService->formatDataForDisplay($latestData);

        $data = [
            'title' => 'Debug Bar',
            'debugData' => $formattedData,
            'hasData' => $latestData !== null,
        ];

        return $this->view(view: "debugbar", data: $data);
    }
}
