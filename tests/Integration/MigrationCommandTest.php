<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\Mysql\Factory\MysqlFactory;
use SuperKernel\Mysql\Pool\MysqlPool;
use SuperKernel\MysqlMigration\Command\MysqlMigrationRepairCommand;
use SuperKernel\MysqlMigration\Command\MysqlMigrationRunCommand;
use SuperKernel\MysqlMigration\Command\MysqlMigrationStatusCommand;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;
use SuperKernel\MysqlMigration\Config\MysqlMigrationOptionLoader;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\File\SqlSplitter;
use SuperKernel\MysqlMigration\Runner\MigrationLock;
use SuperKernel\MysqlMigration\Tests\Fixture\ConfigurationRegistry;
use SuperKernel\MysqlMigration\Tests\Fixture\ProjectRoot;
use SuperKernel\MysqlMigration\Tests\Support\MysqlServer;
use Symfony\Component\Console\Tester\CommandTester;

use function array_map;
use function bin2hex;
use function fgets;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function hrtime;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;
use function random_bytes;
use function rmdir;
use function str_replace;
use function sys_get_temp_dir;
use function unlink;

use const PHP_BINARY;

final class MigrationCommandTest extends TestCase
{
    /** Runs statements on a connection of its own, says so, and keeps the connection for some seconds. */
    private const string HOLDER = <<<'PHP'
        [, $dsn, $username, $password, $seconds] = $argv;
        $pdo = new PDO($dsn, $username, '' === $password ? null : $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        foreach (array_slice($argv, 5) as $sql) {
            $pdo->query($sql);
        }
        echo "held\n";
        sleep((int) $seconds);
        PHP;

    private ?PDO $pdo = null;

    private string $database = '';

    private string $directory = '';

    private string $table = '';

    private string $prefix = '';

    /** @throws RandomException When the system has no source of randomness */
    protected function setUp(): void
    {
        $this->database = MysqlServer::settings()['database'];
        $this->pdo = MysqlServer::pdo();
        $suffix = bin2hex(random_bytes(4));
        $this->table = 'mm_history_' . $suffix;
        $this->prefix = 'mm_' . $suffix . '_';
        $this->directory = sys_get_temp_dir() . '/mysql-migration-' . $suffix;
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        if (null !== $this->pdo) {
            $statement = $this->pdo->prepare(
                'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND (TABLE_NAME = ? OR'
                . ' TABLE_NAME LIKE ?)',
            );
            $statement->execute([
                $this->database,
                $this->table,
                str_replace('_', '\\_', $this->prefix) . '%',
            ]);

            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $name) {
                $this->pdo->exec('DROP TABLE `' . $name . '`');
            }
        }

        if ('' !== $this->directory && is_dir($this->directory)) {
            foreach (glob($this->directory . '/*') ?: [] as $path) {
                unlink($path);
            }

            rmdir($this->directory);
        }
    }

