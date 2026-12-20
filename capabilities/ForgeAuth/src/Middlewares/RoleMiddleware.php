<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Middlewares;

use Forge\Core\DI\Container;
use Capability\ForgeAuth\Services\RoleService;
use Capability\ForgeAuth\Traits\HasCurrentUser;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Services\ErrorPageRenderer;

final class RoleMiddleware
{
    use HasCurrentUser;

    public function __construct(private readonly RoleService $roleService)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $this->getCurrentUser();

        if (!$user) {
            return new Response("Unauthorized", 401);
        }

        $requiredRoles = $request->getAttribute("required_roles") ?? [];
        if (empty($requiredRoles)) {
            return $next($request);
        }

        foreach ($requiredRoles as $role) {
            if ($this->roleService->userHasRole($user, $role)) {
                return $next($request);
            }
        }

        $renderer = Container::getInstance()->make(ErrorPageRenderer::class);
        $content = $renderer->render(403);

        return new Response($content, 403);
    }
}
