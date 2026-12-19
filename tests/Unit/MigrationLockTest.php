<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Runner\MigrationLock;

use function hash;
use function str_repeat;
use function strlen;

final class MigrationLockTest extends TestCase
{
    public function testTheLockIsNamedAfterTheHistoryTable(): void
    {
        self::assertSame(
            'mysql-migration:app.super_kernel_migrations',
            MigrationLock::name('app', 'super_kernel_migrations'),
        );
    }

    public function testALongNameIsHashedToFitMysql(): void
    {
        $schema = str_repeat('s', 40);
        $name = MigrationLock::name($schema, 'super_kernel_migrations');

        self::assertSame('mysql-migration:' . hash('sha1', $schema . '.super_kernel_migrations'), $name);
        self::assertLessThanOrEqual(64, strlen($name));
    }
}
