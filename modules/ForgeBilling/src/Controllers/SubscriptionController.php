<?php

declare(strict_types=1);

namespace Modules\ForgeBilling\Controllers;

use Modules\ForgeBilling\Contracts\BillableResolverInterface;
use Modules\ForgeBilling\Services\BillingSubscriptionService;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/billing')]
#[UseMiddleware('web')]
final class SubscriptionController
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly BillingSubscriptionService $billingSubscriptionService,
        private readonly BillableResolverInterface $billableResolver,
    ) {
    }

    #[Endpoint('/subscription')]
    #[Layout('ForgeBilling:billing')]
    public function show(): Response
    {
        $tenantId = $this->billableResolver->resolve();
        $subscription = $tenantId ? $this->billingSubscriptionService->forTenant($tenantId)->current() : null;
        $data = [
            'title' => 'Subscription',
            'subscription' => $subscription,
        ];

        return $this->view(view: "billing/subscription", data: $data);
    }

    #[Endpoint('/subscription/cancel', 'POST')]
    public function cancel(): Response
    {
        $tenantId = $this->billableResolver->resolve();

        if (!$tenantId) {
            Flash::set('error', 'Unable to identify billing entity.');
            return Redirect::to('/billing/subscription');
        }

        $this->billingSubscriptionService->cancel($tenantId);
        Flash::set('success', 'Subscription cancelled.');
        return Redirect::to('/billing/subscription');
    }
}
