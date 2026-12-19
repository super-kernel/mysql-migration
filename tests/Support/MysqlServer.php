<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Support;

use PDO;
use PHPUnit\Framework\Assert;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\MysqlMigration\Tests\Fixture\MysqlItem;

use function filter_var;
use function getenv;
use function sprintf;
use function str_contains;
use function strtolower;

use const FILTER_VALIDATE_INT;

/**
 * Describes the disposable MySQL server that MYSQL_TEST_PORT names, and skips a test without one. The tests create
 * and drop tables, so the server must be reached over TCP and the database must have "test" in its name.
 */
final class MysqlServer
{
    /** @return array{host: string, port: int, database: string, username: string, password: string|null} */
    public static function settings(): array
    {
        $port = getenv('MYSQL_TEST_PORT');

        if (false === $port || '' === $port) {
            Assert::markTestSkipped(
                'Set MYSQL_TEST_PORT to the TCP port of a disposable MySQL server, with MYSQL_TEST_PASSWORD and, when'
                . ' they differ from 127.0.0.1, root, and superkernel_test, MYSQL_TEST_HOST, MYSQL_TEST_USERNAME, and'
                . ' MYSQL_TEST_DATABASE.',
            );
        }

        $number = filter_var($port, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 1,
                'max_range' => 65535,
            ],
        ]);
        $host = getenv('MYSQL_TEST_HOST') ?: '127.0.0.1';
        $database = getenv('MYSQL_TEST_DATABASE') ?: 'superkernel_test';

        if (false === $number) {
            Assert::fail('MYSQL_TEST_PORT must be a TCP port between 1 and 65535.');
        }

        // mysqlnd reaches localhost through the default Unix socket, which may lead to another server than the port.
        if ('localhost' === strtolower($host)) {
            Assert::fail('MYSQL_TEST_HOST must reach the server over TCP, such as 127.0.0.1, not localhost.');
        }

        if (!str_contains(strtolower($database), 'test')) {
            Assert::fail('MYSQL_TEST_DATABASE must name a disposable database with "test" in its name.');
        }

        $password = getenv('MYSQL_TEST_PASSWORD');

        return [
            'host'     => $host,
            'port'     => $number,
            'database' => $database,
            'username' => getenv('MYSQL_TEST_USERNAME') ?: 'root',
            'password' => false === $password ? null : $password,
        ];
    }

    public static function config(?float $statementTimeout = null): MysqlConfig
    {
        $settings = self::settings();

        return MysqlItem::create(
            host: $settings['host'],
            port: $settings['port'],
            database: $settings['database'],
            username: $settings['username'],
            password: $settings['password'],
            statementTimeout: $statementTimeout,
        );
    }

    public static function dsn(): string
    {
        $settings = self::settings();

        return sprintf('mysql:host=%s;port=%d;dbname=%s', $settings['host'], $settings['port'], $settings['database']);
    }

    /** A blocking connection outside the pool, for preparing and checking what the commands do */
    public static function pdo(): PDO
    {
        $settings = self::settings();

        return new PDO(self::dsn(), $settings['username'], $settings['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }
}
