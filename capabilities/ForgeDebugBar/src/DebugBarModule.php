<?php

namespace Capability\ForgeDebugBar;

use Forge\Core\Module\Attributes\Requires;
use Capability\ForgeDebugBar\Collectors\MemoryCollector;
use Capability\ForgeDebugBar\Collectors\MessageCollector;
use Capability\ForgeDebugBar\Collectors\RequestCollector;
use Capability\ForgeDebugBar\Collectors\RouteCollector;
use Capability\ForgeDebugBar\Collectors\SessionCollector;
use Capability\ForgeDebugBar\Collectors\TimeCollector;
use Capability\ForgeRouter\Collectors\DatabaseCollector;
use Capability\ForgeRouter\Collectors\ExceptionCollector;
use Capability\ForgeRouter\Collectors\TimelineCollector;
use Capability\ForgeRouter\Collectors\ViewCollector;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Forge\Core\Module\Attributes\Compatibility;
use Forge\Core\Module\Attributes\ConfigDefaults;
use Forge\Core\Module\Attributes\HubItem;
use Forge\Core\Module\Attributes\Module;
use Forge\Core\Module\Attributes\PostInstall;
use Forge\Core\Module\Attributes\PostUninstall;
use Forge\Core\Module\Attributes\Structure;
use Forge\Core\Module\ForgeIcon;
use Forge\Core\ResetManager;
use Capability\ForgeDebugBar\DebugBar;
use Capability\ForgeRouter\Events\RouterHookAttribute;
use Capability\ForgeRouter\Events\RouterHookName;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Forge\Core\Module\Traits\IncludesFiles;
use Forge\Traits\InjectsAssets;

#[Structure(structure: [
    'controllers' => 'src/Controllers',
    'services' => 'src/Services',
    'views' => 'src/views',
    'components' => 'src/UI/views/components',
    'assets' => 'src/UI/assets',
])]
#[Module(
    name: 'ForgeDebugBar',
    version: '1.3.22',
    description: 'A debug bar by Forge',
    order: 3,
    author: 'Forge Team',
    license: 'MIT',
    type: 'generic',
    tags: ['generic', 'debug', 'debug-bar', 'debug-bar-system', 'debug-bar-library', 'debug-bar-framework']
)]
#[Requires(module: "forge-router")]
#[Requires(module: "forge-view")]
#[HubItem(label: 'Debug Bar', route: '/hub/debugbar', icon: ForgeIcon::COG, order: 6)]
#[Compatibility(framework: '>=4.15.11', php: '>=8.3')]
#[ConfigDefaults(defaults: [
    'forge_debug_bar' => [
        'enabled' => true,
        'metrics' => true,
    ]
])]
#[PostInstall(command: 'asset:link', args: ['--type=module', '--module=forge-debug-bar'])]
#[PostUninstall(command: 'asset:unlink', args: ['--type=module', '--module=forge-debug-bar'])]
class DebugBarModule
{
    use InjectsAssets;
    use IncludesFiles;

    protected function includes(): array
    {
        return [
            __DIR__ . '/Support/helpers.php',
        ];
    }

    public function register(Container $container): void
    {
        /** @var Config $config */
        $config = $container->get(Config::class);
        $config->set("forge_debug_bar.enabled", env("FORGE_DEBUG_BAR_ENABLED", true));
        $config->set("forge_debug_bar.metrics", env("FORGE_DEBUG_BAR_METRICS", true));

        ResetManager::onBefore([DebugBar::class, 'reset']);

        \Capability\ForgeRouter\ForgeRouterModule::registerMiddleware(
            \Capability\ForgeDebugBar\Http\Middlewares\DebugBarExceptionMiddleware::class,
            'web',
            2
        );
    }

    #[RouterHookAttribute(RouterHookName::AFTER_REQUEST)]
    public function onAfterRequest(Request $request, Response $response): void
    {
        $debugbar = $this->getDebugbarInstance();
        $config = Container::getInstance()->get(Config::class);
        $metricsEnabled = $config->get('forge_debug_bar.metrics', true);

        $this->registerCoreCollectors($debugbar, $request, $metricsEnabled);
        $this->registerCrossModuleCollectors($debugbar, $request, $metricsEnabled);
        $this->registerTabs($debugbar, $metricsEnabled);

        $this->registerDebugBarAssets();
        $this->injectAssets($response);
        $this->storeLatestDataForHub();
    }

