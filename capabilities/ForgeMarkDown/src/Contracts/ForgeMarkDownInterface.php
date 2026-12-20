<?php

declare(strict_types=1);

namespace Capability\ForgeMarkDown\Contracts;

interface ForgeMarkDownInterface
{
    public function parse(string $markdown): string;
    public function parseFile(string $path): array;
}
