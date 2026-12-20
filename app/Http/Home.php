<?php

declare(strict_types=1);

namespace App\Http;

use Capability\ForgeHtmx\Traits\HtmxResponseHelper;
use Capability\ForgeLanguage\Definitions\LanguageSwitcherDefinition;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeView\Traits\ViewHelper;

#[UseMiddleware('web')]
final class Home
{
    use ViewHelper;
    use HtmxResponseHelper;

    #[Endpoint('/')]
    #[Layout('main')]
    public function home(): Response
    {
        debug_log('message from home', 'info');

        return $this->view(view: 'home/index', data: [
            'title' => 'Welcome to Forge Kernel',
        ]);
    }

    #[Endpoint(path: '/languages', method: 'POST')]
    public function languages(): Response
    {
        return $this->htmxFragment(component(name: 'ForgeLanguage:language-switcher', props: [
            'definition' => new LanguageSwitcherDefinition(showFlags: true, showLabels: true, showCodes: false),
        ]));
    }
}
