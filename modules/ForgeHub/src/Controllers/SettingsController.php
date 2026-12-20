<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Controllers;

use Capability\ForgeAuth\Enums\Role;
use Modules\AppAuth\Services\UserContext;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Attributes\RequiresRole;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable(prefix: '/hub')]
#[UseMiddleware(['web', 'auth', 'role', 'hub-permissions'])]
#[RequiresRole(Role::ADMIN->value)]

final class SettingsController
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private readonly UserContext $userContext
    ) {
    }

    #[Endpoint("/settings")]
    #[Layout("ForgeHub:hub")]
    public function index(): Response
    {
        $user = $this->userContext->current();
        if ($user === null) {
            Flash::set('error', 'You must be logged in to view settings.');
            return Redirect::to('/auth/login');
        }

        $data = [
            'title' => 'Settings',
            'user' => $user,
        ];

        return $this->view(view: "settings", data: $data);
    }

    #[Endpoint("/settings/password", "POST")]
    public function updatePassword(Request $request): Response
    {
        $user = $this->userContext->current();
        if ($user === null) {
            Flash::set('error', 'You must be logged in to update your password.');
            return Redirect::to('/auth/login');
        }

        $data = $this->sanitize($request->postData);

        if (empty($data['current_password']) || empty($data['new_password']) || empty($data['confirm_password'])) {
            Flash::set('error', 'All password fields are required.');
            return Redirect::to('/hub/settings');
        }

        if (!password_verify($data['current_password'], $user->password)) {
            Flash::set('error', 'Current password is incorrect.');
            return Redirect::to('/hub/settings');
        }

        if ($data['new_password'] !== $data['confirm_password']) {
            Flash::set('error', 'New password and confirmation do not match.');
            return Redirect::to('/hub/settings');
        }

        if (strlen($data['new_password']) < 6) {
            Flash::set('error', 'New password must be at least 6 characters.');
            return Redirect::to('/hub/settings');
        }

        try {
            $user->password = password_hash($data['new_password'], PASSWORD_BCRYPT);
            $user->save();

            Flash::set('success', 'Password updated successfully.');
        } catch (\Throwable $e) {
            Flash::set('error', 'Failed to update password: ' . $e->getMessage());
        }

        return Redirect::to('/hub/settings');
    }
}
