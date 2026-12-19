<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\MysqlMigration\Constants\EntryState;
use SuperKernel\MysqlMigration\Constants\MigrationState;
use SuperKernel\MysqlMigration\File\Checksum;
use SuperKernel\MysqlMigration\File\MigrationFile;
use SuperKernel\MysqlMigration\File\MigrationFiles;
use SuperKernel\MysqlMigration\File\Statement;
use SuperKernel\MysqlMigration\History\MigrationRecord;
use SuperKernel\MysqlMigration\Plan\MigrationPlan;
use SuperKernel\MysqlMigration\Plan\MigrationPlanner;
use SuperKernel\MysqlMigration\Plan\PlanEntry;

use function array_map;
use function array_values;
use function count;
use function sprintf;

final class MigrationPlannerTest extends TestCase
{
    public function testFilesWithoutRecordsArePending(): void
    {
        $plan = $this->plan([
            $this->file(1, 'create_notes', [
                'CREATE TABLE notes (id INT)',
            ]),
            $this->file(2, 'add_tags', [
                'ALTER TABLE notes ADD COLUMN tags JSON',
            ]),
        ], []);

        self::assertSame([], $plan->problems);
        self::assertSame([
            1 => EntryState::Pending,
            2 => EntryState::Pending,
        ], $this->states($plan));
        self::assertCount(2, $plan->pending());
        self::assertNull($plan->version());
    }

