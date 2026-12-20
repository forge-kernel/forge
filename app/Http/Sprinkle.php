<?php

declare(strict_types=1);

namespace App\Http;

use Capability\ForgeHtmx\Traits\HtmxResponseHelper;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeView\Traits\ViewHelper;

#[UseMiddleware("web")]

final class Sprinkle
{
    use ViewHelper;
    use HtmxResponseHelper;

    #[Endpoint("/sprinkle")]
    #[Layout("root")]
    public function sprinkle(): Response
    {
        return $this->view(view: 'sprinkle/index');
    }
    #[Endpoint("/sprinkle/raw")]
    #[Layout("root")]
    public function raw(): Response
    {
        return $this->view(view: 'sprinkle/raw');
    }
}
