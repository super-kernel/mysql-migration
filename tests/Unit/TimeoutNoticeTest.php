<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Runner\TimeoutNotice;
use SuperKernel\MysqlMigration\Tests\Fixture\MysqlItem;

final class TimeoutNoticeTest extends TestCase
{
    public function testAnItemWithoutATimeoutNeedsNoNotice(): void
    {
        self::assertNull(TimeoutNotice::text('migration', MysqlItem::create()));
    }

    public function testTheNoticeNamesTheItemAndItsTimeout(): void
    {
        self::assertSame(
            'The MySQL item primary ends statements after 30 s; a longer one leaves its file waiting for'
            . ' mysql:migration:repair.',
            TimeoutNotice::text('primary', MysqlItem::create(statementTimeout: 30.0)),
        );
        self::assertStringContainsString(
            'after 0.5 s;',
            (string) TimeoutNotice::text('primary', MysqlItem::create(statementTimeout: 0.5)),
        );
        self::assertStringContainsString(
            'after 1.25 s;',
            (string) TimeoutNotice::text('primary', MysqlItem::create(statementTimeout: 1.25)),
        );
    }
}
