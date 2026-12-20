<?php
declare(strict_types=1);

namespace Modules\ForgeAppAuth\Middlewares;

use Modules\ForgeAppAuth\Services\UserContext;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Forge\Core\Services\RedirectHandlerService;

final class AuthMiddleware extends MiddlewareImpl
{
    public function __construct(
        private readonly UserContext $userContext,
        private readonly RedirectHandlerService $redirectHandler,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$this->userContext->current()) {
            $intendedUrl = $request->serverParams["REQUEST_URI"] ?? "/";
            $this->redirectHandler->setIntendedUrl($intendedUrl);

            return Redirect::to("/auth/login", 401);
        }

        return $next($request);
    }
}
