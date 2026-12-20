<?php
declare(strict_types=1);

namespace Modules\ForgeAdminConsole\Controllers;

use Capability\ForgeAuth\Contracts\UserContextInterface;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable]
#[UseMiddleware(['web', 'auth'])]
#[Layout("ForgeComponents:wrappers/admin-default")]
final class Profile
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private readonly UserContextInterface $userContext,
    ) {
    }

    #[Endpoint("/admin/profile")]
    public function editProfile(): Response
    {
        $user = $this->userContext->current();
        return $this->view(view: "admin/profile", data: [
            'currentUser' => $user,
        ]);
    }

    #[Endpoint("/admin/profile", "POST")]
    public function saveProfile(Request $request): Response
    {
        try {
            $this->sanitize($request->postData);
            Flash::set('success', 'Profile updated successfully.');
        } catch (\Throwable $e) {
            Flash::set('error', 'Failed to update profile: ' . $e->getMessage());
        }

        return Redirect::to('/admin/profile');
    }
}