    private function registerCoreCollectors(DebugBar $debugbar, Request $request, bool $metricsEnabled): void
    {
        $debugbar->addCollector('memory', function () {
            return MemoryCollector::instance()->getMemoryUsage();
        });

        $debugbar->addCollector('time', function ($startTime) {
            return TimeCollector::collect($startTime);
        });

        $debugbar->addCollector('messages', function ($startTime) {
            return MessageCollector::collect($startTime);
        });

        if (!$metricsEnabled) {
            return;
        }

        $requestData = RequestCollector::collect($request);
        $debugbar->addCollector('request', function () use ($requestData) {
            return $requestData;
        });

        $sessionData = SessionCollector::collect();
        $debugbar->addCollector('session', function () use ($sessionData) {
            return $sessionData;
        });

        $routeData = RouteCollector::collect();
        $debugbar->addCollector('route', function () use ($routeData) {
            return $routeData;
        });
    }

    private function registerCrossModuleCollectors(DebugBar $debugbar, Request $request, bool $metricsEnabled): void
    {
        if (!$metricsEnabled) {
            return;
        }

        try {
            $container = Container::getInstance();

            if ($container->has(TimelineCollector::class)) {
                $timelineCollector = $container->get(TimelineCollector::class);
                $debugbar->addCollector('timeline', function () use ($timelineCollector, $request) {
                    return $timelineCollector->collect($request);
                });
            }

            if ($container->has(ViewCollector::class)) {
                $viewCollector = $container->get(ViewCollector::class);
                $debugbar->addCollector('views', function () use ($viewCollector, $request) {
                    return $viewCollector->collect($request);
                });
            }

            if ($container->has(ExceptionCollector::class)) {
                $exceptionCollector = $container->get(ExceptionCollector::class);
                $debugbar->addCollector('exceptions', function () use ($exceptionCollector, $request) {
                    return $exceptionCollector->collect($request);
                });
            }

            if ($container->has(DatabaseCollector::class)) {
                $databaseCollector = $container->get(DatabaseCollector::class);
                $debugbar->addCollector('Database', function () use ($databaseCollector, $request) {
                    return $databaseCollector->collect($request);
                });
            }
        } catch (\Throwable) {
        }
    }

    private function registerTabs(DebugBar $debugbar, bool $metricsEnabled): void
    {
        $debugbar->registerTab('resources', 'Resources', 'ForgeDebugBar:panels/resources', options: ['data_key' => 'memory']);

        if (!$metricsEnabled) {
            return;
        }

        $debugbar->registerTab('overview', 'Overview', 'ForgeDebugBar:panels/overview', options: ['data_key' => 'request']);
        $debugbar->registerTab('console', 'Console', 'ForgeDebugBar:panels/console', options: ['data_key' => 'messages']);
        $debugbar->registerTab('errors', 'Errors', 'ForgeDebugBar:panels/errors', options: ['data_key' => 'exceptions']);
        $debugbar->registerTab('database', 'Database', 'ForgeDebugBar:panels/database', options: ['data_key' => 'Database']);
        $debugbar->registerTab('router', 'Router', 'ForgeDebugBar:panels/router', options: ['data_key' => 'route']);
        $debugbar->registerTab('templates', 'Templates', 'ForgeDebugBar:panels/templates', options: ['data_key' => 'views']);
        $debugbar->registerTab('state', 'State', 'ForgeDebugBar:panels/state', options: ['data_key' => 'session']);
        $debugbar->registerTab('timeline', 'Timeline', 'ForgeDebugBar:panels/timeline', options: ['data_key' => 'timeline']);
    }

    private function storeLatestDataForHub(): void
    {
        try {
            $container = Container::getInstance();
            if ($container->has(\Capability\ForgeDebugBar\Services\DebugBarHubService::class)) {
                $hubService = $container->get(\Capability\ForgeDebugBar\Services\DebugBarHubService::class);
                $hubService->storeLatestData();
            }
        } catch (\Throwable) {
        }
    }

    private function registerDebugBarAssets(): void
    {
        $debugbar = $this->getDebugbarInstance();
        $container = Container::getInstance();

        if (!$debugbar->shouldEnableDebugBar($container)) {
            return;
        }

        $cssLinkTag = '<link rel="stylesheet" href="/assets/modules/forge-debug-bar/css/debugbar.css">';
        $this->registerAsset(assetHtml: $cssLinkTag, beforeTag: '</head>');

        $debugBarHtml = $debugbar->render();

        $jsScriptTag = '<script src="/assets/modules/forge-debug-bar/js/debugbar.js"></script>';
        $this->registerAsset(assetHtml: $debugBarHtml . "\n" . $jsScriptTag, beforeTag: '</body>');
    }

    private function getDebugbarInstance(): DebugBar
    {
        return DebugBar::getInstance();
    }
}
