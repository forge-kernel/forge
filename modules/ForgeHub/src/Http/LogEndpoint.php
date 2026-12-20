<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Http;

use Capability\ForgeAuth\Enums\Role;
use Modules\ForgeHub\Services\LogService;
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

final class LogEndpoint
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(private LogService $logService)
    {
    }

    #[Endpoint("/logs")]
    #[Layout("ForgeHub:hub")]
    public function index(Request $request): Response
    {
        $selectedFile = $request->query('file');
        $entries = [];
        $error = null;
        $stats = null;
        $modules = [];

        $filters = [
            'search' => $request->query('search'),
            'date' => $request->query('date'),
            'level' => $request->query('level'),
            'module' => $request->query('module'),
            'fingerprint' => $request->query('fingerprint'),
        ];

        if ($selectedFile) {
            try {
                foreach ($this->logService->getLogEntries(
                    $selectedFile,
                    $filters['search'],
                    $filters['date'],
                    $filters['level'],
                    $filters['module'],
                    $filters['fingerprint'],
                ) as $entry) {
                    $entries[] = $entry;
                }

                $stats = $this->logService->getStats($selectedFile);
                $modules = $this->logService->getModules($selectedFile);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $data = [
            'files' => $this->logService->getLogFiles(),
            'entries' => $entries,
            'error' => $error,
            'selectedFile' => $selectedFile,
            'stats' => $stats,
            'modules' => $modules,
            'filters' => $filters,
        ];

        return $this->view(view: "logs/home", data: $data);
    }
}
