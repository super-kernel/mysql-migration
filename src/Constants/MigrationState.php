<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Constants;

/**
 * The state of a migration file that the history table records.
 *
 * @internal the values that the history table stores; it is not part of the API
 */
enum MigrationState: string
{
    /** A run applies the file, or a run stopped during one of its statements. */
    case Running = 'running';

    /** The file stopped at a statement, which failed or which a repair recorded, and the next run resumes there. */
    case Failed = 'failed';

    /** Every statement of the file took effect. */
    case Applied = 'applied';
}
