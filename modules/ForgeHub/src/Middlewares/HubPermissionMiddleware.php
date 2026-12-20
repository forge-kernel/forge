<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Middlewares;

use Capability\ForgeAuth\Contracts\UserContextInterface;
use Capability\ForgeAuth\Services\PermissionService;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Middleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

final class HubPermissionMiddleware extends Middleware
{
    public function __construct(
        private readonly UserContextInterface $userContext,
        private readonly ?PermissionService $permissionService = null
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $requiredPermissions = $request->getAttribute('required_permissions', []);

        if (empty($requiredPermissions)) {
            return $next($request);
        }
        if ($this->permissionService === null) {
            Flash::set('error', 'Permission system is not available');
            return Redirect::to('/hub');
        }

        $user = $this->userContext->current();

        if ($user === null) {
            Flash::set('error', 'Authentication required');
            return Redirect::to('/auth/login');
        }

        if (!$this->permissionService->hasAnyPermission($user, $requiredPermissions)) {
            Flash::set('error', 'You do not have permission to access this resource');
            return Redirect::to('/');
        }

        return $next($request);
    }
}