    public function testAppliedFilesMatchTheirRecords(): void
    {
        $first = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
        ]);
        $second = $this->file(2, 'add_tags', [
            'ALTER TABLE notes ADD COLUMN tags JSON',
        ]);

        $plan = $this->plan([
            $first,
            $second,
        ], [
            $this->record($first, MigrationState::Applied, 1),
        ]);

        self::assertSame([], $plan->problems);
        self::assertSame([
            1 => EntryState::Applied,
            2 => EntryState::Pending,
        ], $this->states($plan));
        self::assertSame([
            2,
        ], array_map(static fn(PlanEntry $entry): int => $entry->version, $plan->pending()));
        self::assertSame(1, $plan->version());
    }

    public function testAPendingFileBelowAnAppliedVersionIsRefused(): void
    {
        $first = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
        ]);
        $third = $this->file(3, 'add_index', [
            'CREATE INDEX notes_id ON notes (id)',
        ]);

        $plan = $this->plan([
            $first,
            $this->file(2, 'add_tags', [
                'ALTER TABLE notes ADD COLUMN tags JSON',
            ]),
            $third,
        ], [
            $this->record($first, MigrationState::Applied, 1),
            $this->record($third, MigrationState::Applied, 1),
        ]);

        self::assertSame(
            [
                '2_add_tags.sql is pending, but version 3 is already applied; give it a version above 3.',
            ],
            $plan->problems,
        );
    }

    public function testAFileThatChangedAfterItsStatementsTookEffectIsRefused(): void
    {
        $applied = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
        ]);
        $edited = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id BIGINT)',
        ]);
        $extended = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
            'DROP TABLE notes',
        ]);
        $renamed = $this->file(1, 'make_notes', [
            'CREATE TABLE notes (id INT)',
        ]);
        $record = $this->record($applied, MigrationState::Applied, 1);
        $changed = '1_create_notes.sql changed after its statements took effect; restore it, and change the schema with'
            . ' a new migration instead.';

        self::assertSame([
            $changed,
        ], $this->plan([
            $edited,
        ], [
            $record,
        ])->problems);
        self::assertSame([
            $changed,
        ], $this->plan([
            $extended,
        ], [
            $record,
        ])->problems);
        self::assertSame(
            [
                '1_make_notes.sql was recorded as create_notes; restore its name.',
            ],
            $this->plan([
                $renamed,
            ], [
                $record,
            ])->problems,
        );
        self::assertSame([
            1 => EntryState::Changed,
        ], $this->states($this->plan([
            $edited,
        ], [
            $record,
        ])));
    }

    public function testARecordedFileThatIsGoneIsRefused(): void
    {
        $plan = $this->plan([], [
            $this->record(
                $this->file(2, 'add_tags', [
                    'ALTER TABLE notes ADD COLUMN tags JSON',
                ]),
                MigrationState::Applied,
                1,
            ),
        ]);

        self::assertSame([
            'Version 2 (add_tags) is recorded, but its file is missing; restore it.',
        ], $plan->problems);
        self::assertSame([
            2 => EntryState::Missing,
        ], $this->states($plan));
    }

    public function testAFailedFileResumesWhileItsAppliedStatementsStayUnchanged(): void
    {
        $corrected = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
            'INSERT INTO notes (id) VALUES (1)',
        ]);
        $record = new MigrationRecord(
            1,
            'create_notes',
            MigrationState::Failed,
            1,
            Checksum::of($corrected->statements ?? [], 1),
            'Unknown column',
            '2026-12-19 10:00:00.000000',
            null,
        );

        $plan = $this->plan([
            $corrected,
        ], [
            $record,
        ]);

        self::assertSame([], $plan->problems);
        self::assertSame([
            1 => EntryState::Failed,
        ], $this->states($plan));
        self::assertCount(1, $plan->pending());
    }

    public function testAStatementOfUnknownOutcomeWaitsForARepair(): void
    {
        $file = $this->file(3, 'add_flags', [
            'ALTER TABLE notes ADD COLUMN flag INT',
            'ALTER TABLE notes ADD COLUMN mark INT',
        ]);
        $record = $this->record($file, MigrationState::Running, 1);

        $plan = $this->plan([
            $file,
        ], [
            $record,
        ]);

        self::assertSame([
            '3_add_flags.sql stopped during statement 2 of 2; whether it took effect is unknown. Check the database,'
            . ' then record it with mysql:migration:repair --applied or --not-applied.',
        ], $plan->problems);
        self::assertSame([
            3 => EntryState::Interrupted,
        ], $this->states($plan));
        self::assertSame([], $plan->pending());

        $inProgress = MigrationPlanner::plan(new MigrationFiles([
            3 => $file,
        ], []), [
            3 => $record,
        ], true);

        self::assertSame([], $inProgress->problems);
        self::assertSame([
            3 => EntryState::Running,
        ], $this->states($inProgress));
    }

    public function testARunningFileWhoseStatementsAllTookEffectResumesToFinish(): void
    {
        $file = $this->file(1, 'create_notes', [
            'CREATE TABLE notes (id INT)',
        ]);

        $plan = $this->plan([
            $file,
        ], [
            $this->record($file, MigrationState::Running, 1),
        ]);

        self::assertSame([], $plan->problems);
        self::assertSame([
            1 => EntryState::Failed,
        ], $this->states($plan));
    }

    public function testAnInvalidFileKeepsTheProblemsOfTheDirectory(): void
    {
        $plan = MigrationPlanner::plan(
            new MigrationFiles([
                1 => new MigrationFile(1, 'create_notes', '1_create_notes.sql', null),
            ], [
                '1_create_notes.sql, line 1: a quoted string is not closed.',
            ]),
            [],
            false,
        );

        self::assertSame([
            '1_create_notes.sql, line 1: a quoted string is not closed.',
        ], $plan->problems);
        self::assertSame([
            1 => EntryState::Invalid,
        ], $this->states($plan));
    }

    /** @param list<string> $statements */
    private function file(int $version, string $description, array $statements): MigrationFile
    {
        return new MigrationFile(
            $version,
            $description,
            sprintf('%d_%s.sql', $version, $description),
            array_map(static fn(string $sql): Statement => new Statement($sql, 1), $statements),
        );
    }

    private function record(MigrationFile $file, MigrationState $state, int $applied): MigrationRecord
    {
        return new MigrationRecord(
            $file->version,
            $file->description,
            $state,
            $applied,
            Checksum::of($file->statements ?? [], $applied),
            null,
            '2026-12-19 10:00:00.000000',
            MigrationState::Applied === $state && count($file->statements ?? []) === $applied
                ? '2026-12-19 10:00:01.000000'
                : null,
        );
    }

    /**
     * @param list<MigrationFile>   $files
     * @param list<MigrationRecord> $records
     */
    private function plan(array $files, array $records): MigrationPlan
    {
        $keyedFiles = [];

        foreach ($files as $file) {
            $keyedFiles[$file->version] = $file;
        }

        $keyedRecords = [];

        foreach ($records as $record) {
            $keyedRecords[$record->version] = $record;
        }

        return MigrationPlanner::plan(new MigrationFiles($keyedFiles, []), $keyedRecords, false);
    }

    /** @return array<int, EntryState> */
    private function states(MigrationPlan $plan): array
    {
        $states = [];

        foreach (array_values($plan->entries) as $entry) {
            $states[$entry->version] = $entry->state;
        }

        return $states;
    }
}
