<?php

declare(strict_types=1);

namespace Capability\ForgeEvents\Services;

use Throwable;

/**
 * Recovery for the worker loop. A PDOException from a dropped connection
 * (MySQL "server has gone away", SQLite "database is locked" past the busy
 * timeout) must not kill a worker.
 */
final class ConnectionRecovery
{
    private const array CONNECTION_ERROR_MARKERS = [
        'server has gone away',
        'lost connection',
        'server closed the connection',
        'database is locked',
        'unable to open database file',
        'could not connect',
        'connection refused',
        'connection timed out',
        'sqlstate[hy000] [2002]',
        'sqlstate[hy000] [2006]',
        'sqlstate[hy000] [2013]',
    ];

    public static function isConnectionError(Throwable $error): bool
    {
        $message = strtolower($error->getMessage());

        foreach (self::CONNECTION_ERROR_MARKERS as $marker) {
            if (str_contains($message, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reconnect when the connection exposes reconnect(). The worker keeps its
     * backoff and tries again on the next loop either way.
     */
    public static function recover(object $connection, Throwable $error): bool
    {
        if (!self::isConnectionError($error)) {
            return false;
        }

        if (!method_exists($connection, 'reconnect')) {
            return false;
        }

        try {
            $connection->reconnect();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
