<?php

declare(strict_types=1);

namespace Modules\ForgeBilling\Controllers;

use Modules\ForgeBilling\Contracts\BillableResolverInterface;
use Modules\ForgeBilling\Services\InvoiceService;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable(prefix: '/billing')]
#[UseMiddleware('web')]
final class InvoiceController
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly BillableResolverInterface $billableResolver,
    ) {
    }

    #[Endpoint('/invoices')]
    #[Layout('ForgeBilling:billing')]
    public function index(): Response
    {
        $tenantId = $this->billableResolver->resolve();
        $invoices = $tenantId ? $this->invoiceService->getForTenant($tenantId) : [];

        $data = [
            'title' => 'Invoices',
            'invoices' => $invoices,
        ];

        return $this->view(view: "billing/invoices", data: $data);
    }

    #[Endpoint('/invoices/{id}')]
    #[Layout('ForgeBilling:billing')]
    public function show(string $id): Response
    {
        $invoice = $this->invoiceService->getById($id);
        $items = $invoice ? $this->invoiceService->getItems($id) : [];

        $data = [
            'title' => $invoice ? 'Invoice ' . $invoice->number : 'Invoice Not Found',
            'invoice' => $invoice,
            'items' => $items,
        ];

        return $this->view(view: "billing/invoice-detail", data: $data);
    }
}
