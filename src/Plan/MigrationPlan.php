<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Plan;

use SuperKernel\MysqlMigration\Constants\EntryState;

/**
 * The files and records of a set of migrations compared, with the problems that keep a run from starting.
 *
 * @internal
 */
final readonly class MigrationPlan
{
    /**
     * @param list<PlanEntry> $entries  Every version in order
     * @param list<string>    $problems What a run refuses to start with
     */
    public function __construct(public array $entries, public array $problems)
    {
    }

    /** @return list<PlanEntry> The files that a run applies or resumes, in order */
    public function pending(): array
    {
        $pending = [];

        foreach ($this->entries as $entry) {
            if (EntryState::Pending === $entry->state || EntryState::Failed === $entry->state) {
                $pending[] = $entry;
            }
        }

        return $pending;
    }

    /** @return int|null The highest version whose file is applied, or null when none is */
    public function version(): ?int
    {
        $version = null;

        foreach ($this->entries as $entry) {
            if (EntryState::Applied === $entry->state) {
                $version = $entry->version;
            }
        }

        return $version;
    }
}
