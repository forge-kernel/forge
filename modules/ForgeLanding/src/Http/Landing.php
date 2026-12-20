<?php
declare(strict_types=1);

namespace Modules\ForgeLanding\Http;

use Capability\ForgeAuth\Contracts\UserContextInterface;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable]
#[UseMiddleware('web')]
final class Landing
{
    use ViewHelper;

    public function __construct(
        private readonly UserContextInterface $userContext,
    ) {
    }

    #[Endpoint]
    #[Layout("ForgeComponents:public")]
    public function welcome(): Response
    {
        $user = $this->userContext->current();

        return $this->view(view: "welcome", data: [
            'currentUser' => $user,
        ]);
    }
}
