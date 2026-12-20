<?php

declare(strict_types=1);

namespace Modules\AppAuth\Http\Web;

use Modules\AppAuth\Validations\LoginValidation;
use Capability\ForgeAuth\Exceptions\LoginException;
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
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable(prefix: '/auth')]
#[UseMiddleware('web')]
final class LoginEndpoint
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct(
        private readonly ForgeAuthService $forgeAuthService,
        private readonly RedirectHandlerService $redirectHandler
    ) {
    }

    #[Endpoint("/login")]
    #[Layout("ForgeComponents:auth-split")]
    public function index(): Response
    {
        return $this->view(view: "login");
    }

    #[Endpoint("/login", "POST")]
    public function login(Request $request): Response
    {
        try {
            LoginValidation::validate($request->postData);
            $loginCredentials = $this->sanitize($request->postData);

            $this->forgeAuthService->login($loginCredentials);
            return Redirect::to($this->redirectHandler->getRedirect('/'));
        } catch (LoginException $e) {
            Flash::set("error", $e->getMessage());
            return Redirect::to('/auth/login');
        }
    }

    #[Endpoint('/logout', 'POST')]
    public function logout(): Response
    {
        $this->forgeAuthService->logout();
        return Redirect::to('/');
    }
}
