<?php

namespace Capability\ForgeDebugBar\Collectors;

interface CollectorInterface
{
    public static function collect(...$args): mixed;
}
