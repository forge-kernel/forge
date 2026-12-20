# ForgeEvents changelog

## 1.7.2

- Internal imports now point to `Capability\ForgeRouter`.

## 1.7.1

- Imports in migrations and services now point to `Capability\ForgeDatabaseSQL`
  and `Capability\ForgeSqlOrm`.
- `WarmCronMiddleware` imports `Modules\ForgeRouter\Http\Middleware`,
  `Request` and `Response` again, so the app tests boot.

## 1.7.0

### 1. The queue takes its time from the database

A two-node run on 2026-12-13 found that a clock skew breaks the queue. When the
skew matched the job lease, one job ran twice. When the skew was wider than the
heartbeat window, the fast node did not see the other live worker in
`queue:status`.

- New `Contracts\ClockInterface`, one method `nowMs()`.
- New `Services\SystemClock`: the machine clock, used as the ticker and as the
  fallback.
- New `Services\DatabaseClock`, the default: it reads the database time once
  per process per minute (SQLite, MySQL and PostgreSQL) and adds that offset to
  the local clock. The offset is measured at the middle of the round trip. A
  call costs O(1) and no query.
- When the database cannot be asked, the last good offset stays in use, and a
  process that never had one falls back to the local clock. A failed sync waits
  one window before the next try, so a database that is down is not asked again
  on every call.
- `DatabaseQueue` (claim, lease, delay, reap), `WorkerRegistry`,
  `queue:status` stuck leases and `MaintenanceManager` seeding all read the
  time from the clock. Each takes an optional `?ClockInterface` and builds a
  `DatabaseClock` when none is given, so no container binding is needed.
- No migration and no new config.

`tests/DatabaseClockTest.php` covers both halves: with a local clock ten
minutes slow, `DatabaseClock` still reports the database time; and the queue
and the registry write the time their clock returns, so a bypass shows up.
A third test counts the clock's queries: one per 60 second window, none inside
the window, and none in the window after a failed sync.

Checked: the `DatabaseClock` SQL on SQLite, MySQL 26.10 and PostgreSQL 18.7,
with a local clock set 10 minutes back and 1 hour ahead. In every case the clock
reported the database time within 1 ms, and one window cost one query. The
database-down path keeps the last offset and does not retry on every call.
Checked with a two-node `faketime` run on PostgreSQL 18.7 on 2026-12-17,
with node B 10 minutes ahead of the database clock. `queue:status --json`
from both nodes listed both workers with database-time `last_seen_at`.
Node B pushed 12 jobs; both nodes drained the queue in 6 s, 6 jobs each,
and no job ran twice. A 4 s job kept its lease: node B did not claim it and
the listener ran once, on node A.

### 2. The kernel no longer names a ForgeEvents class

`CacheInterceptor::refreshAsync()` dispatched `CacheRefreshEvent` from the
kernel, so the kernel depended on this module. The kernel now dispatches its own
`Forge\Core\Events\CacheRefreshRequested`, and
`EventDispatcher::toQueuedEvent()` maps it to `CacheRefreshEvent` before the
metadata is read.

- One `instanceof` per dispatch, O(1).
- One queue job per refresh, as before.
- Other events and listener code do not change.

## 1.6.0

Phase 2 of the multi-node plan: operability. Additive, no breaking API change
except the two new optional arguments listed below.

### 1. Worker registry

- New table `queue_workers` (`2026_12_13_000001_CreateQueueWorkersTable`):
  `id`, `host`, `pid`, `queues`, `started_at`, `last_seen_at`,
  `jobs_processed`, `status`, index `idx_queue_workers_seen`.
- New `WorkerRegistry` service. A worker writes one row at start, one heartbeat
  every `QUEUE_HEARTBEAT_SECONDS` (default 10), and one final update on a clean
  stop. Rows older than 24 hours are pruned by the reap sweep.
- Liveness comes from `last_seen_at`, never from `status`: a worker killed with
  `kill -9` leaves `status='running'` and drops out of the live list after two
  heartbeat intervals.

### 2. `modules:queue:status`

Prints per-queue depths, live workers and stuck leases. `--json` for alerts;
`--check` exits 1 when a configured queue has no live worker; `--grace=60`
widens the window after a restart.

The kernel now returns a command's exit code from `Application::run()`, so
`--check` can fail a cron job.

