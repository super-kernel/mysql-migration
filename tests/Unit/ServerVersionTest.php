<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Runner\ServerVersion;

final class ServerVersionTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function versions(): iterable
    {
        yield 'MySQL 8.0' => [
            '8.0.36',
            true,
        ];
        yield 'MySQL 8.0.19, the oldest supported' => [
            '8.0.19',
            true,
        ];
        yield 'MySQL 8.0.18' => [
            '8.0.18',
            false,
        ];
        yield 'MySQL 8.4' => [
            '8.4.3',
            true,
        ];
        yield 'MySQL 9' => [
            '9.1.0',
            true,
        ];
        yield 'a commercial build' => [
            '8.0.36-commercial',
            true,
        ];
        yield 'MySQL 5.7' => [
            '5.7.44-log',
            false,
        ];
        yield 'MariaDB' => [
            '10.11.6-MariaDB',
            false,
        ];
        yield 'MariaDB of a distribution' => [
            '11.4.2-MariaDB-ubu2404',
            false,
        ];
        yield 'nothing' => [
            '',
            false,
        ];
    }

    #[DataProvider('versions')]
    public function testOnlyMysql8019AndLaterIsSupported(string $version, bool $supported): void
    {
        self::assertSame($supported, ServerVersion::supported($version));
    }
}
