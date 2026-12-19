<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use Closure;
use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlQueryException;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use Swoole\Coroutine;

use function hash;
use function sprintf;
use function strlen;

/**
 * The named MySQL lock that one run of a set of migrations holds, so that a second run waits. The server releases it
 * when the session that holds it ends.
 *
 * @internal
 */
final readonly class MigrationLock
{
    public function __construct(private Database $database, private string $name)
    {
    }

    /** @return non-empty-string The lock of a history table, which MySQL accepts with at most 64 characters */
    public static function name(string $schema, string $table): string
    {
        $name = 'mysql-migration:' . $schema . '.' . $table;

        return 64 < strlen($name) ? 'mysql-migration:' . hash('sha1', $schema . '.' . $table) : $name;
    }

    /**
     * Waits until no other session holds the lock, without a limit, and takes it.
     *
     * @param Closure(): void $waiting Called once when another session holds the lock
     *
     * @throws MysqlMigrationException When MySQL cannot take the lock
     * @throws MysqlQueryException     When MySQL fails
     */
    public function acquire(Closure $waiting): void
    {
        $announced = false;

        // Each attempt returns at once, so that the item's statement timeout never ends it.
        while (!$this->tryAcquire()) {
            if (!$announced) {
                $announced = true;
                $waiting();
            }

            Coroutine::sleep(1.0);
        }
    }

    /**
     * @return bool Whether the lock was free and is now held
     *
     * @throws MysqlMigrationException When MySQL cannot take the lock
     * @throws MysqlQueryException     When MySQL fails
     */
    public function tryAcquire(): bool
    {
        $result = $this->database->scalar('SELECT GET_LOCK(?, 0)', [
            $this->name,
        ]);

        if (null === $result) {
            throw new MysqlMigrationException(sprintf('MySQL could not take the migration lock %s.', $this->name));
        }

        return 1 === (int) $result;
    }

    /** @throws MysqlQueryException When MySQL fails */
    public function release(): void
    {
        $this->database->scalar('SELECT RELEASE_LOCK(?)', [
            $this->name,
        ]);
    }

    /**
     * @return bool Whether a session holds the lock, as a run in progress does
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function held(): bool
    {
        return null !== $this->database->scalar('SELECT IS_USED_LOCK(?)', [
            $this->name,
        ]);
    }
}
