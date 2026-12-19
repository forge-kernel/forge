# ForgeEvents

Events, listeners and the queue that carries them.

## Delivery contract

Delivery is **at-least-once**. A job becomes claimable again when its lease
ends: the worker died, the connection dropped, or the job ran longer than
`QUEUE_LEASE_SECONDS`. Two workers can therefore run the same job, and the
later run can finish after the first one.

**Listeners must be idempotent.** A repeated run must leave the same state:

- update or upsert by a stable key instead of inserting a second row;
- check "already done" before a side effect that cannot repeat;
- do not assume the job runs once.

Terminal writes are fenced by `worker_id`. A worker that lost its lease cannot
delete, fail or requeue a job another worker holds. The fence stops a stale
worker from removing a live job. It does not stop a listener from running
twice.

Audit these first: media and pack writes, export/restore pipelines, and any
listener that deletes a file.

## Lease settings

| Env | Default | Meaning |
|---|---|---|
| `QUEUE_LEASE_SECONDS` | 300 | How long a claim stays valid |
| `QUEUE_RENEW_EVERY_SECONDS` | 100 | When a running job renews its lease |
| `QUEUE_REAP_INTERVAL_SECONDS` | 30 | How often a worker reclaims expired leases |
| `QUEUE_HEARTBEAT_SECONDS` | 10 | How often a worker writes its registry heartbeat |

## Worker registry

A running worker writes one row to `queue_workers` at start and one heartbeat
every `QUEUE_HEARTBEAT_SECONDS`. The row id is the same id it claims jobs under
(`host:pid:boot`).

Liveness comes from `last_seen_at`, never from `status`. A worker killed with
`kill -9` leaves `status='running'` and drops out of the live list after two
heartbeat intervals. A clean stop sets `status='stopped'` and waits the same
window. Rows older than 24 hours are pruned by the worker's reap sweep.

`queue_jobs.event_class` carries the event class as text, written at push
time. Maintenance seeding uses it instead of scanning the payload.

## Commands

- `modules:queue:work` — run a worker; `--once`, `--max-jobs`, `--max-time`,
  `--memory`, `--worker-id`, `--queues`.
- `modules:queue:reap` — return jobs with an expired lease to the queue.
- `modules:queue:status` — queue depths, live workers, stuck leases.
  `--json` for alerts; `--check` exits 1 when a configured queue has no live
  worker; `--grace=60` widens the window after a restart.
