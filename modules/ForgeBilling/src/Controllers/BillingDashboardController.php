<?php

declare(strict_types=1);

namespace Modules\ForgeBilling\Controllers;

use Modules\ForgeBilling\Contracts\BillableResolverInterface;
use Modules\ForgeBilling\Services\BillingPortalService;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/billing')]
#[UseMiddleware('web')]
final class BillingDashboardController
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly BillingPortalService $billingPortalService,
        private readonly BillableResolverInterface $billableResolver,
    ) {
    }

    #[Endpoint]
    #[Layout('ForgeBilling:billing')]
    public function index(): Response
    {
        $tenantId = $this->billableResolver->resolve();
        $data = [];
        if (!$tenantId) {
            $data = [
                'title' => 'Billing Overview',
                'subscription' => null,
                'latestInvoice' => null,
                'invoices' => [],
                'plans' => [],
                'isActive' => false,
                'onTrial' => false,
            ];
            return $this->view(view: "billing/dashboard", data: $data);
        }

        $dataOverview = $this->billingPortalService->overview($tenantId);

        $data = [
            'title' => 'Billing Overview',
            'data' => $dataOverview,
        ];
        return $this->view(view: "billing/dashboard", data: $data);
    }
}
