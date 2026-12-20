<?php

declare(strict_types=1);

namespace Modules\AppAuth\Http\Web;

use Modules\AppAuth\Requeriments\PasswordRequeriments;
use Modules\AppAuth\Validations\RegisterValidation;
use Capability\ForgeAuth\Services\ForgeAuthService;
use Forge\Core\Helpers\Flash;
use Capability\ForgeRouter\Helpers\Redirect;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Forge\Core\Services\RedirectHandlerService;
use Forge\Exceptions\ValidationException;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable(prefix: '/auth')]
#[UseMiddleware('web')]
final class RegisterEndpoint
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private ForgeAuthService $forgeAuthService,
        private RedirectHandlerService $redirectHandlerService
    ) {
    }

    #[Endpoint("/register")]
    #[Layout("ForgeComponents:auth-split")]
    public function register(): Response
    {
        return $this->view(view: "register");
    }

    #[Endpoint("/register", "POST")]
    public function createUser(Request $request): Response
    {
        try {
            RegisterValidation::validate($request->postData);
            PasswordRequeriments::validate($request->postData['password']);
            $registerData = $this->sanitize($request->postData);

            $this->forgeAuthService->register($registerData);
            Flash::set("success", "Registration successful. Please login.");
            return Redirect::to($this->redirectHandlerService->getRedirect('/auth/login'));
        } catch (ValidationException $e) {
            Flash::set("error", $e->getMessage());
            return Redirect::to('/auth/register');
        } catch (\Exception $e) {
            Flash::set("error", $e->getMessage());
            return Redirect::to('/auth/register');
        }
    }
}
