<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Capability\ForgeEvents\Attributes\Event;
use Capability\ForgeEvents\Attributes\EventListener;
use Capability\ForgeEvents\Contracts\QueueInterface;
use Capability\ForgeEvents\Enums\QueuePriority;
use Capability\ForgeEvents\Events\CacheRefreshEvent;
use Capability\ForgeEvents\Exceptions\EventException;
use Capability\ForgeEvents\Queues\DatabaseQueue;
use Capability\ForgeEvents\Queues\FileQueue;
use Capability\ForgeEvents\Queues\InMemoryQueue;
use Forge\CLI\Traits\OutputHelper;
use Forge\Core\Cache\Attributes\NoCache;
use Forge\Core\Config\Config;
use Forge\Core\Contracts\Database\DatabaseConnectionInterface;
use Forge\Core\Contracts\Database\QueryBuilderInterface;
use Forge\Core\Contracts\EventDispatcherInterface;
use Forge\Core\DI\Attributes\Injectable;
use Forge\Core\DI\Container;
use Forge\Core\Events\CacheRefreshRequested;
use Forge\Core\Module\Attributes\Provides;
use Forge\Exceptions\MissingServiceException;
use Forge\Exceptions\ResolveParameterException;
use Forge\Traits\TimeTrait;
use ReflectionClass;
use ReflectionException;
use RuntimeException;
use Throwable;

#[Injectable(singleton: true)]
#[Provides(EventDispatcher::class, version: '0.3.0')]
#[Provides(EventDispatcherInterface::class, version: '0.3.0')]
#[NoCache(reason: 'Contains unserializable database connections')]
final class EventDispatcher implements EventDispatcherInterface
{
    use OutputHelper;
    use TimeTrait;

    /**
     * Envelope version written by serializeEvent(). Bump when the payload shape
     * changes so an older worker rejects it instead of crashing in reflection.
     */
    private const int PAYLOAD_VERSION = 1;

    /**
     * A running job renews its lease this often. It is one timer per running
     * job, not a heartbeat per loop iteration.
     */
    private const int DEFAULT_RENEW_EVERY_SECONDS = 100;

    private array $listeners = [];
    private array $resolvedListeners = [];
    private QueueInterface $queue;
    private Container $container;
    private QueryBuilderInterface $queryBuilder;
    private ?int $currentJobId = null;
    private bool $jobFailed = false;
    private mixed $alarmHandler = null;
    private ?bool $previousAsyncSignals = null;

    /**
     * @throws ReflectionException
     * @throws MissingServiceException
     * @throws ResolveParameterException
     */
    public function __construct(private Config $config)
    {
        $this->queryBuilder = Container::getInstance()->get(QueryBuilderInterface::class);
        $this->container = Container::getInstance();
        $this->queue = $this->driverSetup();
    }

    private function driverSetup(): QueueInterface
    {
        $driver = $this->config->get('forge_events.queue_driver', 'database');

        return match ($driver) {
            'file' => new FileQueue('forge_events'),
            'in-memory' => new InMemoryQueue(),
            'database' => new DatabaseQueue($this->queryBuilder, $this->config),
            default => throw new RuntimeException('Unsupported driver')
        };
    }

    public function queue(): QueueInterface
    {
        return $this->queue;
    }

    public function connection(): DatabaseConnectionInterface
    {
        return $this->queryBuilder->getConnection();
    }

    public function addListener(string $eventClass, array|callable $handler): void
    {
        $this->listeners[$eventClass][] = $handler;
    }

    /**
     * @throws EventException
     */
    #[EventListener(Event::class)]
    public function dispatch(object $event): void
    {
        $event = $this->toQueuedEvent($event);
        $eventMetadata = $this->eventMetadata($event);
        $delayMilliseconds = $this->toMilliseconds($eventMetadata->delay) ?? 0;

        $this->pushEvent($event, $eventMetadata, $delayMilliseconds);
    }

