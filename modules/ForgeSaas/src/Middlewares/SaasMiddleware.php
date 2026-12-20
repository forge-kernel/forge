<?php

declare(strict_types=1);

namespace Modules\ForgeSaas\Middlewares;

use Modules\ForgeSaas\Contracts\SubscriptionManagerInterface;
use Capability\ForgeMultiTenant\DTO\Tenant;
use Forge\Core\DI\Container;
use Capability\ForgeRouter\Http\Middleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

final class SaasMiddleware extends Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $tenant = $request->getAttribute('tenant');

        if ($tenant instanceof Tenant) {
            $container = Container::getInstance();
            $manager = $container->get(SubscriptionManagerInterface::class);
            $manager->forTenant($tenant);
        }

        return $next($request);
    }
}
