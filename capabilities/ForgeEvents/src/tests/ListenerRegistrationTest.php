<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Attributes\EventListener;
use Capability\ForgeEvents\Events\CacheRefreshEvent;
use Capability\ForgeEvents\ForgeEventsModule;
use Capability\ForgeEvents\Listeners\CacheRefreshListener;
use Capability\ForgeEvents\Services\EventDispatcher;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A capability owns its own namespace (Capability\...), not Modules\... .
 * The module scan once asked for Modules\ForgeEvents\Listeners, so
 * class_exists() failed, no listener registered at CLI boot, and every queued
 * job was dropped with "No listeners". These tests boot the module the same way
 * the CLI does and fail when a listener on disk never reaches the dispatcher.
 */
#[Group('forge-events')]
final class ListenerRegistrationTest extends TestCase
{
    private ?EventDispatcher $previousDispatcher = null;

    #[AfterEach]
    public function restoreDispatcher(): void
    {
        $container = Container::getInstance();

        if ($this->previousDispatcher !== null) {
            $container->setInstance(EventDispatcher::class, $this->previousDispatcher);
        }
    }

    #[Test('capability listeners register the way CLI boot registers them')]
    public function listeners_register_at_cli_boot(): void
    {
        $handlers = $this->registeredHandlers();

        $this->assertArrayHasKey(
            CacheRefreshEvent::class,
            $handlers,
            'CacheRefreshEvent has no listener after module registration.'
        );
        $this->assertContains([CacheRefreshListener::class, 'handle'], $handlers[CacheRefreshEvent::class]);
    }

    #[Test('every EventListener attribute on disk reaches the dispatcher')]
    public function every_attribute_listener_registers(): void
    {
        $expected = $this->listenersOnDisk();

        $this->assertNotSame([], $expected, 'No EventListener attribute found on disk.');

        $handlers = $this->registeredHandlers();

        foreach ($expected as $eventClass => $pairs) {
            $this->assertArrayHasKey(
                $eventClass,
                $handlers,
                "No listener registered for {$eventClass}."
            );

            foreach ($pairs as $pair) {
                $this->assertContains($pair, $handlers[$eventClass], implode('::', $pair) . ' did not register.');
            }
        }
    }

    /**
     * Boot the module on a fresh dispatcher, as the CLI container does.
     *
     * @return array<string, array<int, mixed>>
     */
    private function registeredHandlers(): array
    {
        $container = Container::getInstance();
        $this->previousDispatcher = $container->has(EventDispatcher::class)
            ? $container->get(EventDispatcher::class)
            : null;

        $dispatcher = new EventDispatcher($container->get(Config::class));
        $container->setInstance(EventDispatcher::class, $dispatcher);

        (new ForgeEventsModule())->register($container);

        /** @var array<string, array<int, mixed>> $listeners */
        $listeners = (new ReflectionProperty(EventDispatcher::class, 'listeners'))->getValue($dispatcher);

        return $listeners;
    }

    /**
     * Collect the listeners declared by attributes in this capability.
     *
     * @return array<string, array<int, array{0: string, 1: string}>>
     */
    private function listenersOnDisk(): array
    {
        $base = dirname(__DIR__) . '/Listeners';
        $namespace = 'Capability\\ForgeEvents\\Listeners';
        $found = [];

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($base) + 1, -4);
            $fqcn = $namespace . '\\' . str_replace('/', '\\', $relative);

            if (!class_exists($fqcn)) {
                continue;
            }

            foreach ((new ReflectionClass($fqcn))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(EventListener::class) as $attribute) {
                    $found[$attribute->newInstance()->eventClass][] = [$fqcn, $method->getName()];
                }
            }
        }

        return $found;
    }
}
