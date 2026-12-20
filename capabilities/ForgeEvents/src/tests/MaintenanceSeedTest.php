<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Tests;

use Capability\ForgeEvents\Injectable\Managers\MaintenanceManager;
use Capability\ForgeEvents\Services\EventDispatcher;
use Capability\ForgeEvents\Tests\Fixtures\ScheduledQueueTestEvent;
use Forge\Core\Config\Config;
use Forge\Core\DI\Container;
use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;

#[Group('forge-events')]
final class MaintenanceSeedTest extends TestCase
{
    use QueueTestSupport;

    private const string QUEUE = 'cron';

    private EventDispatcher $dispatcher;
    private MaintenanceManager $manager;

    #[BeforeEach]
    public function boot(): void
    {
        $this->ensureQueueSchema();

        $container = Container::getInstance();
        $this->dispatcher = new EventDispatcher($container->get(Config::class));
        $this->manager = new MaintenanceManager($container, $this->dispatcher, $this->queueBuilder());

        $this->clearFixtures();
    }

    #[AfterEach]
    public function cleanup(): void
    {
        $this->clearFixtures();
    }

    #[Test('a live lease keeps the chain seeded, an expired lease does not')]
    public function expired_lease_is_reseeded(): void
    {
        $this->dispatcher->dispatch(new ScheduledQueueTestEvent());
        $id = (int) $this->queueBuilder()->getConnection()->getPdo()->lastInsertId();

        $this->lease($id, (int) floor(microtime(true) * 1000) + 60_000);
        $this->manager->seedAll([ScheduledQueueTestEvent::class]);
        $this->assertSame(1, $this->fixtureCount());

        $this->lease($id, (int) floor(microtime(true) * 1000) - 1_000);
        $this->manager->seedAll([ScheduledQueueTestEvent::class]);
        $this->assertSame(2, $this->fixtureCount());
    }

    #[Test('the event_class column decides, not the payload text')]
    public function column_decides_liveness(): void
    {
        // Another class whose payload happens to mention ours: it must not
        // block our chain.
        $this->insertFixture('App\\SomeOtherEvent', 'payload mentions ' . ScheduledQueueTestEvent::class);
        $this->manager->seedAll([ScheduledQueueTestEvent::class]);
        $this->assertSame(1, $this->countForClass(ScheduledQueueTestEvent::class));

        // Our class with a payload that does not mention it: it must block.
        $this->insertFixture(ScheduledQueueTestEvent::class, 'no class name here');
        $this->manager->seedAll([ScheduledQueueTestEvent::class]);
        $this->assertSame(1, $this->countForClass(ScheduledQueueTestEvent::class));
    }

    #[Test('a failed row does not block seeding')]
    public function failed_row_does_not_block(): void
    {
        $this->insertFixture(ScheduledQueueTestEvent::class, 'no class name here', [
            'failed_at' => date('Y-m-d H:i:s'),
        ]);

        $this->manager->seedAll([ScheduledQueueTestEvent::class]);

        $this->assertSame(1, $this->countForClass(ScheduledQueueTestEvent::class));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertFixture(string $eventClass, string $payload, array $overrides = []): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->insert(array_replace([
                'queue' => self::QUEUE,
                'payload' => $payload,
                'event_class' => $eventClass,
                'priority' => 2,
                'max_retries' => 1,
                'attempts' => 0,
                'available_at' => 0,
                'reserved_until' => 0,
                'failed_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ], $overrides));
    }

    /**
     * Only rows this test's dispatcher wrote: the payload marker is in the
     * fixture event's payload, not in the raw rows the test inserts.
     */
    private function countForClass(string $class): int
    {
        return $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', self::QUEUE)
            ->where('event_class', '=', $class)
            ->where('payload', 'LIKE', '%scheduled_queue_test_fixture%')
            ->count();
    }

    private function lease(int $id, int $reservedUntilMs): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('id', '=', $id)
            ->update([
                'reserved_until' => $reservedUntilMs,
                'worker_id' => 'test-worker',
            ]);
    }

    private function fixtureCount(): int
    {
        return $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', self::QUEUE)
            ->where('payload', 'LIKE', '%scheduled_queue_test_fixture%')
            ->whereNull('failed_at')
            ->count();
    }

    private function clearFixtures(): void
    {
        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', self::QUEUE)
            ->where('payload', 'LIKE', '%scheduled_queue_test_fixture%')
            ->delete();

        $this->queueBuilder()->reset()
            ->setTable('queue_jobs')
            ->where('queue', '=', self::QUEUE)
            ->whereIn('event_class', [ScheduledQueueTestEvent::class, 'App\\SomeOtherEvent'])
            ->delete();
    }
}
