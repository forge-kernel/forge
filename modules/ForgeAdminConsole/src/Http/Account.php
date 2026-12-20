<?php
declare(strict_types=1);

namespace Modules\ForgeAdminConsole\Http;

use Capability\ForgeAuth\Contracts\UserContextInterface;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable(prefix: '/admin')]
#[UseMiddleware(['web', 'auth'])]
#[Layout("ForgeComponents:wrappers/admin-default")]
final class Account
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private readonly UserContextInterface $userContext,
    ) {
    }

    #[Endpoint("/account")]
    public function editAccount(): Response
    {
        $user = $this->userContext->current();
        return $this->view(view: "admin/account", data: [
            'currentUser' => $user,
        ]);
    }

    #[Endpoint("/account", "POST")]
    public function saveAccount(Request $request): Response
    {
        try {
            $this->sanitize($request->postData);
            Flash::set('success', 'Account settings updated successfully.');
        } catch (\Throwable $e) {
            Flash::set('error', 'Failed to update account: ' . $e->getMessage());
        }

        return Redirect::to('/admin/account');
    }
}
