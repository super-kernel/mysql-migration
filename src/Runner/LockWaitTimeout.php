<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlQueryException;

/**
 * Bounds how long a statement of the run waits for a metadata lock. MySQL waits a year by default, and every later
 * query on the table queues behind a DDL statement that waits.
 *
 * @internal
 */
final class LockWaitTimeout
{
    /**
     * @return int The session's previous lock_wait_timeout, which restore() sets again
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public static function apply(Database $database, int $seconds): int
    {
        $previous = (int) $database->scalar('SELECT @@SESSION.lock_wait_timeout');
        $database->execute('SET SESSION lock_wait_timeout = ?', [
            $seconds,
        ]);

        return $previous;
    }

    /** @throws MysqlQueryException When MySQL fails */
    public static function restore(Database $database, int $seconds): void
    {
        $database->execute('SET SESSION lock_wait_timeout = ?', [
            $seconds,
        ]);
    }
}
