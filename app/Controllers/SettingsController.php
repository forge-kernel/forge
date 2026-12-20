<?php

declare(strict_types=1);

namespace App\Controllers;

use Capability\ForgeWire\Attributes\Action;
use Capability\ForgeWire\Attributes\Reactive;
use Capability\ForgeWire\Attributes\State;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Http\Response;

#[Routable]
#[UseMiddleware("web")]
#[Reactive]
final class SettingsController
{
    use ResponseHelper;
    use ViewHelper;

    #[State]
    public string $username = 'admin';

    #[State]
    public string $email = 'admin@example.com';

    #[State]
    public string $bio = 'A developer using Forge.';

    #[State]
    public bool $marketing = true;

    #[State]
    public string $message = '';

    #[Endpoint("/examples/settings")]
    #[Layout('main')]
    public function index(): Response
    {
        return $this->view("examples/settings", [
            'username' => $this->username,
            'email' => $this->email,
            'bio' => $this->bio,
            'marketing' => $this->marketing,
            'message' => $this->message
        ]);
    }

    #[Action]
    public function save(): void
    {
        if (strlen($this->username) < 3) {
            $this->message = 'Error: Username must be at least 3 characters.';
            return;
        }

        $this->message = 'Settings saved successfully at ' . date('H:i:s');
    }

    #[Action]
    public function reset(): void
    {
        $this->username = 'admin';
        $this->email = 'admin@example.com';
        $this->bio = 'A developer using Forge.';
        $this->marketing = true;
        $this->message = 'Settings reset.';
    }
}
