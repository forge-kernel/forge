<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Traits;

use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Exceptions\AuthorizationException;

trait AuthorizeRequests
{
    protected function authorize(Request $request, array $required): void
    {
        $userPermissions = $request->getAttribute('api_key_permissions') ?? [];

        if (count(array_diff($required, $userPermissions)) > 0) {
            throw new AuthorizationException();
        }
    }
}
