<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\File\Statement;

use function hash;

final class ChecksumTest extends TestCase
{
    public function testOnlyTheLeadingStatementsCount(): void
    {
        $first = new Statement('CREATE TABLE a (id INT)', 1);
        $second = new Statement('DROP TABLE a', 2);

        self::assertSame(hash('sha256', ''), Checksum::of([
            $first,
            $second,
        ], 0));
        self::assertSame(hash('sha256', '23:CREATE TABLE a (id INT)'), Checksum::of([
            $first,
            $second,
        ], 1));
        self::assertSame(Checksum::of([
            $first,
        ], 1), Checksum::of([
            $first,
            $second,
        ], 1));
        self::assertSame(hash('sha256', '23:CREATE TABLE a (id INT)12:DROP TABLE a'), Checksum::of([
            $first,
            $second,
        ], 2));
    }

    public function testTheBoundariesBetweenStatementsCount(): void
    {
        self::assertNotSame(
            Checksum::of([
                new Statement('ab', 1),
                new Statement('c', 1),
            ], 2),
            Checksum::of([
                new Statement('a', 1),
                new Statement('bc', 1),
            ], 2),
        );
    }

    public function testLinesDoNotCount(): void
    {
        self::assertSame(
            Checksum::of([
                new Statement('SELECT 1', 1),
            ], 1),
            Checksum::of([
                new Statement('SELECT 1', 9),
            ], 1),
        );
    }
}
