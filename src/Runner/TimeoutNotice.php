<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Config\MysqlConfig;

use function rtrim;
use function sprintf;

/**
 * Warns that the MySQL item ends long statements, which leaves their files waiting for a repair.
 *
 * @internal
 */
final class TimeoutNotice
{
    /** @return string|null The warning, or null when the item sets no statement timeout */
    public static function text(string $connection, MysqlConfig $mysql): ?string
    {
        $timeout = $mysql->statementTimeout;

        if (null === $timeout) {
            return null;
        }

        return sprintf(
            'The MySQL item %s ends statements after %s s; a longer one leaves its file waiting for'
            . ' mysql:migration:repair.',
            $connection,
            rtrim(rtrim(sprintf('%.3F', $timeout), '0'), '.'),
        );
    }
}
