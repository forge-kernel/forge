<?php

declare(strict_types=1);

namespace App\Controllers;

use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Forge\Traits\SecurityHelper;

#[Routable]
#[UseMiddleware("web")]
final class DashboardController
{
    use ResponseHelper;
    use ViewHelper;
    use SecurityHelper;

    public function __construct()
    {
        //
    }

    #[Endpoint("/dashboard")]
    #[Layout("ForgeComponents:wrappers/admin-default")]
    public function welcome(): Response
    {
        $data = [
            "title" => "Welcome to Forge Framework",
        ];

        return $this->view(view: "admin/default", data: $data);
    }
}
