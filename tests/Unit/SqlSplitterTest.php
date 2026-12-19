<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Exception\InvalidMigrationFileException;
use SuperKernel\MysqlMigration\File\SqlSplitter;
use SuperKernel\MysqlMigration\File\Statement;

use function array_map;

final class SqlSplitterTest extends TestCase
{
    public function testStatementsEndAtTheDelimiterOutsideQuotesAndComments(): void
    {
        $sql = "CREATE TABLE a (id INT); -- one; two\n"
            . "INSERT INTO a VALUES (1) /* three; */;\n"
            . "INSERT INTO a VALUES ('x;y'), (\"p;q\");\n"
            . "# four;\n"
            . 'SELECT `odd;name` FROM a';

        self::assertSame([
            [
                'CREATE TABLE a (id INT)',
                1,
            ],
            [
                'INSERT INTO a VALUES (1)',
                2,
            ],
            [
                "INSERT INTO a VALUES ('x;y'), (\"p;q\")",
                3,
            ],
            [
                'SELECT `odd;name` FROM a',
                5,
            ],
        ], $this->split($sql));
    }

    public function testDelimiterChangesForRoutineBodies(): void
    {
        $sql = "DELIMITER //\n"
            . "CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW\n"
            . "BEGIN\n"
            . "    SET NEW.id = 1;\n"
            . "END//\n"
            . "delimiter ;\n"
            . "INSERT INTO a VALUES (2);\n";

        self::assertSame([
            [
                "CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW\nBEGIN\n    SET NEW.id = 1;\nEND",
                2,
            ],
            [
                'INSERT INTO a VALUES (2)',
                7,
            ],
        ], $this->split($sql));
    }

    public function testEscapesKeepQuotesOpen(): void
    {
        $statement = "INSERT INTO a VALUES ('it\\'s; fine', 'a''b;c', \"x\\\"y;\", `b``q;`)";

        self::assertSame([
            [
                $statement,
                1,
            ],
            [
                'SELECT 2',
                1,
            ],
        ], $this->split($statement . '; SELECT 2;'));
    }

    public function testExecutableCommentsAndHintsAreKept(): void
    {
        self::assertSame([
            [
                '/*!40101 SET x = 1; */',
                1,
            ],
            [
                'SELECT /*+ MAX_EXECUTION_TIME(1) */ 1',
                2,
            ],
        ], $this->split("/*!40101 SET x = 1; */;\nSELECT /*+ MAX_EXECUTION_TIME(1) */ 1;"));
    }

    public function testCommentsAreLeftOut(): void
    {
        self::assertSame([
            [
                "SELECT 1 \n, 2 \n,   3",
                1,
            ],
        ], $this->split("SELECT 1 -- a ? b\n, 2 # :name\n, /* ? */ 3;"));
    }

    public function testADoubleDashWithoutWhitespaceIsNoComment(): void
    {
        self::assertSame([
            [
                'SELECT 1--1',
                1,
            ],
            [
                'SELECT 2',
                2,
            ],
        ], $this->split("SELECT 1--1;\nSELECT 2 --"));
    }

    public function testLineEndingsAndAByteOrderMarkDoNotChangeStatements(): void
    {
        $expected = [
            [
                "CREATE TABLE a (\n  id INT\n)",
                1,
            ],
            [
                'DROP TABLE a',
                4,
            ],
        ];

        self::assertSame($expected, $this->split("CREATE TABLE a (\n  id INT\n);\nDROP TABLE a;"));
        self::assertSame($expected, $this->split("\u{FEFF}CREATE TABLE a (\r\n  id INT\r\n);\r\nDROP TABLE a;"));
        self::assertSame($expected, $this->split("CREATE TABLE a (\r  id INT\r);\rDROP TABLE a;"));
    }

    public function testEmptyStatementsAreSkipped(): void
    {
        self::assertSame([], $this->split(";;  ;\n-- only a comment;\n/* and; another */;\n"));
        self::assertSame([
            [
                'SELECT 1',
                1,
            ],
        ], $this->split(' ; SELECT 1 ;;'));
    }

    public function testLinesInsideQuotesAndCommentsAreCounted(): void
    {
        self::assertSame([
            [
                "SELECT 'a\nb'",
                1,
            ],
            [
                'SELECT 2',
                4,
            ],
        ], $this->split("SELECT 'a\nb';\n/* c\nd */ SELECT 2;"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidFiles(): iterable
    {
        yield 'an open string' => [
            "SELECT 1;\nSELECT 'a;\n",
            'line 2: a quoted string is not closed.',
        ];
        yield 'an open escape' => [
            "SELECT 'a\\",
            'line 1: a quoted string is not closed.',
        ];
        yield 'an open identifier' => [
            'SELECT `a',
            'line 1: a quoted identifier is not closed.',
        ];
        yield 'an open comment' => [
            "SELECT 1;\n/* x",
            'line 2: a comment is not closed.',
        ];
        yield 'a delimiter inside a statement' => [
            "SELECT 1\nDELIMITER //\n",
            'line 2: DELIMITER comes before the statement above it ends.',
        ];
        yield 'a delimiter without a value' => [
            "DELIMITER\n",
            'line 1: DELIMITER needs a delimiter without a backslash.',
        ];
        yield 'a delimiter with a backslash' => [
            "SELECT 1;\nDELIMITER \\\\\n",
            'line 2: DELIMITER needs a delimiter without a backslash.',
        ];
    }

    #[DataProvider('invalidFiles')]
    public function testAnInvalidFileNamesItsLine(string $sql, string $message): void
    {
        $this->expectException(InvalidMigrationFileException::class);
        $this->expectExceptionMessageIs($message);

        SqlSplitter::split($sql);
    }

    /** @return list<array{string, int}> */
    private function split(string $sql): array
    {
        return array_map(
            static fn(Statement $statement): array => [
                $statement->sql,
                $statement->line,
            ],
            SqlSplitter::split($sql),
        );
    }
}
