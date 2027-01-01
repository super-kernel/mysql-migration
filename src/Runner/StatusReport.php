<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlExceptionInterface;
use SuperKernel\MysqlMigration\Config\MigrationTarget;
use SuperKernel\MysqlMigration\Constants\EntryState;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use SuperKernel\MysqlMigration\File\MigrationFiles;
use SuperKernel\MysqlMigration\History\HistoryTable;
use SuperKernel\MysqlMigration\Plan\MigrationPlanner;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function sprintf;
use function substr;

/**
 * Shows how the files of a set of migrations compare with their records, without writing to MySQL.
 *
 * @internal
 */
final class StatusReport
{
    /**
     * @return int 0 when the files agree with the history, pending files included, and 1 when a problem would keep a
     *             run from starting
     *
     * @throws MysqlExceptionInterface When MySQL fails
     * @throws MysqlMigrationException When the server is not MySQL 8.0.19 or later, or a record is unreadable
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
        $table = $target->config->table;
        $history = new HistoryTable($database, $schema, $table);
        $running = new MigrationLock($database, MigrationLock::name($schema, $table))->held();
        $plan = MigrationPlanner::plan($files, $history->exists() ? $history->records() : [], $running);
        $output->writeln(sprintf('MySQL migrations of database %s (table %s)', $schema, $table));

        if ($running) {
            $output->writeln('A migration run is in progress.');
        }

        if ([] === $plan->entries) {
            $output->writeln(sprintf('No migration files in %s.', $target->directory));
        } else {
            $rows = [];
            $notes = [];

            foreach ($plan->entries as $entry) {
                $record = $entry->record;
                $error = $record?->error;
                $next = ($record?->applied ?? 0) + 1;
                $position = sprintf('%d of %d', $next, count($entry->file?->statements ?? []));
                $rows[] = [
                    (string) $entry->version,
                    $entry->description,
                    match ($entry->state) {
                        EntryState::Applied     => 'applied',
                        EntryState::Pending     => 'pending',
                        EntryState::Failed      => (null === $error ? 'stopped at ' : 'failed at ') . $position,
                        EntryState::Interrupted => 'interrupted at ' . $position,
                        EntryState::Running     => 'running at ' . $position,
                        EntryState::Changed     => 'changed',
                        EntryState::Missing     => 'missing',
                        EntryState::Invalid     => 'invalid',
                    },
                    substr($record?->finishedAt ?? '', 0, 19),
                ];

                if (EntryState::Failed === $entry->state && null !== $error) {
                    $notes[] = sprintf('%s failed at statement %d: %s', $entry->file?->name, $next, $error);
                }
            }

            $output->writeln('');
            $view = new Table($output);
            $view->setStyle('compact');
            $view->setHeaders([
                'Version',
                'Description',
                'State',
                'Finished at',
            ]);
            $view->setRows($rows);
            $view->render();

            if ([] !== $notes) {
                $output->writeln('');

                foreach ($notes as $note) {
                    $output->writeln($note);
                }
            }
        }

        foreach ($plan->problems as $problem) {
            $errors->writeln($problem);
        }

        return [] === $plan->problems ? 0 : 1;
    }
}
