<?php

declare(strict_types=1);

namespace Capability\ForgeHtmx\Traits;

use Forge\Core\DI\Container;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeView\View;

trait HtmxViewHelper
{
    protected function htmxView(string $view, array $data = [], ?string $partial = null): Response
    {
        if ($this->isHtmxRequest()) {
            View::suppressLayout(true);
            return $this->view($partial ?? $view, $data);
        }

        return $this->view($view, $data);
    }

    private function isHtmxRequest(): bool
    {
        $container = Container::getInstance();

        if (!$container->has(Request::class)) {
            return false;
        }

        return $container->get(Request::class)->hasHeader('HX-Request');
    }
}