    public function testRunAppliesTheFilesAndStatusShowsThem(): void
    {
        $this->file('1_create_notes.sql', "CREATE TABLE {p}notes (id INT PRIMARY KEY, body TEXT NOT NULL);\n"
            . "INSERT INTO {p}notes VALUES (1, 'it''s ? :name -- kept'); -- why? :reason\n");
        $this->file('2_add_trigger.sql', "-- Count the updates of a note.\n"
            . "ALTER TABLE {p}notes ADD COLUMN touched INT NOT NULL DEFAULT 0;\n\n"
            . "DELIMITER //\n"
            . "CREATE TRIGGER {p}touch BEFORE UPDATE ON {p}notes FOR EACH ROW\n"
            . "BEGIN\n"
            . "    SET NEW.touched = OLD.touched + 1;\n"
            . "END//\n"
            . "DELIMITER ;\n");

        $run = $this->command('run');

        self::assertSame(0, $run->getStatusCode(), $run->getErrorOutput());
        self::assertSame('', $run->getErrorOutput());
        self::assertMatchesRegularExpression(
            '/\AMigrating database ' . $this->database . ': 2 files pending\.\n'
            . ' 1_create_notes\.sql  2 statements  done in \d+\.\d\d s\n'
            . ' 2_add_trigger\.sql   2 statements  done in \d+\.\d\d s\n'
            . 'Database ' . $this->database . ' is at version 2\.\n\z/',
            $run->getDisplay(),
        );
        self::assertSame("it's ? :name -- kept", $this->pdo()->query('SELECT body FROM ' . $this->prefix . 'notes')
            ?->fetchColumn());
        $this->pdo()->exec('UPDATE ' . $this->prefix . "notes SET body = 'changed'");
        self::assertSame(
            1,
            (int) $this->pdo()->query('SELECT touched FROM ' . $this->prefix . 'notes')?->fetchColumn(),
        );
        self::assertSame([
            [
                1,
                'applied',
                2,
                null,
            ],
            [
                2,
                'applied',
                2,
                null,
            ],
        ], $this->history());
        self::assertSame(
            Checksum::of(SqlSplitter::split((string) file_get_contents($this->directory . '/2_add_trigger.sql')), 2),
            $this->pdo()->query('SELECT checksum FROM ' . $this->table . ' WHERE version = 2')?->fetchColumn(),
        );

        $again = $this->command('run');

        self::assertSame(0, $again->getStatusCode());
        self::assertSame(
            'Database ' . $this->database . " is at version 2; nothing to migrate.\n",
            $again->getDisplay(),
        );

        $status = $this->command('status');

        self::assertSame(0, $status->getStatusCode());
        self::assertSame('', $status->getErrorOutput());
        self::assertStringStartsWith(
            'MySQL migrations of database ' . $this->database . ' (table ' . $this->table . ")\n",
            $status->getDisplay(),
        );
        self::assertMatchesRegularExpression(
            '/^ *1 +create_notes +applied +\d{4}-\d\d-\d\d \d\d:\d\d:\d\d *$/m',
            $status->getDisplay(),
        );
        self::assertMatchesRegularExpression('/^ *2 +add_trigger +applied +\d{4}-/m', $status->getDisplay());
    }

    public function testAFailedFileResumesAtItsFailedStatement(): void
    {
        $this->file('1_create_notes.sql', "CREATE TABLE {p}notes (id INT PRIMARY KEY);\n"
            . "INSERT INTO {p}notes (id, missing) VALUES (1, 1);\n"
            . "INSERT INTO {p}notes (id) VALUES (2);\n");

        $failed = $this->command('run');

        self::assertSame(1, $failed->getStatusCode());
        self::assertSame(
            'Migrating database ' . $this->database . ": 1 file pending.\n 1_create_notes.sql  3 statements  \n",
            $failed->getDisplay(),
        );
        self::assertStringStartsWith(
            '1_create_notes.sql failed at statement 2 of 3, line 2: SQLSTATE[42S22]',
            $failed->getErrorOutput(),
        );
        self::assertStringContainsString("Unknown column 'missing'", $failed->getErrorOutput());
        self::assertStringEndsWith(
            "\nStatement 1 of it is applied. Correct statement 2 or a later one and run the migrations again;"
            . " statement 1 must stay as it is.\n",
            $failed->getErrorOutput(),
        );
        [$record] = $this->history();
        self::assertSame([
            1,
            'failed',
            1,
        ], [
            $record[0],
            $record[1],
            $record[2],
        ]);
        self::assertStringContainsString("Unknown column 'missing'", (string) $record[3]);

        $status = $this->command('status');

        self::assertSame(0, $status->getStatusCode());
        self::assertMatchesRegularExpression('/^ *1 +create_notes +failed at 2 of 3 *$/m', $status->getDisplay());
        self::assertStringContainsString(
            '1_create_notes.sql failed at statement 2: SQLSTATE[42S22]',
            $status->getDisplay(),
        );

        $this->file('1_create_notes.sql', "CREATE TABLE {p}notes (id INT PRIMARY KEY);\n"
            . "INSERT INTO {p}notes (id) VALUES (1);\n"
            . "INSERT INTO {p}notes (id) VALUES (2);\n");

        $resumed = $this->command('run');

        self::assertSame(0, $resumed->getStatusCode(), $resumed->getErrorOutput());
        self::assertMatchesRegularExpression(
            '/^ 1_create_notes\.sql  resumed at statement 2 of 3  done in /m',
            $resumed->getDisplay(),
        );
        self::assertSame([
            '1',
            '2',
        ], array_map(
            'strval',
            $this->pdo()->query(
                'SELECT id FROM ' . $this->prefix . 'notes ORDER BY id',
            )?->fetchAll(PDO::FETCH_COLUMN) ?? [],
        ));
        self::assertSame([
            [
                1,
                'applied',
                3,
                null,
            ],
        ], $this->history());
    }

