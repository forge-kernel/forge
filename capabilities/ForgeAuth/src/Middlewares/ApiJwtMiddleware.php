<?php

declare(strict_types=1);

namespace Capability\ForgeAuth\Middlewares;

use Capability\ForgeAuth\Exceptions\JwtTokenExpiredException;
use Capability\ForgeAuth\Exceptions\JwtTokenInvalidException;
use Capability\ForgeAuth\Exceptions\JwtTokenMissingException;
use Capability\ForgeAuth\Contracts\UserContextInterface;
use Capability\ForgeAuth\Services\TokenManagerService;
use Capability\ForgeRouter\Http\ApiResponse;
use Capability\ForgeRouter\Http\Middleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

final class ApiJwtMiddleware extends Middleware
{
    public function __construct(
        private readonly TokenManagerService $tokenManagerService,
        private readonly UserContextInterface $userContext
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $authHeader = $request->getHeader('Authorization');
        if (!$authHeader) {
            return $this->unauthorizedResponse('Unauthorized: Missing token');
        }

        if (!str_starts_with($authHeader, 'Bearer ')) {
            return $this->unauthorizedResponse('Unauthorized: Invalid token');
        }

        $token = substr($authHeader, 7);
        if (empty($token)) {
            return $this->unauthorizedResponse('Unauthorized: Missing token');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return $this->unauthorizedResponse('Unauthorized: Invalid token');
        }

        try {
            $user = $this->tokenManagerService->resolveUserFromToken($token);
        } catch (JwtTokenMissingException | JwtTokenInvalidException | JwtTokenExpiredException $e) {
            return $this->unauthorizedResponse($e->getMessage());
        }

        if (!$user) {
            return $this->unauthorizedResponse('Unauthorized: Invalid token');
        }

        $this->userContext->setCurrentUser($user);

        return $next($request);
    }

    private function unauthorizedResponse(string $message): Response
    {
        return new ApiResponse(
            null,
            401,
            [],
            [
                'error' => [
                    'code' => 'UNAUTHORIZED',
                    'message' => $message,
                    'errors' => [],
                ],
            ]
        );
    }
}
