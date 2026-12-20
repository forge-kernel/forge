<?php

/**
 * Middleware Configuration
 *
 * This file controls which middlewares are applied to your routes.
 *
 * HOW IT WORKS:
 * - This config is the source of truth for middleware ordering
 * - Modules register their middlewares via ForgeRouterModule::registerMiddleware() in their register() method
 * - Module-registered middlewares not listed here are merged as defaults (prepended to their group)
 * - To override a module middleware's position, list it explicitly in the desired order
 * - To remove a module middleware, don't include it in this config
 *
 * ESSENTIAL MIDDLEWARES (registered by ForgeRouter):
 *
 * Global Group (applies to all routes):
 * - \Capability\ForgeRouter\Http\Middlewares\ObservabilityMiddleware::class (order: -1) - Request tracing and observability
 * - \Capability\ForgeRouter\Http\Middlewares\RateLimitMiddleware::class (order: 0) - Rate limiting
 * - \Capability\ForgeRouter\Http\Middlewares\CircuitBreakerMiddleware::class (order: 1) - Circuit breaker
 * - \Capability\ForgeRouter\Http\Middlewares\SanitizeInputMiddleware::class (order: 3, disabled by default) - Input sanitization
 *
 * Web Group (applies to web routes):
 * - \Capability\ForgeRouter\Http\Middlewares\SessionMiddleware::class (order: 0) - Session management
 * - \Capability\ForgeRouter\Http\Middlewares\CsrfMiddleware::class (order: 1) - CSRF protection
 *
 * AVAILABLE FOR CONFIG (add to groups as needed):
 *
 * Global Group:
 * - \Capability\ForgeRouter\Http\Middlewares\CorsMiddleware::class - CORS headers
 * - \Capability\ForgeRouter\Http\Middlewares\CompressionMiddleware::class - Response compression
 *
 * Web Group:
 * - \Capability\ForgeRouter\Http\Middlewares\RelaxSecurityHeadersMiddleware::class - Security headers
 *
 * API Group:
 * - \Capability\ForgeRouter\Http\Middlewares\IpWhiteListMiddleware::class - IP whitelist
 * - \Capability\ForgeRouter\Http\Middlewares\ApiKeyMiddleware::class - API key auth
 * - \Capability\ForgeRouter\Http\Middlewares\CookieMiddleware::class - Cookie handling
 * - \Capability\ForgeRouter\Http\Middlewares\ApiMiddleware::class - API response formatting
 *
 * EXAMPLE: Explicitly control middleware order
 * 'global' => [
 *     \Capability\ForgeRouter\Http\Middlewares\RateLimitMiddleware::class,
 *     \Capability\ForgeRouter\Http\Middlewares\CircuitBreakerMiddleware::class,
 *     \Capability\ForgeRouter\Http\Middlewares\CorsMiddleware::class,
 *     \Capability\ForgeRouter\Http\Middlewares\CompressionMiddleware::class,
 *     // Your custom middleware
 *     \App\Middlewares\CustomMiddleware::class,
 * ],
 */

return [
    "global" => [
        \Capability\ForgeRouter\Http\Middlewares\ObservabilityMiddleware::class,
        \Capability\ForgeRouter\Http\Middlewares\SanitizeInputMiddleware::class,
    ],
    "web" => [
        \Capability\ForgeRouter\Http\Middlewares\SessionMiddleware::class,
        \Capability\ForgeRouter\Http\Middlewares\CsrfMiddleware::class,
        \Capability\ForgeHtmx\Middlewares\ForgeHtmxMiddleware::class,
        \Capability\ForgeWire\Middlewares\ForgeWireMiddleware::class,
    ],
    "api" => [
        \Capability\ForgeRouter\Http\Middlewares\IpWhiteListMiddleware::class,
        \Capability\ForgeRouter\Http\Middlewares\CookieMiddleware::class,
        \Capability\ForgeRouter\Http\Middlewares\ApiMiddleware::class,
    ],
    "api-auth" => [],
    "auth" => [\Modules\AppAuth\Middlewares\AuthMiddleware::class],
    "role" => [
        \Capability\ForgeAuth\Middlewares\RoleMiddleware::class,
    ],
    "permission" => [
        \Capability\ForgeAuth\Middlewares\PermissionMiddleware::class,
    ],
    "hub-permissions" => [
        \Modules\ForgeHub\Middlewares\HubPermissionMiddleware::class,
    ],
];
