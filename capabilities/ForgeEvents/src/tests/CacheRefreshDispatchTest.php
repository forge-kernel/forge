<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Events\CacheRefreshEvent;
use Capability\ForgeEvents\Services\EventDispatcher;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Forge\Core\Events\CacheRefreshRequested;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class CacheRefreshDispatchTest extends TestCase
{
    use QueueTestSupport;

    private EventDispatcher $dispatcher;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();
        $this->clearQueue('cache_refresh');
        $this->dispatcher = new EventDispatcher(Container::getInstance()->get(Config::class));
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearQueue('cache_refresh');
    }

    #[Test('a kernel cache refresh request is queued as a CacheRefreshEvent')]
    public function kernel_request_becomes_cache_refresh_event(): void
    {
        $this->dispatcher->dispatch(new CacheRefreshRequested(
            instanceClass: 'App\\Services\\ReportService',
            method: 'build',
            args: ['2026'],
            key: 'report-2026',
            driver: null,
            ttl: 300,
            tags: ['reports'],
        ));

        $rows = $this->queueRows('cache_refresh');

        $this->assertCount(1, $rows);
        $this->assertSame(CacheRefreshEvent::class, $rows[0]['event_class']);

        $payload = unserialize($rows[0]['payload']);

        $this->assertSame(CacheRefreshEvent::class, $payload['class']);
        $this->assertInstanceOf(CacheRefreshEvent::class, $payload['event']);
        $this->assertSame('App\\Services\\ReportService', $payload['event']->instanceClass);
        $this->assertSame('build', $payload['event']->method);
        $this->assertSame(['2026'], $payload['event']->args);
        $this->assertSame('report-2026', $payload['event']->key);
        $this->assertSame(300, $payload['event']->ttl);
        $this->assertSame(['reports'], $payload['event']->tags);
    }
}
