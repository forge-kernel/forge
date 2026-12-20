<?php

declare(strict_types=1);

namespace Modules\ForgeWelcome\Http;

use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;

#[Routable]
#[UseMiddleware('web')]
final class Welcome
{
    use ResponseHelper;
    use ViewHelper;

    #[Endpoint("/")]
    #[Layout("ForgeWelcome:main")]
    public function home(): Response
    {
        return $this->view(view: "welcome", data: []);
    }
}
