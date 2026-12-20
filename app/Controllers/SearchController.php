<?php

declare(strict_types=1);

namespace App\Controllers;

use Capability\ForgeWire\Attributes\Reactive;
use Capability\ForgeWire\Attributes\Action;
use Capability\ForgeWire\Attributes\State;
use Capability\ForgeWire\Traits\WithWireResponse;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Attributes\Layout;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;

#[Routable]
#[Reactive]
#[UseMiddleware("web")]
final class SearchController
{
    use ResponseHelper;
    use ViewHelper;
    use WithWireResponse;

    #[State]
    public string $query = '';

    #[Endpoint("/search")]
    #[Layout('main')]
    public function index(Request $request): Response
    {
        define("TEST", true);

        $results = $this->search($this->query);
        $data = [
            "results" => $results,
            "query" => $this->query
        ];

        return $this->view("search/index", $data);
    }

    #[Action]
    public function search(string $query): array
    {
        if ($query === '') {
            return [];
        }

        return [
            (object) ['title' => "Result for: $query 1"],
            (object) ['title' => "Result for: $query 2"],
            (object) ['title' => "Result for: $query 3"],
        ];
    }
}
