<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlQueryException;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;

use function preg_match;
use function sprintf;
use function stripos;
use function version_compare;

/**
 * Checks that the server is MySQL 8.0.19 or later, the server that super-kernel/mysql requires; from MySQL 8.0 on,
 * InnoDB DDL statements take effect completely or not at all.
 *
 * @internal
 */
final class ServerVersion
{
    /**
     * @throws MysqlMigrationException When the server is older than MySQL 8.0.19 or is not MySQL
     * @throws MysqlQueryException     When MySQL fails
     */
    public static function assert(Database $database): void
    {
        $version = (string) $database->scalar('SELECT VERSION()');

        if (!self::supported($version)) {
            throw new MysqlMigrationException(sprintf(
                'MySQL migrations need MySQL 8.0.19 or later; the server reports %s.',
                $version,
            ));
        }
    }

    /** @param string $version What VERSION() returns, such as 8.4.3 or 10.11.6-MariaDB */
    public static function supported(string $version): bool
    {
        return 1 === preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+/', $version, $match)
            && version_compare($match[0], '8.0.19', '>=')
            && false === stripos($version, 'mariadb');
    }
}
