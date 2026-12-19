<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Constants;

/** The state of a migration file that the history table records. */
enum MigrationState: string
{
    /** A run applies the file, or a run stopped during one of its statements. */
    case Running = 'running';

    /** The file stopped at a statement, which failed or which a repair recorded, and the next run resumes there. */
    case Failed = 'failed';

    /** Every statement of the file took effect. */
    case Applied = 'applied';
}
