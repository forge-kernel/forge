<?php

declare(strict_types=1);

namespace Modules\AppAuth\Middlewares;

use Modules\AppAuth\Services\UserContext;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Middleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Forge\Core\Services\RedirectHandlerService;

final class AuthMiddleware extends Middleware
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
