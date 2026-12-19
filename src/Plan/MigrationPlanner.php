<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Plan;

use SuperKernel\MysqlMigration\Constants\EntryState;
use SuperKernel\MysqlMigration\Constants\MigrationState;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\File\MigrationFiles;
use SuperKernel\MysqlMigration\History\MigrationRecord;

use function array_keys;
use function array_unique;
use function count;
use function max;
use function sort;
use function sprintf;

/**
 * Compares the files of a directory with their records and finds what keeps a run from starting: a file that
 * changed after its statements took effect, a recorded file that is missing, a file below an applied version, and a
 * file whose run stopped during a statement.
 *
 * @internal
 */
final class MigrationPlanner
{
    /**
     * @param array<int, MigrationRecord> $records The records keyed by version
     * @param bool                        $running Whether a run in progress holds the lock, so that a running record
     *                                             is its file and not an interrupted one
     */
    public static function plan(MigrationFiles $files, array $records, bool $running): MigrationPlan
    {
        $problems = $files->problems;
        $highest = null;

        foreach ($records as $record) {
            if (MigrationState::Applied === $record->state) {
                $highest = max($highest ?? 0, $record->version);
            }
        }

        $versions = array_unique([
            ...array_keys($files->files),
            ...array_keys($records),
        ]);
        sort($versions);
        $entries = [];

        foreach ($versions as $version) {
            $file = $files->files[$version] ?? null;
            $record = $records[$version] ?? null;
            $statements = $file?->statements;

            if (null === $file) {
                if (null !== $record) {
                    $problems[] = sprintf(
                        'Version %d (%s) is recorded, but its file is missing; restore it.',
                        $version,
                        $record->description,
                    );
                    $entries[] = new PlanEntry($version, $record->description, EntryState::Missing, null, $record);
                }

                continue;
            }

            if (null === $statements) {
                $entries[] = new PlanEntry($version, $file->description, EntryState::Invalid, $file, $record);

                continue;
            }

            if (null === $record) {
                if (null !== $highest && $version < $highest) {
                    $problems[] = sprintf(
                        '%s is pending, but version %d is already applied; give it a version above %d.',
                        $file->name,
                        $highest,
                        $highest,
                    );
                }

                $entries[] = new PlanEntry($version, $file->description, EntryState::Pending, $file, null);

                continue;
            }

            $count = count($statements);

            if ($file->description !== $record->description) {
                $state = EntryState::Changed;
                $problems[] = sprintf('%s was recorded as %s; restore its name.', $file->name, $record->description);
            } elseif ($count < $record->applied
                || Checksum::of($statements, $record->applied) !== $record->checksum
                || (MigrationState::Applied === $record->state && $count !== $record->applied)) {
                $state = EntryState::Changed;
                $problems[] = sprintf(
                    '%s changed after its statements took effect; restore it, and change the schema with a new'
                    . ' migration instead.',
                    $file->name,
                );
            } elseif (MigrationState::Applied === $record->state) {
                $state = EntryState::Applied;
            } elseif (MigrationState::Running === $record->state && $record->applied < $count) {
                $state = $running ? EntryState::Running : EntryState::Interrupted;

                if (!$running) {
                    $problems[] = sprintf(
                        '%s stopped during statement %d of %d; whether it took effect is unknown. Check the database,'
                        . ' then record it with mysql:migration:repair --applied or --not-applied.',
                        $file->name,
                        $record->applied + 1,
                        $count,
                    );
                }
            } else {
                // A failed file, or a running one whose every statement took effect, resumes and finishes.
                $state = $running && MigrationState::Running === $record->state
                    ? EntryState::Running
                    : EntryState::Failed;
            }

            $entries[] = new PlanEntry($version, $file->description, $state, $file, $record);
        }

        return new MigrationPlan($entries, $problems);
    }
}
