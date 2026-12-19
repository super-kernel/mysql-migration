<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SuperKernel\Mysql\Exception\MysqlConnectionException;
use SuperKernel\Mysql\Exception\MysqlQueryException;
use SuperKernel\MysqlMigration\Runner\StatementFailure;

final class StatementFailureTest extends TestCase
{
    public function testAFailureThatMysqlReportsIsCertain(): void
    {
        self::assertFalse(StatementFailure::uncertain(new MysqlQueryException('Duplicate column', '42S21', 1060)));
        self::assertFalse(StatementFailure::uncertain(new MysqlQueryException('Lock wait timeout', 'HY000', 1205)));
    }

    public function testATimeoutOrALostConnectionLeavesTheOutcomeUnknown(): void
    {
        self::assertTrue(StatementFailure::uncertain(new MysqlQueryException('Timeout', 'HYT00', null)));
        self::assertTrue(StatementFailure::uncertain(new MysqlQueryException('Link failure', '08S01', 2013)));
        self::assertTrue(StatementFailure::uncertain(new MysqlQueryException('Gone away', 'HY000', 2006)));
        self::assertTrue(StatementFailure::uncertain(new MysqlConnectionException('Closed')));
        self::assertTrue(StatementFailure::uncertain(new RuntimeException('Elsewhere')));
    }
}
