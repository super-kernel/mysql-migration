<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

use FilesystemIterator;
use SplFileInfo;
use SuperKernel\MysqlMigration\Exception\InvalidMigrationFileException;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use UnexpectedValueException;

use function array_key_last;
use function count;
use function file_get_contents;
use function implode;
use function is_dir;
use function ksort;
use function ltrim;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strcasecmp;
use function strcmp;
use function strlen;
use function substr;

use const SORT_STRING;

/**
 * Reads the migration files of a directory, which may lie inside a PHAR, and splits them into statements.
 *
 * Files whose names start with a dot and files of other types are ignored. Every other problem is reported: a .sql
 * file that is misnamed, a subdirectory, two files of one version, and a file that cannot be read or split or that
 * holds a statement changing the session.
 *
 * @internal
 */
final class MigrationDirectory
{
    /** @throws MysqlMigrationException When the directory does not exist or cannot be read */
    public static function read(string $directory): MigrationFiles
    {
        if (!is_dir($directory)) {
            throw new MysqlMigrationException(sprintf('The migration directory %s does not exist.', $directory));
        }

        try {
            $iterator = new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS);
        } catch (UnexpectedValueException $exception) {
            throw new MysqlMigrationException(
                sprintf('The migration directory %s cannot be read.', $directory),
                0,
                $exception,
            );
        }

        // glob() finds nothing inside a PHAR, so the directory is listed through its iterator.
        /** @var array<array-key, SplFileInfo> $entries By file name, an integer key when the name is numeric */
        $entries = [];

        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo) {
                $entries[$entry->getFilename()] = $entry;
            }
        }

        ksort($entries, SORT_STRING);
        $problems = [];
        /** @var array<int, list<array{string, string, string}>> $candidates */
        $candidates = [];

        foreach ($entries as $name => $entry) {
            $name = (string) $name;

            if (str_starts_with($name, '.')) {
                continue;
            }

            if ($entry->isDir()) {
                $problems[] = sprintf(
                    'The migration directory holds a subdirectory, %s/; migrations are not read from subdirectories.',
                    $name,
                );

                continue;
            }

            if (4 > strlen($name) || 0 !== strcasecmp(substr($name, -4), '.sql')) {
                continue;
            }

            if (1 !== preg_match('/\A([0-9]+)_([A-Za-z0-9_-]{1,255})\.sql\z/', $name, $match)) {
                $problems[] = sprintf('%s is not named <version>_<description>.sql.', $name);

                continue;
            }

            $digits = ltrim($match[1], '0');

            if ('' === $digits || 19 < strlen($digits) || (19 === strlen($digits)
                && 0 < strcmp($digits, '9223372036854775807'))) {
                $problems[] = sprintf('%s needs a version between 1 and 9223372036854775807.', $name);

                continue;
            }

            $candidates[(int) $digits][] = [
                $name,
                $match[2],
                $entry->getPathname(),
            ];
        }

        ksort($candidates);
        $files = [];

        foreach ($candidates as $version => $named) {
            if (1 < count($named)) {
                $names = [];

                foreach ($named as [$name]) {
                    $names[] = $name;
                }

                $last = $names[array_key_last($names)];
                unset($names[array_key_last($names)]);
                $problems[] = sprintf(
                    '%s%s and %s share version %d.',
                    implode(', ', $names),
                    1 < count($names) ? ',' : '',
                    $last,
                    $version,
                );
            }

            [$name, $description, $path] = $named[0];
            $statements = null;
            $sql = @file_get_contents($path);

            if (false === $sql) {
                $problems[] = sprintf('%s cannot be read.', $name);
            } elseif (1 !== preg_match('//u', $sql)) {
                $problems[] = sprintf('%s is not UTF-8.', $name);
            } else {
                try {
                    $split = SqlSplitter::split($sql);
                } catch (InvalidMigrationFileException $exception) {
                    $split = null;
                    $problems[] = sprintf('%s, %s', $name, $exception->getMessage());
                }

                if ([] === $split) {
                    $problems[] = sprintf('%s holds no statement.', $name);
                } elseif (null !== $split) {
                    $refused = false;

                    foreach ($split as $position => $statement) {
                        $words = SessionStatementGuard::refusal($statement->sql);

                        if (null !== $words) {
                            $refused = true;
                            $problems[] = sprintf(
                                '%s, statement %d at line %d: %s changes the session, which a resumed file would'
                                . ' lose; each statement must stand on its own.',
                                $name,
                                $position + 1,
                                $statement->line,
                                $words,
                            );
                        }
                    }

                    $statements = $refused ? null : $split;
                }
            }

            $files[$version] = new MigrationFile($version, $description, $name, $statements);
        }

        return new MigrationFiles($files, $problems);
    }
}
