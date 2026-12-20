<?php

declare(strict_types=1);

namespace Capability\ForgeRouter\Http\Middlewares;

use Forge\Core\Config\Config;
use Forge\Core\Config\Environment;
use Forge\Core\Contracts\Contracts\Database\DatabaseConnectionInterface;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\DI\Container;
use Capability\ForgeRouter\Http\Middleware as MiddlewareImpl;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Services\ErrorPageRenderer;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Throwable;

class CircuitBreakerMiddleware extends MiddlewareImpl
{
    use ResponseHelper;

    public function __construct(private readonly Config $config, private readonly ?QueryBuilderInterface $queryBuilder = null)
    {
    }

    /**
     * @throws Throwable
     */
    public function handle(Request $request, callable $next): Response
    {
        if ($this->queryBuilder === null) {
            return $next($request);
        }

        $isDev = Environment::getInstance()->isDevelopment();
        $env = Environment::getInstance();
        $disableInDev = $this->config->get('forge_router.circuit_breaker.disable_in_dev', $env->get('CIRCUIT_BREAKER_DISABLE_IN_DEV', true));
        if ($isDev && $disableInDev) {
            return $next($request);
        }

        if (($env->get('CIRCUIT_BREAKER_ENABLED', 'true')) === 'false') {
            return $next($request);
        }

        if (Container::getInstance()->has(DatabaseConnectionInterface::class)) {
            $queryBuilder = clone $this->queryBuilder;

            $maxFailures = $this->config->get('forge_router.circuit_breaker.max_failures', $env->get('CIRCUIT_BREAKER_MAX_FAILURES', 5));
            $resetTime = $this->config->get('forge_router.circuit_breaker.reset_time', $env->get('CIRCUIT_BREAKER_RESET_TIME', 300));

            $clientIp = $request->getClientIp();
            $now = time();
            $table = 'circuit_breaker';

            $record = $queryBuilder->reset()->setTable($table)
                ->select('*')
                ->where('ip_address', '=', $clientIp)
                ->first();

            if ($record) {
                $failCount = $record['fail_count'];
                $firstFailureTime = strtotime($record['first_failure']);

                if ($failCount >= $maxFailures && ($now - $firstFailureTime) < $resetTime) {
                    $content = $this->renderMaintenancePage($request);
                    return $this->createErrorResponse($request, $content, 503);
                }

                if (($now - $firstFailureTime) >= $resetTime) {
                    $this->resetFailureCount($record['id'], $queryBuilder);
                }
            }

            try {
                /*** @var Response $response */
                $response = $next($request);
            } catch (Throwable $exception) {
                $statusCode = $exception->getCode();

                if ($statusCode >= 500) {
                    if ($record) {
                        $this->incrementFailureCount($record['id'], $record, $queryBuilder);
                    } else {
                        $this->createNewFailureRecord($clientIp, $queryBuilder);
                    }
                }
                throw $exception;
            }
        } else {
            return $next($request);
        }

        return $response;
    }

    private function renderMaintenancePage(Request $request): string
    {
        if ($request->getHeader('Accept') === 'application/json') {
            return json_encode(['error' => 'Service Unavailable']);
        }

        try {
            $renderer = Container::getInstance()->make(ErrorPageRenderer::class);
            return $renderer->render(503);
        } catch (\Throwable) {
            return ErrorPageRenderer::renderStatic(503);
        }
    }

    private function resetFailureCount(int $recordId, QueryBuilderInterface $queryBuilder): void
    {
        $queryBuilder->reset()->setTable('circuit_breaker')
            ->where('id', '=', $recordId)
            ->delete();
    }

    private function incrementFailureCount(int $recordId, object|array $record, QueryBuilderInterface $queryBuilder): void
    {
        // Keep the ORIGINAL first_failure timestamp so the breaker trips only
        // after max_failures within reset_time (true sliding window) and
        // recovers once reset_time passes from the first failure.
        $queryBuilder->reset()->setTable('circuit_breaker')
            ->where('id', '=', $recordId)
            ->update([
                'fail_count' => $record['fail_count'] + 1,
            ]);
    }

    private function createNewFailureRecord(string $clientIp, QueryBuilderInterface $queryBuilder): void
    {
        $queryBuilder->reset()->setTable('circuit_breaker')
            ->insert([
                'ip_address' => $clientIp,
                'fail_count' => 1,
                'first_failure' => date('Y-m-d H:i:s'),
            ]);
    }
}