The kernel now binds `#[Arg]` properties from the command arguments
(`--name=value`, `--name value`, bare `--name` for a bool). Every command's
flags apply: `--workers`, `--queues`, `--worker-id`, `--once`, `--max-jobs`,
`--max-time`, `--memory`, `queue:reap --limit`, `queue:status --json`. A value
that fails its `validate` rule exits 1 before the command runs.

### 3. Listeners register for capability modules

The listener scan asked `StructureResolver::getModuleNamespace()` for the
namespace of a module path and got `Modules\ForgeEvents\Listeners`, but
ForgeEvents is a capability, so its class lives in
`Capability\ForgeEvents\Listeners`. `class_exists()` failed and every
listener was skipped: `queue:work` failed each event with
`No listeners for <event>`. The scan now passes the root (`modules` or
`capabilities`) to `getModuleNamespace()`. A worker now logs
`processed job <id>` and deletes the row.

`tests/ListenerRegistrationTest.php` guards this. It boots the module on a
fresh dispatcher, then asserts that `CacheRefreshEvent` has
`CacheRefreshListener::handle` and that every `#[EventListener]` on disk
reaches the dispatcher. Remove the root argument and both tests fail.

`kernel/tests/CLI/ListenerRegistrationTest.php` guards every module and
capability. It reads the listener classes from disk by the namespace in each
file, boots the CLI container, and fails when a declared `#[EventListener]`
missing from the dispatcher. It found `ForgeNotification`'s
`NotificationListener`, which imported `Modules\ForgeEvents\Attributes\EventListener`
instead of `Capability\...`; that import is fixed.

### 4. `queue_jobs.event_class`

- New nullable column plus index `idx_queue_event_class (queue, event_class)`
  (`2026_12_13_000002_AddEventClassToQueueJobs`).
- `QueueInterface::push()` and every driver take an optional
  `?string $eventClass = null`. `EventDispatcher` passes the event class it
  already knows; a retry keeps the column.
- Old rows keep `NULL`. Treat `NULL` as "unknown, assume live" until they
  drain.

## 1.5.0

Breaking changes. Read this before you upgrade.

### 1. `Queueinterface` is now `QueueInterface`

The contract file and interface name changed to match PHP naming:

- `Contracts/Queueinterface.php` → `Contracts/QueueInterface.php`
- `Queueinterface` → `QueueInterface` (all drivers and `QueueHubService`)
- The container now binds `QueueInterface` to the dispatcher's queue.

How to upgrade: replace every `Queueinterface` import and type hint with
`QueueInterface`. PSR-4 autoloading is case-sensitive on Linux, so the old name
does not resolve.

### 2. Priority values are remapped

The enum used to be HIGH=3, NORMAL=2, LOW=1, but jobs were claimed with
`ORDER BY priority ASC`, so HIGH ran last. The enum is now HIGH=1, NORMAL=2,
LOW=3, so `ASC` claims HIGH first.

How to upgrade: run the migrations. `2026_12_08_000002_NormalizeQueuePriority`
rewrites existing rows in one statement (3→1, 1→3, everything else→2). Any code
that pushes a raw integer priority must use the new scale. Use
`QueuePriority::HIGH`, `NORMAL` or `LOW` where you can.

### 3. `available_at` is required

`queue_jobs.available_at` is new: `INTEGER NOT NULL DEFAULT 0`, epoch
milliseconds. The claim query orders and filters on it, and it is part of the
new `idx_queue_claim` index. A queue table without this column cannot be
claimed.

How to upgrade: run the migrations. `2026_12_08_000001_AddAvailableAtToQueueJobs`
adds the column and the index, and existing rows default to 0 (runnable now).
`process_at` is still written for rollback compatibility.

### 4. Claims now use leases

`queue_jobs.reserved_until` (epoch milliseconds, 0 = free) and
`queue_jobs.worker_id` are new, with index `idx_queue_lease`. A claim sets the
lease, the worker id and `attempts + 1`, so `attempts` now counts claims. A row
whose lease expired is claimable again.

How to upgrade: run the migrations. `2026_12_08_000004_AddLeasesToQueueJobs`
adds the columns and the index. The mysql/pgsql claim now uses
`FOR UPDATE SKIP LOCKED`, so two workers no longer block each other on one row.

A running job renews its lease every `forge_events.renew_every_seconds`
(default 100, `QUEUE_RENEW_EVERY_SECONDS`), so a job that runs longer than
`lease_seconds` keeps its claim.

