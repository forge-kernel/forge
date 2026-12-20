<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Http\Middlewares;

use Forge\Core\Config\Config;
use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Traits\ResponseHelper;

class IpWhiteListMiddleware extends MiddlewareImpl
{
    use ResponseHelper;

    public function __construct(private readonly Config $config)
    {
    }
    public function handle(Request $request, callable $next): Response
    {
        $allowedIps = $this->config->get('forge_router.ip_whitelist');

        if (!empty($allowedIps)) {
            $clientIp = $request->getClientIp();
            if (!in_array($clientIp, $allowedIps, true)) {
                return $this->createErrorResponse($request, 'Forbidden', 403);
            }
        }

        return $next($request);
    }
}
