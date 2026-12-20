<?php
declare(strict_types=1);

namespace Modules\ForgeAdminConsole\Http;

use Modules\ForgeAdminConsole\Common\UserProvider;
use Capability\ForgeAuth\Contracts\UserContextInterface;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable]
#[UseMiddleware(['web', 'auth'])]
#[Layout("ForgeComponents:wrappers/admin-default")]
final class Users
{
    use ResponseHelper;
    use ViewHelper;

    public function __construct(
        private readonly UserProvider $userProvider,
        private readonly UserContextInterface $userContext,
    ) {
    }

    #[Endpoint("/admin/users")]
    public function listUsers(): Response
    {
        $tableData = $this->userProvider->getUsersTableData();

        return $this->view(view: "admin/users/list", data: [
            'columns' => $tableData['columns'],
            'rows' => $tableData['rows'],
            'currentUser' => $this->userContext->current(),
        ]);
    }

    #[Endpoint("/admin/users/{id}")]
    public function viewUser(int $id): Response
    {
        $user = $this->userProvider->getUserDetails($id);

        if (!$user) {
            Flash::set('error', 'User not found.');
            return Redirect::to('/admin/users');
        }

        return $this->view(view: "admin/users/user-detail", data: [
            'user' => $user,
            'currentUser' => $this->userContext->current(),
        ]);
    }
}
