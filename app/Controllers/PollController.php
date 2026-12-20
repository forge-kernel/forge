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
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;

#[UseMiddleware("web")]
#[Reactive]
final class PollController
{
    use ResponseHelper;
    use ViewHelper;

    #[State]
    public array $votes = [
        'PHP' => 5,
        'JS' => 3,
        'Python' => 2
    ];

    #[State]
    public bool $hasVoted = false;

    #[Endpoint("/examples/poll")]
    #[Layout('main')]
    public function index(): Response
    {
        return $this->view("examples/poll", [
            'votes' => $this->votes,
            'hasVoted' => $this->hasVoted,
            'total' => array_sum($this->votes)
        ]);
    }

    #[Action]
    public function vote(string $lang): void
    {
        if ($this->hasVoted)
            return;

        if (isset($this->votes[$lang])) {
            $this->votes[$lang]++;
            $this->hasVoted = true;
        }
    }
}
