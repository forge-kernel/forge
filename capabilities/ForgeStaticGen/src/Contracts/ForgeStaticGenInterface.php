<?php

namespace Capability\ForgeStaticGen\Contracts;

interface ForgeStaticGenInterface
{
    public function build(string $contentDir): void;
}
