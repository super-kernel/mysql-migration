<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture;

use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\Mysql\Factory\MysqlConnectionFactory;
use SuperKernel\Pool\Capacity\CoroutineCapacity;
use SuperKernel\Pool\Config\PoolOption;

/** Creates MySQL items without connecting. */
final class MysqlItem
{
    public static function create(
        string  $host = '127.0.0.1',
        int     $port = 3306,
        ?string $database = 'app',
        string  $username = 'root',
        ?string $password = null,
        ?float  $statementTimeout = null,
    ): MysqlConfig
    {
        return new MysqlConfig(
            poolOption: new PoolOption(
                factory: new MysqlConnectionFactory(),
                capacity: new CoroutineCapacity(2),
                maxConnections: 2,
            ),
            host: $host,
            port: $port,
            database: $database,
            username: $username,
            password: $password,
            statementTimeout: $statementTimeout,
        );
    }
}
