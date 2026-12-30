<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Constants;

/**
 * How a migration file and its record in the history table compare.
 *
 * @internal the runner and the status report classify files with it; it is not part of the API
 */
enum EntryState
{
    /** Every statement of the file took effect. */
    case Applied;

    /** The file has no record yet. */
    case Pending;

    /** The file stopped at a statement and resumes there. */
    case Failed;

    /** A run stopped during a statement of the file, and whether it took effect is unknown. */
    case Interrupted;

    /** A run in progress applies the file. */
    case Running;

    /** The file differs from what its record took effect with. */
    case Changed;

    /** The file has a record but is gone. */
    case Missing;

    /** The file cannot be read or split into statements, or it holds a statement that is refused. */
    case Invalid;
}
