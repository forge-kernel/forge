<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Http\Middlewares;

use Forge\Core\Observability\ObservabilityManager;
use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;

final class ObservabilityMiddleware extends MiddlewareImpl
{
    public function handle(Request $request, callable $next): Response
    {
        $manager = ObservabilityManager::getInstance();
        if ($manager === null) {
            return $next($request);
        }

        $manager->beginRequest($request->getMethod() . ' ' . $request->getPath(), [
            'request_method' => $request->getMethod(),
            'request_path' => $request->getPath(),
        ]);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $manager->endRequest([
                'status' => 'error',
                'status_code' => 500,
            ]);
            throw $exception;
        }

        $manager->endRequest([
            'status_code' => $this->extractStatusCode($response),
            'status' => $this->extractStatus($response),
        ]);

        return $response;
    }

    private function extractStatusCode(Response $response): int
    {
        return $response->getStatusCode();
    }

    private function extractStatus(Response $response): string
    {
        $code = $this->extractStatusCode($response);

        if ($code >= 500) {
            return 'error';
        }

        if ($code >= 400) {
            return 'warning';
        }

        return 'ok';
    }
}
