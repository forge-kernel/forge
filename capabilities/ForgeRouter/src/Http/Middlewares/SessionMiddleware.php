<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Http\Middlewares;

use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Forge\Core\Session\SessionInterface;

class SessionMiddleware extends MiddlewareImpl
{
    public function __construct(
        private readonly SessionInterface $session
    ) {
    }
    public function handle(Request $request, callable $next): Response
    {
        $sessionEnabled = $_ENV['SESSION_ENABLED'] ?? true;
        if ($sessionEnabled === false || $sessionEnabled === 'false') {
            return $next($request);
        }

        $this->session->start();

        try {
            $response = $next($request);
        } finally {
            $this->session->save();
        }

        return $response;
    }
}
