<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Runner;

use LogicException;
use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlQueryException;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\History\HistoryTable;
use SuperKernel\MysqlMigration\Plan\PlanEntry;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function count;
use function hrtime;
use function sprintf;

/**
 * Applies the statements of one migration file that are still to take effect, recording each before the next runs.
 *
 * @internal
 */
final class FileRun
{
    /**
     * @param string $line The start of the file's progress line, which the outcome completes
     *
     * @return bool Whether every statement of the file took effect
     *
     * @throws LogicException      When the entry has no file to apply
     * @throws MysqlQueryException When MySQL fails outside the file's statements
     */
    public static function apply(
        Database        $database,
        HistoryTable    $history,
        PlanEntry       $entry,
        OutputInterface $output,
        OutputInterface $errors,
        string          $line,
    ): bool
    {
        $file = $entry->file ?? throw new LogicException('Only a file with statements can be applied.');
        $statements = $file->statements ?? throw new LogicException('Only a file with statements can be applied.');
        $count = count($statements);
        $record = $entry->record;
        $output->write($line);
        $started = hrtime(true);

        if (null === $record) {
            $history->begin($file->version, $file->description, Checksum::of($statements, 0));
        } else {
            $history->resume($file->version);
        }

        for ($index = $record?->applied ?? 0; $index < $count; ++$index) {
            $statement = $statements[$index];

            try {
                $database->execute($statement->sql);
            } catch (Throwable $failure) {
                $output->writeln('');
                $number = $index + 1;

                if (StatementFailure::uncertain($failure)) {
                    $errors->writeln(sprintf(
                        '%s stopped during statement %d of %d, line %d: %s',
                        $file->name,
                        $number,
                        $count,
                        $statement->line,
                        $failure->getMessage(),
                    ));
                    $errors->writeln(sprintf(
                        'Whether statement %d took effect is unknown. Check the database, then record it with'
                        . ' mysql:migration:repair --applied or --not-applied.',
                        $number,
                    ));

                    return false;
                }

                $history->fail($file->version, $failure->getMessage());
                $errors->writeln(sprintf(
                    '%s failed at statement %d of %d, line %d: %s',
                    $file->name,
                    $number,
                    $count,
                    $statement->line,
                    $failure->getMessage(),
                ));
                $errors->writeln(match ($index) {
                    0 => 'No statement of it took effect. Correct it and run the migrations again.',
                    1 => 'Statement 1 of it is applied. Correct statement 2 or a later one and run the migrations'
                        . ' again; statement 1 must stay as it is.',
                    default => sprintf(
                        'Statements 1-%d of it are applied. Correct statement %d or a later one and run the migrations'
                        . ' again; statements 1-%d must stay as they are.',
                        $index,
                        $number,
                        $index,
                    ),
                });

                return false;
            }

            try {
                $history->advance($file->version, $index + 1, Checksum::of($statements, $index + 1));
            } catch (Throwable $failure) {
                $output->writeln('');
                $errors->writeln(sprintf(
                    '%s stopped after statement %d of %d, line %d, whose record failed: %s',
                    $file->name,
                    $index + 1,
                    $count,
                    $statement->line,
                    $failure->getMessage(),
                ));
                $errors->writeln(sprintf(
                    'Statement %d took effect; record it with mysql:migration:repair --applied.',
                    $index + 1,
                ));

                return false;
            }
        }

        $history->complete($file->version);
        $output->writeln(sprintf('done in %.2f s', (hrtime(true) - $started) / 1e9));

        return true;
    }
}
