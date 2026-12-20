<?php

declare(strict_types=1);

namespace App\Controllers;

use Capability\ForgeWire\Attributes\Action;
use Capability\ForgeWire\Attributes\Reactive;
use Capability\ForgeWire\Traits\WithWireResponse;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

#[Routable]
#[UseMiddleware("web")]
#[Reactive]
final class ForgeWireBrowserActionsController
{
    use ResponseHelper;
    use ViewHelper;
    use WithWireResponse;

    #[Endpoint("/forge-wire-browser-actions")]
    #[Action]
    public function index(Request $request): Response|string
    {
        return $this->view("examples/browser-actions", []);
    }

    #[Action]
    public function testRedirect(): void
    {
        $this->redirect('/forge-wire-examples');
    }

    #[Action]
    public function testFlashSuccess(): void
    {
        $this->flash('success', 'This is a success message!');
    }

    #[Action]
    public function testFlashError(): void
    {
        $this->flash('error', 'This is an error message!');
    }

    #[Action]
    public function testFlashInfo(): void
    {
        $this->flash('info', 'This is an info message!');
    }

    #[Action]
    public function testFlashWarning(): void
    {
        $this->flash('warning', 'This is a warning message!');
    }

    #[Action]
    public function openModal(string $modalId, string $title = '', string $message = ''): void
    {
        modal($modalId, $title, $message);
    }

    #[Action]
    public function closeModal(?string $id = null): void
    {
        close_modal($id);
    }

    #[Action]
    public function showNotification(string $type = 'success', string $message = 'Notification triggered!'): void
    {
        notification($message, $type);
    }

    #[Action]
    public function triggerAnimation(string $selector = '.card', string $animation = 'fadeIn'): void
    {
        $this->dispatch('animateElement', [
            'selector' => $selector,
            'animation' => $animation,
        ]);
    }

    #[Action]
    public function combinedAction(): void
    {
        $this->flash('success', 'Action completed successfully!');
        $this->dispatch('closeModal');
        $this->redirect('/forge-wire-examples', 2);
    }
}
