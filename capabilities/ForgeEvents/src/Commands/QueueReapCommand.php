<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Commands;

use Capability\ForgeEvents\Services\EventDispatcher;
use Capability\ForgeEvents\Services\QueueReaper;
use Forge\CLI\Attributes\Arg;
use Forge\CLI\Attributes\Cli;
use Forge\CLI\Command;

#[Cli(
    command: 'queue:reap',
    description: 'Return jobs with an expired lease to the queue',
    usage: 'queue:reap [--limit=100]',
    examples: [
        'queue:reap',
        'queue:reap --limit=500',
    ]
)]
final class QueueReapCommand extends Command
{
    #[Arg(
        name: 'limit',
        description: 'Rows per batch',
        default: 100,
        required: false
    )]
    private int|string $limit = 100;

    public function __construct(private readonly EventDispatcher $dispatcher)
    {
    }

    public function execute(array $args): int
    {
        $reaper = new QueueReaper($this->dispatcher->queue());
        $reclaimed = $reaper->sweep(max(1, (int) $this->limit));

        $this->info("Reclaimed {$reclaimed} expired job lease(s).");

        return 0;
    }
}
