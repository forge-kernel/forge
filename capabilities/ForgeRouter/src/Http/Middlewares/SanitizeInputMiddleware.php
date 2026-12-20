<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Http\Middlewares;

use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Security\InputSanitizer;

class SanitizeInputMiddleware extends MiddlewareImpl
{
    public function handle(Request $request, callable $next): Response
    {
        InputSanitizer::sanitizeRequest();
        return $next($request);
    }
}
