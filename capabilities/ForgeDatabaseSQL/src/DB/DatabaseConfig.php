<?php

declare(strict_types=1);

namespace Capability\ForgeDatabaseSQL\DB;

use Forge\Core\Contracts\Database\DatabaseConfigInterface;
use InvalidArgumentException;
use PDO;

final class DatabaseConfig implements DatabaseConfigInterface
{
    private readonly int $port;

    private const array SSL_MODES = [
        "disable",
        "allow",
        "prefer",
        "require",
        "verify-ca",
        "verify-full",
    ];

    private readonly string $sslSuffix;

    private array $driverOptions = [
        "sqlite" => [
            "dsn" => "sqlite:%Database%",
            "options" => [],
        ],
        "mysql" => [
            "dsn" =>
                "mysql:host=%host%;port=%port%;dbname=%Database%;charset=%charset%",
            "options" => [],
        ],
        "pgsql" => [
            "dsn" => "pgsql:host=%host%;port=%port%;dbname=%Database%%ssl%",
            "options" => [],
        ],
    ];

    public function __construct(
        private readonly string $driver,
        private readonly string $database,
        private readonly string $host = "localhost",
        private readonly string $username = "",
        private readonly string $password = "",
        ?int $port = null,
        private readonly string $charset = "utf8mb4",
        bool $persistent = true,
        private readonly ?string $sslmode = null,
        private readonly ?string $sslrootcert = null,
    ) {
        $this->validateDriver();
        $this->validateSslmode();

        // pgsql only: libpq takes the SSL mode and CA file in the DSN. A
        // managed host that requires TLS sets DB_SSLMODE=require, or
        // DB_SSLMODE=verify-full plus DB_SSLROOTCERT.
        $ssl = "";

        if ($this->driver === "pgsql") {
            if ($this->sslmode !== null && $this->sslmode !== "") {
                $ssl .= ";sslmode=" . $this->sslmode;
            }

            if ($this->sslrootcert !== null && $this->sslrootcert !== "") {
                $ssl .= ";sslrootcert=" . $this->sslrootcert;
            }
        }

        $this->sslSuffix = $ssl;

        // A long-lived CLI worker sets DB_PERSISTENT=false: a persistent handle
        // survives reconnect() and can carry session state across jobs.
        if ($this->driver !== "sqlite" && $persistent) {
            $this->driverOptions[$this->driver]["options"][PDO::ATTR_PERSISTENT] = true;
        }
        $this->port = $port ?? match ($this->driver) {
            'mysql' => 3306,
            'pgsql' => 5432,
            default => 3306,
        };
    }

    private function validateSslmode(): void
    {
        if ($this->sslmode === null || $this->sslmode === "") {
            return;
        }

        if (!in_array($this->sslmode, self::SSL_MODES, true)) {
            throw new InvalidArgumentException(
                "Unsupported sslmode: {$this->sslmode}. Use one of: "
                . implode(", ", self::SSL_MODES)
            );
        }
    }

    private function validateDriver(): void
    {
        if (!array_key_exists($this->driver, $this->driverOptions)) {
            throw new InvalidArgumentException(
                "Unsupported Database driver: {$this->driver}"
            );
        }
    }

    public function getDsn(): string
    {
        return str_replace(
            ["%host%", "%port%", "%Database%", "%charset%", "%ssl%"],
            [$this->host, $this->port, $this->database, $this->charset, $this->sslSuffix],
            $this->driverOptions[$this->driver]["dsn"]
        );
    }

    public function getOptions(): array
    {
        return $this->driverOptions[$this->driver]["options"];
    }

    public function getDriver(): string
    {
        return $this->driver;
    }

    public function getDatabase(): string
    {
        return $this->database;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getCharset(): string
    {
        return $this->charset;
    }
}
