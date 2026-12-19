<?php

declare(strict_types=1);

use Capability\ForgeDatabaseSQL\DB\Attributes\GroupMigration;
use Capability\ForgeDatabaseSQL\DB\Enums\ColumnType;
use Capability\ForgeDatabaseSQL\DB\Migrations\Migration;

/**
 * Older databases were created before `queue_jobs.metadata` existed, but the
 * failure paths now write to it. The create migration already defines the
 * column, so this migration checks for it first and does nothing when present.
 */
#[GroupMigration(name: 'queues')]
class AddMetadataToQueueJobs extends Migration
{
    public function up(): void
    {
        if ($this->columnExists('queue_jobs', 'metadata')) {
            return;
        }

        $this->execute($this->formatter->formatAddColumn(
            table: 'queue_jobs',
            column: 'metadata',
            attributes: [
                'type' => ColumnType::JSON->value,
                'primary' => false,
                'nullable' => true,
                'unique' => false,
                'default' => null,
                'autoIncrement' => false,
            ],
        ));
    }

    public function down(): void
    {
        // The column is part of the base queue_jobs schema; keep it on rollback.
    }

    private function columnExists(string $table, string $column): bool
    {
        return match ($this->pdo->getDriver()) {
            'sqlite' => $this->sqliteColumnExists($table, $column),
            'pgsql' => $this->postgresColumnExists($table, $column),
            default => $this->mysqlColumnExists($table, $column),
        };
    }

    private function sqliteColumnExists(string $table, string $column): bool
    {
        $statement = $this->pdo->query('PRAGMA table_info("' . $table . '")');

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (($row['name'] ?? null) === $column) {
                return true;
            }
        }

        return false;
    }

    private function mysqlColumnExists(string $table, string $column): bool
    {
        $statement = $this->pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE ?');
        $statement->execute([$column]);
        $exists = $statement->fetch(PDO::FETCH_ASSOC) !== false;
        $statement->closeCursor();

        return $exists;
    }

    private function postgresColumnExists(string $table, string $column): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM information_schema.columns
             WHERE table_name = ? AND column_name = ?'
        );
        $statement->execute([$table, $column]);
        $exists = $statement->fetch(PDO::FETCH_ASSOC) !== false;
        $statement->closeCursor();

        return $exists;
    }
}
