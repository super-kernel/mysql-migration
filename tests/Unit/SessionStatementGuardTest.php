<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\File\SessionStatementGuard;

final class SessionStatementGuardTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function sessionStatements(): iterable
    {
        yield 'a transaction' => [
            'START TRANSACTION',
            'START TRANSACTION',
        ];
        yield 'begin' => [
            'begin work',
            'BEGIN',
        ];
        yield 'commit' => [
            'COMMIT',
            'COMMIT',
        ];
        yield 'rollback' => [
            'ROLLBACK TO SAVEPOINT a',
            'ROLLBACK',
        ];
        yield 'a savepoint' => [
            'SAVEPOINT a',
            'SAVEPOINT',
        ];
        yield 'a released savepoint' => [
            'RELEASE SAVEPOINT a',
            'RELEASE SAVEPOINT',
        ];
        yield 'xa' => [
            "XA START 'x'",
            'XA',
        ];
        yield 'table locks' => [
            'LOCK TABLES a WRITE',
            'LOCK',
        ];
        yield 'table unlocks' => [
            'UNLOCK TABLES',
            'UNLOCK',
        ];
        yield 'a database change' => [
            'USE other',
            'USE',
        ];
        yield 'a prepared statement' => [
            "PREPARE s FROM 'SELECT 1'",
            'PREPARE',
        ];
        yield 'its execution' => [
            'EXECUTE s',
            'EXECUTE',
        ];
        yield 'its deallocation' => [
            'DEALLOCATE PREPARE s',
            'DEALLOCATE PREPARE',
        ];
        yield 'its drop' => [
            'DROP PREPARE s',
            'DROP PREPARE',
        ];
        yield 'a temporary table' => [
            'CREATE TEMPORARY TABLE t (id INT)',
            'CREATE TEMPORARY TABLE',
        ];
        yield 'a dropped temporary table' => [
            'DROP TEMPORARY TABLE t',
            'DROP TEMPORARY TABLE',
        ];
        yield 'a handler' => [
            'HANDLER a OPEN',
            'HANDLER',
        ];
        yield 'a session variable' => [
            'SET FOREIGN_KEY_CHECKS = 0',
            'SET',
        ];
        yield 'a named session variable' => [
            "SET SESSION sql_mode = ''",
            'SET',
        ];
        yield 'a qualified session variable' => [
            'SET @@SESSION.sql_mode = DEFAULT',
            'SET',
        ];
        yield 'a user variable' => [
            'SET @x = 1',
            'SET',
        ];
        yield 'the character set' => [
            'SET NAMES utf8mb4',
            'SET',
        ];
        yield 'a dumped session variable' => [
            '/*!40101 SET NAMES utf8mb4 */',
            'SET',
        ];
        yield 'the next transaction' => [
            'SET TRANSACTION ISOLATION LEVEL READ COMMITTED',
            'SET',
        ];
        yield 'autocommit' => [
            'set autocommit = 0',
            'SET',
        ];
    }

    #[DataProvider('sessionStatements')]
    public function testAStatementThatChangesTheSessionIsRefused(string $sql, string $words): void
    {
        self::assertSame($words, SessionStatementGuard::refusal($sql));
    }

    /** @return iterable<string, array{string}> */
    public static function standaloneStatements(): iterable
    {
        yield 'a table' => [
            'CREATE TABLE a (id INT)',
        ];
        yield 'a dropped table' => [
            'DROP TABLE a',
        ];
        yield 'a global variable' => [
            'SET GLOBAL max_connections = 200',
        ];
        yield 'a persisted variable' => [
            'SET PERSIST max_connections = 200',
        ];
        yield 'a qualified global variable' => [
            'SET @@GLOBAL.max_connections = 200',
        ];
        yield 'a qualified persisted variable' => [
            'SET @@PERSIST_ONLY.max_connections = 200',
        ];
        yield 'a password' => [
            "SET PASSWORD FOR app = 'secret'",
        ];
        yield 'a default role' => [
            'SET DEFAULT ROLE reader TO app',
        ];
        yield 'a routine' => [
            'CREATE PROCEDURE p() BEGIN START TRANSACTION; COMMIT; END',
        ];
        yield 'a dumped trigger' => [
            '/*!50003 CREATE*/ /*!50003 TRIGGER t BEFORE INSERT ON a FOR EACH ROW SET NEW.id = 1 */',
        ];
        yield 'a column named begin' => [
            'INSERT INTO a (begin) VALUES (1)',
        ];
        yield 'an update' => [
            'UPDATE settings SET value = 1',
        ];
    }

    #[DataProvider('standaloneStatements')]
    public function testAStatementThatStandsOnItsOwnIsAccepted(string $sql): void
    {
        self::assertNull(SessionStatementGuard::refusal($sql));
    }
}
