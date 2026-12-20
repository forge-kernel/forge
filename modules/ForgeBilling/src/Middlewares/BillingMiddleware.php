<?php

declare(strict_types=1);

namespace Modules\ForgeBilling\Middlewares;

use Modules\ForgeBilling\Services\BillingSubscriptionService;
use Capability\ForgeMultiTenant\DTO\Tenant;
use Forge\Core\DI\Container;
use Capability\ForgeRouter\Http\Middleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

final class BillingMiddleware extends Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $tenant = $request->getAttribute('tenant');

        if ($tenant instanceof Tenant) {
            $container = Container::getInstance();
            $subscriptionService = $container->get(BillingSubscriptionService::class);
            $subscriptionService->forTenant($tenant->id);
        }

        return $next($request);
    }
}
