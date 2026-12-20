<?php
declare(strict_types=1);

namespace Capability\ForgeRouter\Http;

use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Exceptions\InvalidMiddlewareResponse;

abstract class Middleware
{
    /**
     * @param Request $request
     * @param callable $next
     *
     * @return Response
     * @throws InvalidMiddlewareResponse
     */
    abstract public function handle(Request $request, callable $next): Response;
}