Terminal writes are fenced. `delete()`, `fail()`, `release()`, `requeue()` and
`renewLease()` only write a row when this worker still holds its lease. A row
with no `worker_id`, or one another worker owns, is refused. The ops paths use
the explicit unfenced calls `deleteUnfenced()` and `requeueUnfenced()` instead,
so `QueueHubService::retryJob()` and `deleteJob()` keep working. Metadata writes
are fenced too: `QueueInterface::updateMetadata()` returns `false` and the
worker does not change the row. The worker logs `Lease lost for job <id>` and
drops the result when a write returns `false`.

`release()` no longer increments `attempts`: the claim already counted that
run, so the old increment lost one run per release.

### 5. Expired leases are reaped

Any worker can reap. `QueueInterface::reapExpired(int $limit = 100)` clears up
to `$limit` expired leases in one batch and returns the number of rows it
reclaimed. A reclaimed row gets `reserved_at = NULL`, `reserved_until = 0` and
`worker_id = NULL`, so the hub lists it as pending again. The `UPDATE` repeats
the expiry predicate, so a lease renewed between the `SELECT` and the `UPDATE`
is not stolen.

`php forge.php modules:queue:reap --limit=100` runs one capped sweep (up to 10
batches). The worker loop also runs a sweep every
`forge_events.reap_interval_seconds` (default 30,
`QUEUE_REAP_INTERVAL_SECONDS`). A dead node is therefore recovered by any live
node after `lease_seconds + reap_interval_seconds`, with no leader election.

A reclaimed job can run twice, so listeners must be idempotent.

### 6. Worker identity, reconnect and the end of the 600 s heuristic

`modules:queue:work` takes `--worker-id=NAME`. Without it, the id is
`host:pid:boot`, so a forked worker and a reused PID never share a fence id.
An explicit id is a base: the PID is appended, so forked workers never share a
fence id. `QueueInterface::setWorkerId()` sets it on the driver.

A listener that fails because the connection dropped no longer counts as a job
failure. The worker reconnects, then calls `EventDispatcher::releaseCurrentJob()`
to give the job back with the fence, so another worker runs it now instead of
after the lease expires. A release that finds another owner logs
`Lease lost for job <id>` and changes nothing.

`MaintenanceManager` no longer treats a reservation older than 600 s as dead.
It reads `reserved_until`: a job is live while it is free or its lease is
valid, and only an expired lease re-seeds the chain. The reaper clears those
leases, so there is one rule for a dead worker, not two.

Other changes in this release:

- Delays are milliseconds at the queue API (for example `push(..., delay: 1000)`
  is one second). `available_at` and `reserved_until` are `BIGINT`, so epoch
  milliseconds fit on MySQL as well as SQLite.
- `QueueInterface` adds `delete()`, `fail()`, `requeue()`, `renewLease()`,
  `reapExpired()`, `updateMetadata()` and the unfenced ops calls. The writes
  return `bool`, and `count()` and `clear()` now take a queue name.
- The lease timer restores the previous `pcntl_async_signals()` mode, and the
  worker loop no longer switches async signals on for the whole process.
- The worker handles errors per job, backs off on connection errors and
  reconnects. It watches SIGTERM and finishes the job in flight.
- The worker has `--once`, `--max-jobs`, `--max-time`, `--memory` and
  `--worker-id`.
- `QueueHubService::triggerJob()` uses the unfenced ops path, like retry and
  delete. A manual trigger drops the lease and a failure, and replaces the row
  with a runnable copy that keeps its attempts and priority.
- Delivery is at-least-once: a job can run twice after its lease expires.
  Listeners must be idempotent. `README.md` states the contract and the lease
  settings; read it before you write a listener.

### Required module versions

`EventDispatcher` calls `Connection::reconnect()` through
`ConnectionRecovery`, so upgrade these modules together with ForgeEvents:

| Module | Version | Change |
|---|---|---|
| ForgeDatabaseSQL | 0.10.0 | `Connection::reconnect()`, `DB_PERSISTENT`, PostgreSQL TLS |
| ForgeMultiTenant | 0.4.10 | `LazyTenantConnection::reconnect()` clears the real connection |
| ForgeSqlOrm | 0.6.17 | `skipLocked()` on the query builder |
| forge-kernel | 7.0.21 | `skipLocked()` on `QueryBuilderInterface` |
