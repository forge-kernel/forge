<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Contracts;

interface AuthUserInterface
{
    public function getId(): int|string;

    public function getIdentifier(): string;

    public function getEmail(): string;
}
