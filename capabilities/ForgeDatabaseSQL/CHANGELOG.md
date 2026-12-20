# ForgeDatabaseSQL changelog

## 0.10.2

- Internal imports now point to `Capability\ForgeRouter`.

## 0.10.1

### Capability namespace

ForgeDatabaseSQL now lives in `capabilities/ForgeDatabaseSQL` and uses the
`Capability\ForgeDatabaseSQL` namespace (`Modules\ForgeDatabaseSQL` is no
longer available). Update the imports in migrations, seeders, and services.
This is a breaking change.

## 0.10.0

No breaking changes. The new settings are optional.

### PostgreSQL TLS

`DatabaseConfig` takes `sslmode` and `sslrootcert`, and `DatabaseSetup` reads
them from the environment:

```dotenv
DB_SSLMODE=require
DB_SSLROOTCERT=/etc/ssl/provider-ca.pem
```

Both values go into the pgsql DSN, so a managed host that requires TLS works
without code changes. `DB_SSLMODE` must be one of `disable`, `allow`, `prefer`,
`require`, `verify-ca` or `verify-full`; any other value throws at startup.
MySQL and SQLite ignore both settings.

### Reconnect

`Connection::reconnect()` closes and re-opens the handle with the same DSN and
options. A long-lived worker uses it after a dropped connection. The new
`DB_PERSISTENT` setting (default `true`) turns off persistent connections; the
worker unit sets `DB_PERSISTENT=false` so a reconnect cannot reuse session
state.

### MySQL fixes

- An auto-increment column no longer gets a `DEFAULT` value. MySQL rejects
  `DEFAULT` on `AUTO_INCREMENT`.
- The migrator tolerates "no active transaction" on commit and rollback,
  because MySQL commits DDL implicitly.
- `ColumnType::BIGINT` is available; epoch milliseconds need 64 bits.

### PostgreSQL fixes

- Auto-increment columns format as `SERIAL`/`BIGSERIAL` and skip `DEFAULT`.
- `ColumnType::BIGINT` maps to `BIGINT`.

### SQLite

- `ColumnType::BIGINT` maps to `INTEGER`.
