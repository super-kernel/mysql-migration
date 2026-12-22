<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use SuperKernel\MysqlMigration\File\MigrationDirectory;
use SuperKernel\MysqlMigration\File\MigrationFile;
use SuperKernel\MysqlMigration\File\Statement;

use function array_map;
use function bin2hex;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;
use function random_bytes;
use function rmdir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function unlink;

use const PHP_BINARY;

final class MigrationDirectoryTest extends TestCase
{
    private string $directory;

    /** @throws RandomException When the system has no source of randomness */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/mysql-migration-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/migrations', 0o777, true);
    }

    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            if ($entry->isDir()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }

        rmdir($this->directory);
    }

    public function testFilesAreReadInVersionOrder(): void
    {
        $this->file('10_add_tags.sql', "ALTER TABLE notes ADD COLUMN tags JSON;\n");
        $this->file('2_create_notes.sql', "CREATE TABLE notes (id INT);\nINSERT INTO notes VALUES (1);");
        $this->file('.3_hidden.sql', 'SELECT 3;');
        $this->file('README.md', '# Migrations');

        $files = MigrationDirectory::read($this->directory . '/migrations');

        self::assertSame([], $files->problems);
        self::assertSame([
            2 => [
                '2_create_notes.sql',
                'create_notes',
                [
                    'CREATE TABLE notes (id INT)',
                    'INSERT INTO notes VALUES (1)',
                ],
            ],
            10 => [
                '10_add_tags.sql',
                'add_tags',
                [
                    'ALTER TABLE notes ADD COLUMN tags JSON',
                ],
            ],
        ], array_map(static fn(MigrationFile $file): array => [
            $file->name,
            $file->description,
            array_map(static fn(Statement $statement): string => $statement->sql, $file->statements ?? []),
        ], $files->files));
    }

    public function testEveryProblemOfTheDirectoryIsReported(): void
    {
        $this->file('add_tags.sql', 'SELECT 1;');
        $this->file('1_Bad Name.sql', 'SELECT 1;');
        $this->file('0_zero.sql', 'SELECT 1;');
        $this->file('99999999999999999999_big.sql', 'SELECT 1;');
        $this->file('3_upper.SQL', 'SELECT 1;');
        mkdir($this->directory . '/migrations/2026');
        $this->file('4_a.sql', 'SELECT 4;');
        $this->file('04_b.sql', 'SELECT 40;');
        $this->file('5_empty.sql', "-- nothing yet\n");
        $this->file('6_session.sql', "CREATE TABLE a (id INT);\nSET FOREIGN_KEY_CHECKS = 0;");
        $this->file('7_open.sql', "SELECT 'a");
        $this->file('8_binary.sql', "SELECT '\xFF';");

        $files = MigrationDirectory::read($this->directory . '/migrations');

        self::assertSame([
            '0_zero.sql needs a version between 1 and 9223372036854775807.',
            '1_Bad Name.sql is not named <version>_<description>.sql.',
            'The migration directory holds a subdirectory, 2026/; migrations are not read from subdirectories.',
            '3_upper.SQL is not named <version>_<description>.sql.',
            '99999999999999999999_big.sql needs a version between 1 and 9223372036854775807.',
            'add_tags.sql is not named <version>_<description>.sql.',
            '04_b.sql and 4_a.sql share version 4.',
            '5_empty.sql holds no statement.',
            '6_session.sql, statement 2 at line 2: SET changes the session, which a resumed file would lose; each'
            . ' statement must stand on its own.',
            '7_open.sql, line 1: a quoted string is not closed.',
            '8_binary.sql is not UTF-8.',
        ], $files->problems);
        self::assertSame('04_b.sql', $files->files[4]->name);
        self::assertNotNull($files->files[4]->statements);

        foreach ([
            5,
            6,
            7,
            8,
        ] as $version) {
            self::assertNull($files->files[$version]->statements);
        }
    }

    public function testThreeFilesOfOneVersionAreNamedTogether(): void
    {
        $this->file('1_a.sql', 'SELECT 1;');
        $this->file('01_b.sql', 'SELECT 1;');
        $this->file('001_c.sql', 'SELECT 1;');

        self::assertSame(
            [
                '001_c.sql, 01_b.sql, and 1_a.sql share version 1.',
            ],
            MigrationDirectory::read($this->directory . '/migrations')->problems,
        );
    }

    public function testAMissingDirectoryIsReported(): void
    {
        $this->expectException(MysqlMigrationException::class);
        $this->expectExceptionMessageIs('The migration directory ' . $this->directory . '/absent does not exist.');

        MigrationDirectory::read($this->directory . '/absent');
    }

    public function testFilesAreReadFromAPackagedApplication(): void
    {
        $this->file('1_create_notes.sql', 'CREATE TABLE notes (id INT);');
        $this->file('2_add_tags.sql', 'ALTER TABLE notes ADD COLUMN tags JSON;');
        $phar = $this->directory . '/application.phar';
        // Only a PHP process started with phar.readonly off can write an archive.
        $process = proc_open([
            PHP_BINARY,
            '-d',
            'phar.readonly=0',
            '-r',
            '$phar = new Phar($argv[1]); $phar->buildFromDirectory($argv[2]);'
            . ' $phar->setStub("<?php __HALT_COMPILER();");',
            '--',
            $phar,
            $this->directory . '/project',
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
        $output = stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process), (string) $output);

        $files = MigrationDirectory::read('phar://' . $phar . '/migrations');

        self::assertSame([], $files->problems);
        self::assertSame([
            1 => '1_create_notes.sql',
            2 => '2_add_tags.sql',
        ], array_map(static fn(MigrationFile $file): string => $file->name, $files->files));
    }

    private function file(string $name, string $contents): void
    {
        if (!is_dir($this->directory . '/project/migrations')) {
            mkdir($this->directory . '/project/migrations', 0o777, true);
        }

        file_put_contents($this->directory . '/migrations/' . $name, $contents);
        file_put_contents($this->directory . '/project/migrations/' . $name, $contents);
    }
}
