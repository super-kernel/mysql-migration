<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use LogicException;
use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlExceptionInterface;
use SuperKernel\MysqlMigration\Config\MigrationTarget;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use SuperKernel\MysqlMigration\File\MigrationFiles;
use SuperKernel\MysqlMigration\History\HistoryTable;
use SuperKernel\MysqlMigration\Plan\MigrationPlanner;
use Symfony\Component\Console\Output\OutputInterface;

use function array_key_last;
use function array_map;
use function count;
use function max;
use function sprintf;
use function str_pad;
use function strlen;

/**
 * Applies the pending files of a set of migrations under its lock, after checking that none of them conflicts with
 * the history.
 *
 * @internal
 */
final class MigrationRun
{
    /**
     * @return int 0 when every pending file took effect, 1 when a problem or a statement stopped the run
     *
     * @throws MysqlExceptionInterface When MySQL fails outside the statements of the files
     * @throws MysqlMigrationException When the server is not MySQL 8.0.19 or later, or the lock cannot be taken
     * @throws LogicException          When a pending entry has no file
     */
    public static function execute(
        Database        $database,
        MigrationTarget $target,
        MigrationFiles  $files,
        OutputInterface $output,
        OutputInterface $errors,
    ): int
    {
        ServerVersion::assert($database);
        $notice = TimeoutNotice::text($target->config->connection, $target->mysql);

        if (null !== $notice) {
            $errors->writeln($notice);
        }

        $schema = $target->schema;
        $lock = new MigrationLock($database, MigrationLock::name($schema, $target->config->table));
        $lock->acquire(static function () use ($output, $schema): void {
            $output->writeln(sprintf('Another migration run holds the lock of %s; waiting.', $schema));
        });

        try {
            return self::migrate($database, $target, $files, $output, $errors);
        } finally {
            try {
                $lock->release();
            } catch (MysqlExceptionInterface) {
                // A timeout or a lost link closed the connection, and the server released the lock with it.
            }
        }
    }

    /**
     * Applies the pending files under the lock, with the run's lock wait timeout for the session.
     *
     * @return int 0 when every pending file took effect, 1 when a problem or a statement stopped the run
     *
     * @throws MysqlExceptionInterface When MySQL fails outside the statements of the files
     * @throws LogicException          When a pending entry has no file
     */
    private static function migrate(
        Database        $database,
        MigrationTarget $target,
        MigrationFiles  $files,
        OutputInterface $output,
        OutputInterface $errors,
    ): int
    {
        $schema = $target->schema;
        $previous = LockWaitTimeout::apply($database, $target->config->lockWaitTimeout);

        try {
            $history = new HistoryTable($database, $schema, $target->config->table);
            $history->create();
            $plan = MigrationPlanner::plan($files, $history->records(), false);

            if ([] !== $plan->problems) {
                foreach ($plan->problems as $problem) {
                    $errors->writeln($problem);
                }

                return 1;
            }

            $pending = $plan->pending();

            if ([] === $pending) {
                $version = $plan->version();
                $output->writeln(null === $version
                    ? sprintf('Database %s has no migrations to apply.', $schema)
                    : sprintf('Database %s is at version %d; nothing to migrate.', $schema, $version));

                return 0;
            }

            $total = count($pending);
            $output->writeln(sprintf(
                'Migrating database %s: %d %s pending.',
                $schema,
                $total,
                1 === $total ? 'file' : 'files',
            ));
            $lines = [];

            foreach ($pending as $entry) {
                $count = count($entry->file?->statements ?? []);
                $applied = $entry->record?->applied ?? 0;
                $lines[] = [
                    $entry->file?->name ?? '',
                    match (true) {
                        0 === $applied    => sprintf('%d %s', $count, 1 === $count ? 'statement' : 'statements'),
                        $applied < $count => sprintf('resumed at statement %d of %d', $applied + 1, $count),
                        default           => 'every statement applied',
                    },
                ];
            }

            $nameWidth = max(array_map(static fn(array $line): int => strlen($line[0]), $lines));
            $labelWidth = max(array_map(static fn(array $line): int => strlen($line[1]), $lines));

            foreach ($pending as $position => $entry) {
                [$name, $label] = $lines[$position];
                $line = sprintf(' %s  %s  ', str_pad($name, $nameWidth), str_pad($label, $labelWidth));

                if (!FileRun::apply($database, $history, $entry, $output, $errors, $line)) {
                    return 1;
                }
            }

            $output->writeln(sprintf(
                'Database %s is at version %d.',
                $schema,
                $pending[array_key_last($pending)]->version,
            ));

            return 0;
        } finally {
            try {
                LockWaitTimeout::restore($database, $previous);
            } catch (MysqlExceptionInterface) {
                // A timeout or a lost link closed the connection, and the setting ended with it.
            }
        }
    }
}