    /**
     * Dispatch an event with an explicit delay (in milliseconds) instead of the
     * one declared on the #[Event] attribute. Used by self-rescheduling jobs
     * (e.g. the maintenance/cron runner) to schedule the next run.
     */
    public function dispatchDelayed(object $event, int $delayMilliseconds): void
    {
        $event = $this->toQueuedEvent($event);
        $eventMetadata = $this->eventMetadata($event);

        $this->pushEvent($event, $eventMetadata, max(0, $delayMilliseconds));
    }

    /**
     * Turn a kernel event into the queued event that ForgeEvents owns.
     *
     * The kernel dispatches plain data objects. ForgeEvents maps the ones it
     * knows to its own #[Event] classes, so the queue keeps exactly one job
     * and the queue row names a ForgeEvents class.
     */
    private function toQueuedEvent(object $event): object
    {
        if ($event instanceof CacheRefreshRequested) {
            return new CacheRefreshEvent(
                instanceClass: $event->instanceClass,
                method: $event->method,
                args: $event->args,
                key: $event->key,
                driver: $event->driver,
                ttl: $event->ttl,
                tags: $event->tags,
            );
        }

        return $event;
    }

    /**
     * The id of the queue job currently being handled, or null when not
     * processing a job. Lets listeners persist diagnostics (e.g. maintenance
     * errors) onto the live job row.
     */
    public function currentJobId(): ?int
    {
        return $this->currentJobId;
    }

    /**
     * Merge metadata onto a queue job's row. Only the worker that holds the
     * lease may write, so a stale worker cannot overwrite a live job.
     */
    public function writeJobMetadata(int $jobId, array $metadata): void
    {
        if (!$this->queue->updateMetadata($jobId, $metadata)) {
            $this->warning("Lease lost for job {$jobId}; metadata was not written.");
        }
    }

    /**
     * Give the job this process still holds back to the queue, for example
     * after a dropped connection. The release is fenced: a job another worker
     * has taken is left alone. Returns the released id, or null when nothing
     * was held or the lease was already lost.
     */
    public function releaseCurrentJob(): ?int
    {
        $jobId = $this->currentJobId;

        if ($jobId === null) {
            return null;
        }

        $this->currentJobId = null;

        if (!$this->queue->release($jobId)) {
            $this->warning("Lease lost for job {$jobId}; it was not released.");

            return null;
        }

        return $jobId;
    }

    /**
     * Mark a job as failed while keeping its row (with any metadata written on
     * it) as a diagnostic trail. Unlike the retry path, the row is not deleted.
     */
    public function failJob(int $jobId): void
    {
        $this->jobFailed = true;
        $this->queue->fail($jobId);
    }

