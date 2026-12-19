<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Exception\MysqlQueryException;
use Throwable;

use function in_array;
use function str_starts_with;

/**
 * Tells a statement that failed from one whose outcome is unknown.
 *
 * @internal
 */
final class StatementFailure
{
    /** MySQL error numbers after which the connection is gone, such as 2013 for a connection lost during a query */
    private const array LOST_CONNECTION_CODES = [
        1053,
        2002,
        2003,
        2006,
        2013,
        2055,
        4031,
    ];

    /**
     * @return bool Whether the statement may have taken effect: after a timeout, a lost connection, or a failure
     *              outside MySQL, that is unknown
     */
    public static function uncertain(Throwable $failure): bool
    {
        return !$failure instanceof MysqlQueryException
            || 'HYT00' === $failure->sqlState
            || str_starts_with($failure->sqlState, '08')
            || in_array($failure->driverCode, self::LOST_CONNECTION_CODES, true);
    }
}