    public function testDriftIsRefusedBeforeAnyStatementRuns(): void
    {
        $this->file('1_a.sql', 'CREATE TABLE {p}a (id INT);');
        $this->file('3_c.sql', 'CREATE TABLE {p}c (id INT);');
        self::assertSame(0, $this->command('run')->getStatusCode());

        $this->file('2_b.sql', 'CREATE TABLE {p}b (id INT);');
        $this->assertRefused('2_b.sql is pending, but version 3 is already applied; give it a version above 3.');
        self::assertFalse($this->pdo()->query("SHOW TABLES LIKE '" . $this->prefix . "b'")?->fetchColumn());
        unlink($this->directory . '/2_b.sql');

        $this->file('1_a.sql', 'CREATE TABLE {p}a (id BIGINT);');
        $this->assertRefused(
            '1_a.sql changed after its statements took effect; restore it, and change the schema with a new migration'
            . ' instead.',
        );
        $this->file(
            '1_a.sql',
            "-- Comments and blank lines between statements do not count.\n\nCREATE TABLE {p}a (id INT);\n",
        );
        self::assertSame(0, $this->command('run')->getStatusCode());

        $this->file('3_d.sql', 'CREATE TABLE {p}c (id INT);');
        unlink($this->directory . '/3_c.sql');
        $this->assertRefused('3_d.sql was recorded as c; restore its name.');

        unlink($this->directory . '/3_d.sql');
        $this->assertRefused('Version 3 (c) is recorded, but its file is missing; restore it.');
    }

    public function testAStatementThatTimesOutWaitsForARepair(): void
    {
        $this->file('1_slow.sql', "CREATE TABLE {p}notes (id INT);\nDO SLEEP(3);\nINSERT INTO {p}notes VALUES (1);\n");
        $started = hrtime(true);

        $stopped = $this->command('run', statementTimeout: 0.5);

        self::assertLessThan(2.5, (hrtime(true) - $started) / 1e9);
        self::assertSame(1, $stopped->getStatusCode());
        self::assertStringStartsWith(
            'The MySQL item migration ends statements after 0.5 s; a longer one leaves its file waiting for'
            . " mysql:migration:repair.\n1_slow.sql stopped during statement 2 of 3, line 2: ",
            $stopped->getErrorOutput(),
        );
        self::assertStringEndsWith(
            "\nWhether statement 2 took effect is unknown. Check the database, then record it with"
            . " mysql:migration:repair --applied or --not-applied.\n",
            $stopped->getErrorOutput(),
        );
        self::assertSame([
            [
                1,
                'running',
                1,
                null,
            ],
        ], $this->history());

        $problem = '1_slow.sql stopped during statement 2 of 3; whether it took effect is unknown. Check the database,'
            . ' then record it with mysql:migration:repair --applied or --not-applied.';
        $status = $this->command('status');

        self::assertSame(1, $status->getStatusCode());
        self::assertMatchesRegularExpression('/^ *1 +slow +interrupted at 2 of 3 *$/m', $status->getDisplay());
        self::assertSame($problem . "\n", $status->getErrorOutput());
        $this->assertRefused($problem);

        $repaired = $this->command('repair', [
            '--applied' => true,
        ]);

        self::assertSame(0, $repaired->getStatusCode(), $repaired->getErrorOutput());
        self::assertSame(
            "1_slow.sql: statement 2 recorded as applied; the next run continues at statement 3.\n",
            $repaired->getDisplay(),
        );
        self::assertSame([
            [
                1,
                'failed',
                2,
                null,
            ],
        ], $this->history());
        self::assertMatchesRegularExpression(
            '/^ *1 +slow +stopped at 3 of 3 *$/m',
            $this->command('status')->getDisplay(),
        );

        $resumed = $this->command('run', statementTimeout: 0.5);

        self::assertSame(0, $resumed->getStatusCode(), $resumed->getErrorOutput());
        self::assertMatchesRegularExpression(
            '/^ 1_slow\.sql  resumed at statement 3 of 3  done in /m',
            $resumed->getDisplay(),
        );
        self::assertSame(
            1,
            (int) $this->pdo()->query('SELECT COUNT(*) FROM ' . $this->prefix . 'notes')?->fetchColumn(),
        );
    }