    /**
     * Renew the running job's lease on a timer. Without this a job that runs
     * longer than lease_seconds looks dead and a second worker can claim it.
     */
    private function armLeaseRenewal(?int $jobId): void
    {
        $this->disarmLeaseRenewal();

        if ($jobId === null || !function_exists('pcntl_alarm') || !function_exists('pcntl_signal')) {
            return;
        }

        $seconds = (int) $this->config->get(
            'forge_events.renew_every_seconds',
            self::DEFAULT_RENEW_EVERY_SECONDS
        );

        if ($seconds < 1) {
            return;
        }

        $this->alarmHandler = pcntl_signal_get_handler(SIGALRM);

        // A handler only runs inside a long listener with async signals on.
        // Remember the old mode so one job does not change the whole process.
        $this->previousAsyncSignals = pcntl_async_signals();
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, function (): void {
            $this->renewLease();
        });
        pcntl_alarm($seconds);
    }

    private function disarmLeaseRenewal(): void
    {
        if (!function_exists('pcntl_alarm')) {
            return;
        }

        pcntl_alarm(0);

        if ($this->alarmHandler !== null) {
            pcntl_signal(SIGALRM, $this->alarmHandler);
            $this->alarmHandler = null;
        }

        if ($this->previousAsyncSignals !== null) {
            pcntl_async_signals($this->previousAsyncSignals);
            $this->previousAsyncSignals = null;
        }
    }

    private function renewLease(): void
    {
        if ($this->currentJobId === null) {
            return;
        }

        if (!$this->queue->renewLease($this->currentJobId)) {
            $this->warning("Lease lost for job {$this->currentJobId}; it may run twice.");
        }
    }

    private function eventMetadata(object $event): object
    {
        $eventReflection = new ReflectionClass($event);
        $eventAttribute = $eventReflection->getAttributes(Event::class)[0] ?? null;

        if (!$eventAttribute) {
            throw new EventException("Event missing #[Event] attribute");
        }

        return $eventAttribute->newInstance();
    }

    private function pushEvent(object $event, object $eventMetadata, int $delayMilliseconds): void
    {
        $eventReflection = new ReflectionClass($event);

        $this->queue->push(
            $this->serializeEvent($event, $eventReflection, $eventMetadata),
            $eventMetadata->priority->value,
            $delayMilliseconds,
            $eventMetadata->maxRetries,
            $eventMetadata->queue,
            $eventReflection->getName(),
        );
    }

    public function getNextJobDelay(string $queue = 'default'): ?float
    {
        return $this->queue->getNextJobDelay($queue);
    }

    /**
     * Safely serialize an event for queue storage
     */
    private function serializeEvent(object $event, ReflectionClass $eventReflection, object $eventMetadata): string
    {
        try {
            // First try direct serialization
            return serialize([
                'event' => $event,
                'class' => $eventReflection->getName(),
                'metadata' => $eventMetadata,
                'payload_version' => self::PAYLOAD_VERSION,
                'attempts' => 0,
            ]);
        } catch (\Throwable) {
            // If direct serialization fails, try to extract serializable data
            return serialize([
                'event' => $this->extractSerializableData($event),
                'class' => $eventReflection->getName(),
                'metadata' => $eventMetadata,
                'payload_version' => self::PAYLOAD_VERSION,
                'attempts' => 0,
            ]);
        }
    }

    /**
     * Extract serializable data from an event object
     */
    private function extractSerializableData(object $event): array
    {
        $data = [];
        $reflection = new ReflectionClass($event);

        // Extract public properties
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $propertyName = $property->getName();

            if ($property->isInitialized($event)) {
                $value = $property->getValue($event);

                // Skip unserializable resources
                if ($this->isSerializable($value)) {
                    $data[$propertyName] = $value;
                } else {
                    // For unserializable values, try to get a string representation
                    $data[$propertyName] = $this->safeStringify($value);
                }
            }
        }

        // Try using toArray() method if available
        if (method_exists($event, 'toArray')) {
            $toArray = $event->toArray();
            if (is_array($toArray)) {
                $data = array_merge($data, $toArray);
            }
        }

        return $data;
    }

    /**
     * Check if a value is safely serializable
     */
    private function isSerializable(mixed $value): bool
    {
        // Skip resources and unserializable objects
        if (is_resource($value)) {
            return false;
        }

        if (is_object($value)) {
            // Skip common unserializable types
            if ($value instanceof \PDO) {
                return false;
            }

            if ($value instanceof \Closure) {
                return false;
            }

            // Try to serialize to see if it works
            try {
                @serialize($value);
                return true;
            } catch (\Throwable) {
                return false;
            }
        }

        return true;
    }

    /**
     * Convert unserializable values to safe string representations
     */
    private function safeStringify(mixed $value): string
    {
        if (is_object($value)) {
            return '[Object: ' . get_class($value) . ']';
        }

        if (is_resource($value)) {
            return '[Resource: ' . get_resource_type($value) . ']';
        }

        if (is_array($value)) {
            return '[Array: ' . count($value) . ' items]';
        }

        return '[Unknown]';
    }

    /**
     * Claim and handle one job.
     *
     * @return string|null The job id as a string, or null when no job was claimed.
     */
    public function processNextEvent(string $queue = 'default'): ?string
    {
        $job = $this->queue->pop($queue);

        if ($job === null) {
            return null;
        }

        $jobId = isset($job['id']) && $job['id'] !== null ? (int) $job['id'] : null;
        $attempts = (int) ($job['attempts'] ?? 0);
        $rawPayload = $job['payload'] ?? null;

        if (!is_string($rawPayload) || $rawPayload === '') {
            $this->failWithReason($jobId, 'Malformed payload: empty');

            return (string) ($jobId ?? '');
        }

        $payload = @unserialize($rawPayload);

        if (!is_array($payload)) {
            $this->failWithReason($jobId, 'Malformed payload: not a serialized array');

            return (string) ($jobId ?? '');
        }

        $version = (int) ($payload['payload_version'] ?? 0);

        if ($version > self::PAYLOAD_VERSION) {
            $this->failWithReason($jobId, sprintf(
                'Unsupported payload version %d (this worker understands up to %d)',
                $version,
                self::PAYLOAD_VERSION,
            ));

            return (string) ($jobId ?? '');
        }

        if (!isset($payload['class']) || !is_string($payload['class']) || $payload['class'] === '') {
            $this->failWithReason($jobId, 'Malformed payload: missing class');

            return (string) ($jobId ?? '');
        }

        // The kernel autoloader throws for a missing class instead of
        // returning false, so a renamed event must be caught here.
        try {
            $eventClassExists = class_exists($payload['class']);
        } catch (Throwable) {
            $eventClassExists = false;
        }

        if (!$eventClassExists) {
            $this->failWithReason($jobId, 'Unknown event class: ' . $payload['class']);

            return (string) ($jobId ?? '');
        }

        $this->handleEvent($payload, $jobId, $attempts);

        return (string) ($jobId ?? '');
    }

    private function handleEvent(array $payload, ?int $jobId, int $attempts): void
    {
        $now = date('Y-m-d H:i:s');
        $eventClass = $payload['class'];
        $payload['jobId'] = $jobId;
        $this->currentJobId = $jobId;
        $this->jobFailed = false;
        $this->comment("Handling event: {$eventClass}");
        $this->armLeaseRenewal($jobId);
        $connectionLost = false;

        try {
            if (!isset($this->listeners[$eventClass])) {
                $this->failWithReason($jobId, "No listeners for {$eventClass}");

                return;
            }

            $this->info("Processing event: {$eventClass} at: {$now}");

            // Reconstruct the event object
            $event = $this->reconstructEvent($payload['event'], $eventClass);

            $failure = null;

            // Run every listener; the row is written once after the loop, so a
            // crash in the middle keeps the job's retry trail intact.
            foreach ($this->listeners[$eventClass] as $handler) {
                try {
                    if (is_array($handler) && is_string($handler[0])) {
                        $listener = $this->resolvedListeners[$handler[0]] ??= $this->container->make($handler[0]);
                        call_user_func([$listener, $handler[1]], $event);
                    } else {
                        call_user_func($handler, $event);
                    }
                } catch (Throwable $e) {
                    $failure = $e;
                    break;
                }
            }

            if ($failure !== null) {
                // A dropped connection is not a job failure: the worker
                // reconnects and releases the job instead of writing a retry
                // through a dead handle.
                if (ConnectionRecovery::isConnectionError($failure)) {
                    throw $failure;
                }

                $this->handleFailure($payload, $failure, $jobId, $attempts);

                return;
            }

            if ($jobId !== null && !$this->jobFailed && !$this->queue->delete($jobId)) {
                $this->warning("Lease lost for job {$jobId}; the result was dropped.");
            }
        } catch (Throwable $e) {
            // Keep the id when the connection dropped: the worker loop
            // reconnects and releases the job. Clearing it here would strand
            // the lease until the reaper picks it up.
            $connectionLost = $jobId !== null && ConnectionRecovery::isConnectionError($e);

            throw $e;
        } finally {
            $this->disarmLeaseRenewal();

            if (!$connectionLost) {
                $this->currentJobId = null;
            }
        }
    }

    /**
     * A corrupt row or a renamed class is a data problem, not a reason to stop
     * the worker: keep the row as a failed job with the reason on its metadata.
     */
    private function failWithReason(?int $jobId, string $reason): void
    {
        $this->warning($reason);

        if ($jobId === null) {
            return;
        }

        if (!$this->queue->fail($jobId, ['error' => $reason])) {
            $this->warning("Lease lost for job {$jobId}; the failure was not recorded.");
        }

        $this->jobFailed = true;
    }

    /**
     * Reconstruct an event from serialized data
     */
    private function reconstructEvent(mixed $eventData, string $eventClass): object
    {
        // If it's already an event object, return it
        if (is_object($eventData)) {
            return $eventData;
        }

        // If it's an array, reconstruct the event
        if (is_array($eventData)) {
            try {
                // Try to create new instance with the array data
                $reflection = new ReflectionClass($eventClass);

                if ($reflection->isReadOnly()) {
                    // For readonly classes, we need to use reflection
                    return $reflection->newInstanceWithoutConstructor();
                } else {
                    // For regular classes, try constructor
                    $constructor = $reflection->getConstructor();
                    if ($constructor) {
                        // Map constructor parameters from array data
                        $params = [];
                        foreach ($constructor->getParameters() as $param) {
                            $paramName = $param->getName();
                            if (isset($eventData[$paramName])) {
                                $params[] = $eventData[$paramName];
                            } else {
                                $params[] = $param->getDefaultValue();
                            }
                        }
                        return $reflection->newInstanceArgs($params);
                    } else {
                        return $reflection->newInstanceWithoutConstructor();
                    }
                }
            } catch (\Throwable $e) {
                $this->error("Failed to reconstruct event {$eventClass}: " . $e->getMessage());
                // Return a minimal fallback
                return new class ($eventData) {
                    public function __construct(public array $data)
                    {}
                };
            }
        }

        throw new \RuntimeException("Cannot reconstruct event from data of type: " . gettype($eventData));
    }

    private function handleFailure(array $payload, Throwable $e, ?int $jobId, int $attempts): void
    {
        $metadata = $payload['metadata'] ?? null;
        $retries = is_object($metadata) ? (int) ($metadata->maxRetries ?? 3) : 3;

        $this->error("Event {$payload['class']} failed. Attempt: {$attempts}");

        // attempts counts claims, so the current run is already included.
        if ($attempts <= $retries) {
            // A retry replaces the row, so metadata written on the old row
            // would be lost. Only the final failure keeps it.
            $this->retryEvent($payload, $jobId, $metadata);

            return;
        }

        if ($jobId !== null) {
            // Keep the failed job row (with its metadata.error) as a
            // diagnostic trail instead of silently deleting it.
            $reason = sprintf(
                '[%s] %s: %s',
                date('Y-m-d H:i:s'),
                get_class($e),
                $e->getMessage(),
            );

            if (!$this->queue->fail($jobId, ['error' => $reason])) {
                $this->warning("Lease lost for job {$jobId}; the failure was not recorded.");
            }

            $this->jobFailed = true;
        }
    }

    /**
     * Replace the job through the queue API: attempts and priority live in the
     * row, so nothing is re-serialised by hand and no stray keys leak into the
     * payload.
     */
    private function retryEvent(array $payload, ?int $jobId, mixed $metadata): void
    {
        $retryDelayMs = is_object($metadata) ? max(0, (int) ($metadata->retryDelay ?? 0)) : 0;

        if ($jobId !== null) {
            if (!$this->queue->requeue($jobId, $retryDelayMs)) {
                $this->warning("Lease lost for job {$jobId}; the retry was dropped.");

                return;
            }

            $this->warning("Retrying event {$payload['class']} in {$retryDelayMs}ms");

            return;
        }

        // Drivers without job rows (file, in-memory) cannot requeue; the popped
        // job is gone, so push an equivalent one.
        $priority = is_object($metadata) && isset($metadata->priority) && $metadata->priority instanceof QueuePriority
            ? $metadata->priority->value
            : QueuePriority::NORMAL->value;

        $this->queue->push(
            serialize($payload),
            $priority,
            $retryDelayMs,
            is_object($metadata) ? (int) ($metadata->maxRetries ?? 1) : 1,
            is_object($metadata) ? (string) ($metadata->queue ?? 'default') : 'default',
            isset($payload['class']) && is_string($payload['class']) ? $payload['class'] : null,
        );

        $this->warning("Retrying event {$payload['class']} in {$retryDelayMs}ms");
    }

    public function release(int $jobId, ?int $delay = 0): void
    {
        $this->queue->release($jobId, $delay ?? 0);
    }
}
