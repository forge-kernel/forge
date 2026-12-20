<?php

declare(strict_types=1);

namespace Capability\ForgeDatabaseSQL\Tests;

require_once __DIR__ . '/Concerns/SqliteDatabase.php';

use Capability\ForgeDatabaseSQL\DB\Seeders\SeederManager;
use Capability\ForgeDatabaseSQL\Tests\Concerns\SqliteDatabase;
use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use ReflectionMethod;

#[Group("forgedatabase-seeder")]
final class SeederManagerTest extends TestCase
{
    use SqliteDatabase;

    #[Test("seeder batch read queries leave no SQLite read lock behind")]
    public function seeder_reads_do_not_block_drop(): void
    {
        $conn = $this->sqliteConnection();
        $manager = new SeederManager($conn);

        $this->assertSame([], $manager->getRanSeeders(1));
        $this->assertSame([], $manager->getSeedersForRollback(1));
        $this->assertSame(
            1,
            (new ReflectionMethod(
                SeederManager::class,
                'getNextBatchNumber',
            ))->invoke($manager),
        );

        $stmt = $conn->prepare(
            "INSERT INTO forge_seeders (seeder, batch) VALUES (?, ?)",
        );
        $stmt->execute(['s1.php', 1]);
        $stmt->closeCursor();

        $this->assertSame(['s1.php'], $manager->getRanSeeders(1));
        $this->assertSame(
            ['s1.php'],
            array_keys($manager->getAllRanSeedersWithDetails()),
        );

        $this->assertCanDropTableInsideTransaction($conn, 'tmp_drop');
    }
}
