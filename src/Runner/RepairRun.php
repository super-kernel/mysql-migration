<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlExceptionInterface;
use SuperKernel\MysqlMigration\Config\MigrationTarget;
use SuperKernel\MysqlMigration\Constants\MigrationState;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\File\MigrationFiles;
use SuperKernel\MysqlMigration\History\HistoryTable;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function sprintf;

/**
 * Records whether the statement that a run stopped during took effect, so that the next run continues after it or
 * with it.
 *
 * @internal
 */
final class RepairRun
{
    /**
     * @param bool $applied Whether the statement took effect
     *
     * @return int 0 when the outcome is recorded, 1 when a run holds the lock or nothing can be repaired
     *
     * @throws MysqlExceptionInterface When MySQL fails
     * @throws MysqlMigrationException When the server is not MySQL 8.0.19 or later, or a record is unreadable
     */
    public static function execute(
        Database        $database,
        MigrationTarget $target,
        MigrationFiles  $files,
        bool            $applied,
        OutputInterface $output,
        OutputInterface $errors,
    ): int
    {
        ServerVersion::assert($database);
        $schema = $target->schema;
        $table = $target->config->table;
        $lock = new MigrationLock($database, MigrationLock::name($schema, $table));

        // A run in progress is in the middle of its statement; repairing it would record a guess.
        if (!$lock->tryAcquire()) {
            $errors->writeln(sprintf('A migration run of database %s is in progress; repair after it ends.', $schema));

            return 1;
        }

        try {
            $history = new HistoryTable($database, $schema, $table);
            $record = null;

            foreach ($history->exists() ? $history->records() : [] as $candidate) {
                if (MigrationState::Running === $candidate->state) {
                    $record = $candidate;

                    break;
                }
            }

            if (null === $record) {
                $errors->writeln(sprintf(
                    'Nothing to repair: no migration of database %s stopped during a statement.',
                    $schema,
                ));

                return 1;
            }

            $statement = $record->applied + 1;
            $file = $files->files[$record->version] ?? null;
            $statements = $file?->statements;

            if (null === $file || null === $statements) {
                $errors->writeln(sprintf(
                    'Version %d (%s) stopped during statement %d, but its file is missing or invalid; restore it before'
                    . ' repairing.',
                    $record->version,
                    $record->description,
                    $statement,
                ));

                return 1;
            }

            $count = count($statements);

            if ($file->description !== $record->description
                || $count < $record->applied
                || Checksum::of($statements, $record->applied) !== $record->checksum) {
                $errors->writeln(sprintf(
                    '%s changed since statement %d started; restore it before repairing.',
                    $file->name,
                    $statement,
                ));

                return 1;
            }

            if ($count === $record->applied) {
                $errors->writeln(sprintf(
                    'Nothing to repair: every statement of %s took effect; run the migrations to finish it.',
                    $file->name,
                ));

                return 1;
            }

            if ($applied) {
                $history->settle(
                    $record->version,
                    $statement,
                    Checksum::of($statements, $statement),
                    $statement === $count,
                );
                $output->writeln($statement === $count
                    ? sprintf('%s: statement %d recorded as applied; the file is applied.', $file->name, $statement)
                    : sprintf(
                        '%s: statement %d recorded as applied; the next run continues at statement %d.',
                        $file->name,
                        $statement,
                        $statement + 1,
                    ));
            } else {
                $history->settle($record->version, $record->applied, $record->checksum, false);
                $output->writeln(sprintf(
                    '%s: statement %d recorded as not applied; the next run continues with it.',
                    $file->name,
                    $statement,
                ));
            }

            return 0;
        } finally {
            try {
                $lock->release();
            } catch (MysqlExceptionInterface) {
                // A lost link closed the connection, and the server released the lock with it.
            }
        }
    }
}
