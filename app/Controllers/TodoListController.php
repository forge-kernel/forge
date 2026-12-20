<?php

declare(strict_types=1);

namespace App\Controllers;

use Capability\ForgeWire\Attributes\Action;
use Capability\ForgeWire\Attributes\Reactive;
use Capability\ForgeWire\Attributes\State;
use Capability\ForgeWire\Attributes\Validate;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeView\Traits\ViewHelper;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Attributes\Layout;

#[Routable]
#[Reactive]
#[UseMiddleware("web")]
final class TodoListController
{
    use ResponseHelper;
    use ViewHelper;

    #[State(shared: true)]
    public int $counter = 0;

    #[Action]
    public function increment(): void
    {
        $this->counter++;
    }

    #[Action]
    public function decrement(): void
    {
        $this->counter--;
    }

    #[State]
    public array $todos = [
        ['id' => 1, 'text' => 'Learn Forge Framework', 'done' => true],
        ['id' => 2, 'text' => 'Master ForgeWire', 'done' => false],
    ];

    #[State]
    #[Validate('required|min:3|max:6')]
    public string $newTask = '';

    #[Endpoint("/examples/todo")]
    #[Layout('main')]
    public function index(Request $request): Response
    {
        return $this->view("examples/todo", [
            'todos' => $this->todos,
            'newTask' => $this->newTask,
            'counter' => $this->counter,
        ]);
    }

    #[Action(submit: true)]
    public function addTodo(): void
    {
        if (trim($this->newTask) === '')
            return;

        $this->todos[] = [
            'id' => time(),
            'text' => $this->newTask,
            'done' => false
        ];

        $this->newTask = '';
    }

    #[Action]
    public function toggleTodo(int $id): void
    {
        foreach ($this->todos as &$todo) {
            if ($todo['id'] === $id) {
                $todo['done'] = !$todo['done'];
                break;
            }
        }
    }

    #[Action]
    public function removeTodo(int $id): void
    {
        $this->todos = array_filter($this->todos, fn($t) => $t['id'] !== $id);
    }
}
