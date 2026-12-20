<?php

declare(strict_types=1);

namespace Modules\ForgeHub\Controllers;

use Capability\ForgeAuth\Enums\Role;
use Modules\AppAuth\Models\Profile;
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

final class ProfileController
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private readonly UserContext $userContext
    ) {
    }

    #[Endpoint("/profile")]
    #[Layout("ForgeHub:hub")]
    public function index(): Response
    {
        $user = $this->userContext->current();
        if ($user === null) {
            Flash::set('error', 'You must be logged in to view your profile.');
            return Redirect::to('/auth/login');
        }

        $profile = $user->relation('profile')->first();

        $data = [
            'title' => 'Profile',
            'user' => $user,
            'profile' => $profile,
        ];

        return $this->view(view: "profile", data: $data);
    }

    #[Endpoint("/profile", "POST")]
    public function update(Request $request): Response
    {
        $user = $this->userContext->current();
        if ($user === null) {
            Flash::set('error', 'You must be logged in to update your profile.');
            return Redirect::to('/auth/login');
        }

        $data = $this->sanitize($request->postData);

        try {
            if (isset($data['identifier'])) {
                $user->identifier = $data['identifier'];
            }

            if (isset($data['email'])) {
                $user->email = $data['email'];
            }

            $user->save();

            $profile = $user->relation('profile')->first();
            if ($profile === null) {
                $profile = new Profile();
                $profile->user_id = $user->id;
                $profile->first_name = $data['first_name'] ?? '';
            }

            if (isset($data['first_name'])) {
                $profile->first_name = $data['first_name'];
            }

            if (isset($data['last_name'])) {
                $profile->last_name = $data['last_name'] ?? null;
            }

            if (isset($data['phone'])) {
                $profile->phone = $data['phone'] ?? null;
            }

            $profile->save();

            Flash::set('success', 'Profile updated successfully.');
        } catch (\Throwable $e) {
            Flash::set('error', 'Failed to update profile: ' . $e->getMessage());
        }

        return Redirect::to('/hub/profile');
    }
}