    public function testAStatementRecordedAsNotAppliedRunsAgainOnceCorrected(): void
    {
        $nothing = $this->command('repair', [
            '--not-applied' => true,
        ]);

        self::assertSame(1, $nothing->getStatusCode());
        self::assertSame(
            'Nothing to repair: no migration of database ' . $this->database . " stopped during a statement.\n",
            $nothing->getErrorOutput(),
        );

        $this->file('1_slow.sql', "CREATE TABLE {p}notes (id INT);\nDO SLEEP(3);\nINSERT INTO {p}notes VALUES (1);\n");
        self::assertSame(1, $this->command('run', statementTimeout: 0.5)->getStatusCode());
        $this->file(
            '1_slow.sql',
            "CREATE TABLE {p}notes (id BIGINT);\nDO SLEEP(3);\nINSERT INTO {p}notes VALUES (1);\n",
        );

        $refused = $this->command('repair', [
            '--not-applied' => true,
        ]);

        self::assertSame(1, $refused->getStatusCode());
        self::assertSame(
            "1_slow.sql changed since statement 2 started; restore it before repairing.\n",
            $refused->getErrorOutput(),
        );

        $this->file('1_slow.sql', "CREATE TABLE {p}notes (id INT);\nDO SLEEP(3);\nINSERT INTO {p}notes VALUES (1);\n");
        $repaired = $this->command('repair', [
            '--not-applied' => true,
        ]);

        self::assertSame(0, $repaired->getStatusCode(), $repaired->getErrorOutput());
        self::assertSame(
            "1_slow.sql: statement 2 recorded as not applied; the next run continues with it.\n",
            $repaired->getDisplay(),
        );

        $this->file('1_slow.sql', "CREATE TABLE {p}notes (id INT);\nDO 1;\nINSERT INTO {p}notes VALUES (1);\n");
        $resumed = $this->command('run', statementTimeout: 0.5);

        self::assertSame(0, $resumed->getStatusCode(), $resumed->getErrorOutput());
        self::assertMatchesRegularExpression(
            '/^ 1_slow\.sql  resumed at statement 2 of 3  done in /m',
            $resumed->getDisplay(),
        );
        self::assertSame([
            [
                1,
                'applied',
                3,
                null,
            ],
        ], $this->history());
    }

    public function testASecondRunWaitsForTheLock(): void
    {
        $this->file('1_a.sql', 'CREATE TABLE {p}a (id INT);');
        [$process] = $this->hold(2, "SELECT GET_LOCK('" . MigrationLock::name($this->database, $this->table) . "', 0)");

        $repair = $this->command('repair', [
            '--applied' => true,
        ]);
        $status = $this->command('status');
        $started = hrtime(true);
        $run = $this->command('run');
        $waited = (hrtime(true) - $started) / 1e9;
        proc_close($process);

        self::assertSame(1, $repair->getStatusCode());
        self::assertSame(
            'A migration run of database ' . $this->database . " is in progress; repair after it ends.\n",
            $repair->getErrorOutput(),
        );
        self::assertStringContainsString("\nA migration run is in progress.\n", $status->getDisplay());
        self::assertSame(0, $run->getStatusCode(), $run->getErrorOutput());
        self::assertStringStartsWith(
            'Another migration run holds the lock of ' . $this->database . "; waiting.\nMigrating database ",
            $run->getDisplay(),
        );
        self::assertGreaterThan(0.5, $waited);
    }

    public function testALockWaitTimeoutEndsAStatementThatWaitsForAMetadataLock(): void
    {
        $this->pdo()->exec('CREATE TABLE ' . $this->prefix . 'notes (id INT)');
        $this->file('1_add_body.sql', 'ALTER TABLE {p}notes ADD COLUMN body TEXT;');
        [$process] = $this->hold(4, 'BEGIN', 'SELECT * FROM ' . $this->prefix . 'notes');
        $started = hrtime(true);

        $failed = $this->command('run', lockWaitTimeout: 1);

        $elapsed = (hrtime(true) - $started) / 1e9;
        proc_close($process);
        self::assertSame(1, $failed->getStatusCode());
        self::assertLessThan(3.5, $elapsed);
        self::assertStringStartsWith('1_add_body.sql failed at statement 1 of 1, line 1: ', $failed->getErrorOutput());
        self::assertStringContainsString('Lock wait timeout exceeded', $failed->getErrorOutput());
        self::assertStringEndsWith(
            "\nNo statement of it took effect. Correct it and run the migrations again.\n",
            $failed->getErrorOutput(),
        );
        self::assertSame('failed', $this->history()[0][1]);

        $retried = $this->command('run');

        self::assertSame(0, $retried->getStatusCode(), $retried->getErrorOutput());
        self::assertMatchesRegularExpression('/^ 1_add_body\.sql  1 statement  done in /m', $retried->getDisplay());
    }

