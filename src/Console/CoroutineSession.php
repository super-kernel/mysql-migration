<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Console;

use Closure;
use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Factory\MysqlFactory;
use SuperKernel\Mysql\Pool\MysqlPool;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use Swoole\Coroutine;
use Swoole\Coroutine\Scheduler;
use Throwable;

use const SWOOLE_HOOK_ALL;
use const SWOOLE_HOOK_TCP;
use const SWOOLE_HOOK_UNIX;

/**
 * Runs a command's work in a coroutine with the database of a MySQL item, which super-kernel/mysql lends only to
 * coroutines, and closes the MySQL pool afterwards, whose maintenance timers would otherwise keep the scheduler alive.
 *
 * The coroutine hooks only the TCP and Unix sockets that MySQL needs. With Swoole's file hooks, a binary that
 * `skernel package` builds reads wrong bytes from its own PHAR, so that a class first loaded in the coroutine is lost.
 *
 * @internal
 */
final readonly class CoroutineSession
{
    public function __construct(private MysqlFactory $factory, private MysqlPool $pool)
    {
    }

    /**
     * @param string                 $connection The MySQL item
     * @param Closure(Database): int $work       Returns the command's exit status
     *
     * @return int The exit status that the work returned
     *
     * @throws MysqlMigrationException When it runs in a coroutine, or Swoole cannot start the scheduler
     * @throws Throwable               When the work or the database fails
     */
    public function run(string $connection, Closure $work): int
    {
        // Inside a coroutine, Swoole would run the work and then end the process with a fatal error.
        if (0 < Coroutine::getCid()) {
            throw new MysqlMigrationException(
                'The MySQL migration commands need a coroutine scheduler of their own and cannot run in a coroutine.',
            );
        }

        $status = 1;
        $failure = null;
        // The hooks of a scheduler apply to every later one; Swoole\Coroutine\run() hooks everything unless told.
        $hooks = Coroutine::getOptions()['hook_flags'] ?? SWOOLE_HOOK_ALL;
        $scheduler = new Scheduler();
        $scheduler->set([
            'hook_flags' => SWOOLE_HOOK_TCP | SWOOLE_HOOK_UNIX,
        ]);
        $scheduler->add(function () use ($connection, $work, &$status, &$failure): void {
            try {
                $status = $work($this->factory->get($connection));
            } catch (Throwable $exception) {
                $failure = $exception;
            }

            try {
                $this->pool->close();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        });

        try {
            $started = $scheduler->start();
        } finally {
            Coroutine::set([
                'hook_flags' => $hooks,
            ]);
        }

        if (!$started) {
            throw new MysqlMigrationException(
                'Swoole could not start the coroutine scheduler of the MySQL migrations.',
            );
        }

        if (null !== $failure) {
            throw $failure;
        }

        return $status;
    }
}
