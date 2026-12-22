<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;
use SuperKernel\MysqlMigration\Config\MysqlMigrationOptionValidator;
use SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException;

use function str_repeat;

final class MysqlMigrationOptionValidatorTest extends TestCase
{
    public function testTheDefaultsAreValid(): void
    {
        $config = new MysqlMigrationConfig('migration');

        MysqlMigrationOptionValidator::validate($config);

        self::assertSame('migrations', $config->directory);
        self::assertSame('super_kernel_migrations', $config->table);
        self::assertSame(10, $config->lockWaitTimeout);
    }

    /** @return iterable<string, array{MysqlMigrationConfig, string}> */
    public static function invalidItems(): iterable
    {
        $connection = 'The MySQL migration item must name its MySQL item, without NUL bytes, in connection.';
        $directory = 'The MySQL migration directory must be non-empty and contain no NUL bytes.';
        $table = 'The MySQL migration table must be 1 to 64 letters, digits, underscores, or dollar signs.';
        $timeout = 'The MySQL migration lock wait timeout must be between 1 and 31536000 seconds.';

        yield 'no MySQL item' => [
            new MysqlMigrationConfig(''),
            $connection,
        ];
        yield 'a NUL byte in the MySQL item' => [
            new MysqlMigrationConfig("migration\0"),
            $connection,
        ];
        yield 'no directory' => [
            new MysqlMigrationConfig('migration', ''),
            $directory,
        ];
        yield 'a NUL byte in the directory' => [
            new MysqlMigrationConfig('migration', "migrations\0"),
            $directory,
        ];
        yield 'no table' => [
            new MysqlMigrationConfig('migration', table: ''),
            $table,
        ];
        yield 'a quoted table' => [
            new MysqlMigrationConfig('migration', table: 'history`'),
            $table,
        ];
        yield 'a table with a newline' => [
            new MysqlMigrationConfig('migration', table: "history\n"),
            $table,
        ];
        yield 'a long table' => [
            new MysqlMigrationConfig('migration', table: str_repeat('t', 65)),
            $table,
        ];
        yield 'no lock wait' => [
            new MysqlMigrationConfig('migration', lockWaitTimeout: 0),
            $timeout,
        ];
        yield 'a lock wait above a year' => [
            new MysqlMigrationConfig('migration', lockWaitTimeout: 31536001),
            $timeout,
        ];
    }

    #[DataProvider('invalidItems')]
    public function testAnInvalidItemIsRefused(MysqlMigrationConfig $config, string $message): void
    {
        $this->expectException(InvalidMysqlMigrationConfigurationException::class);
        $this->expectExceptionMessageIs($message);

        MysqlMigrationOptionValidator::validate($config);
    }

    #[DoesNotPerformAssertions]
    public function testTheLimitsAreAccepted(): void
    {
        MysqlMigrationOptionValidator::validate(new MysqlMigrationConfig('m', '/srv/sql', str_repeat('$', 64), 1));
        MysqlMigrationOptionValidator::validate(new MysqlMigrationConfig('m', lockWaitTimeout: 31536000));
    }
}