    public function testStatusWritesNothing(): void
    {
        $empty = $this->command('status');

        self::assertSame(0, $empty->getStatusCode());
        self::assertStringEndsWith('No migration files in ' . $this->directory . ".\n", $empty->getDisplay());

        $this->file('1_a.sql', 'CREATE TABLE {p}a (id INT);');
        $status = $this->command('status');

        self::assertSame(0, $status->getStatusCode());
        self::assertMatchesRegularExpression('/^ *1 +a +pending *$/m', $status->getDisplay());
        self::assertFalse($this->pdo()->query("SHOW TABLES LIKE '" . $this->table . "'")?->fetchColumn());
    }

    public function testAnEmptyDirectoryHasNothingToApply(): void
    {
        $run = $this->command('run');

        self::assertSame(0, $run->getStatusCode());
        self::assertSame('Database ' . $this->database . " has no migrations to apply.\n", $run->getDisplay());
    }

    private function assertRefused(string $problem): void
    {
        $run = $this->command('run');

        self::assertSame(1, $run->getStatusCode());
        self::assertSame($problem . "\n", $run->getErrorOutput());
        self::assertSame('', $run->getDisplay());

        $status = $this->command('status');

        self::assertSame(1, $status->getStatusCode());
        self::assertSame($problem . "\n", $status->getErrorOutput());
    }

    private function file(string $name, string $sql): void
    {
        file_put_contents($this->directory . '/' . $name, str_replace('{p}', $this->prefix, $sql));
    }

    /** @param array<string, mixed> $input */
    private function command(
        string $command,
        array  $input = [],
        ?float $statementTimeout = null,
        int    $lockWaitTimeout = 10,
    ): CommandTester
    {
        $registry = new ConfigurationRegistry([
            MysqlConfig::class => [
                'migration' => MysqlServer::config($statementTimeout),
            ],
            MysqlMigrationConfig::class => [
                'primary' => new MysqlMigrationConfig('migration', $this->directory, $this->table, $lockWaitTimeout),
            ],
        ]);
        $mysql = new MysqlOptionLoader($registry);
        $pool = new MysqlPool();
        $resolver = new MigrationTargetResolver(
            new MysqlMigrationOptionLoader($registry),
            $mysql,
            new ProjectRoot('/'),
        );
        $session = new CoroutineSession(new MysqlFactory($pool, $mysql), $pool);
        $tester = new CommandTester(match ($command) {
            'run'    => new MysqlMigrationRunCommand($resolver, $session),
            'status' => new MysqlMigrationStatusCommand($resolver, $session),
            default  => new MysqlMigrationRepairCommand($resolver, $session),
        });
        $tester->execute($input, [
            'capture_stderr_separately' => true,
        ]);

        return $tester;
    }

    /** @return list<array{int, string, int, string|null}> Version, state, applied count, and error per record */
    private function history(): array
    {
        $rows = $this->pdo()->query(
            'SELECT version, state, applied, error FROM `' . $this->table . '` ORDER BY version',
        )?->fetchAll(PDO::FETCH_ASSOC) ?? [];

        return array_map(static fn(array $row): array => [
            (int) $row['version'],
            (string) $row['state'],
            (int) $row['applied'],
            null === $row['error'] ? null : (string) $row['error'],
        ], $rows);
    }

    /**
     * Starts a PHP process that runs the statements on a connection of its own and keeps it for some seconds.
     *
     * @return array{resource} The process, which proc_close() waits for
     */
    private function hold(int $seconds, string ...$statements): array
    {
        $settings = MysqlServer::settings();
        $process = proc_open([
            PHP_BINARY,
            '-r',
            self::HOLDER,
            '--',
            MysqlServer::dsn(),
            $settings['username'],
            $settings['password'] ?? '',
            (string) $seconds,
            ...$statements,
        ], [
            1 => [
                'pipe',
                'w',
            ],
            2 => [
                'redirect',
                1,
            ],
        ], $pipes);
        self::assertIsResource($process);
        self::assertSame("held\n", fgets($pipes[1]));

        return [
            $process,
        ];
    }

    private function pdo(): PDO
    {
        return $this->pdo ?? self::fail('The test has no connection.');
    }
}
