<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\History;

use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Exception\MysqlQueryException;
use SuperKernel\MysqlMigration\Constants\MigrationState;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;

use function is_string;
use function preg_match;
use function sprintf;
use function str_replace;
use function strlen;
use function substr;

/**
 * The history table of one set of migrations, which records the progress of every file statement by statement.
 *
 * @internal
 */
final readonly class HistoryTable
{
    /** The table qualified with its database and quoted for SQL */
    private string $qualified;

    /**
     * @param string $schema The database of the MySQL item
     * @param string $table  The table name, which the configuration validated
     */
    public function __construct(private Database $database, private string $schema, private string $table)
    {
        $this->qualified = '`' . str_replace('`', '``', $schema) . '`.`' . $table . '`';
    }

    /** @throws MysqlQueryException When MySQL fails */
    public function exists(): bool
    {
        return 0 < (int) $this->database->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [
                $this->schema,
                $this->table,
            ],
        );
    }

    /** @throws MysqlQueryException When MySQL cannot create the table */
    public function create(): void
    {
        $this->database->execute(
            'CREATE TABLE IF NOT EXISTS ' . $this->qualified . ' ('
            . ' `version` BIGINT UNSIGNED NOT NULL PRIMARY KEY,'
            . ' `description` VARCHAR(255) NOT NULL,'
            . " `state` ENUM('running', 'failed', 'applied') NOT NULL,"
            . ' `applied` INT UNSIGNED NOT NULL,'
            . ' `checksum` CHAR(64) NOT NULL,'
            . ' `error` TEXT NULL,'
            . ' `started_at` DATETIME(6) NOT NULL,'
            . ' `finished_at` DATETIME(6) NULL'
            . ') ENGINE = InnoDB',
        );
    }

    /**
     * @return array<int, MigrationRecord> The records keyed by version, in version order
     *
     * @throws MysqlQueryException     When MySQL cannot read the table
     * @throws MysqlMigrationException When a record holds an unknown state
     */
    public function records(): array
    {
        $records = [];
        $rows = $this->database->select(
            'SELECT `version`, `description`, `state`, `applied`, `checksum`, `error`, `started_at`,'
            . ' `finished_at` FROM ' . $this->qualified . ' ORDER BY `version`',
        );

        foreach ($rows as $row) {
            $version = (int) $row['version'];
            $state = MigrationState::tryFrom((string) $row['state'])
                ?? throw new MysqlMigrationException(sprintf(
                    'The history table %s.%s records version %d in an unknown state.',
                    $this->schema,
                    $this->table,
                    $version,
                ));
            $error = $row['error'];
            $finishedAt = $row['finished_at'];
            $records[$version] = new MigrationRecord(
                $version,
                (string) $row['description'],
                $state,
                (int) $row['applied'],
                (string) $row['checksum'],
                is_string($error) ? $error : null,
                (string) $row['started_at'],
                is_string($finishedAt) ? $finishedAt : null,
            );
        }

        return $records;
    }

    /**
     * Records a file that a run starts to apply.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function begin(int $version, string $description, string $checksum): void
    {
        $this->database->execute(
            'INSERT INTO ' . $this->qualified . ' (`version`, `description`, `state`, `applied`, `checksum`,'
            . ' `started_at`) VALUES (?, ?, ?, 0, ?, CURRENT_TIMESTAMP(6))',
            [
                $version,
                $description,
                MigrationState::Running->value,
                $checksum,
            ],
        );
    }

    /**
     * Records that a run resumes a file that stopped at a statement.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function resume(int $version): void
    {
        $this->database->execute(
            'UPDATE ' . $this->qualified . ' SET `state` = ?, `error` = NULL WHERE `version` = ?',
            [
                MigrationState::Running->value,
                $version,
            ],
        );
    }

    /**
     * Records that the leading statements of a file took effect.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function advance(int $version, int $applied, string $checksum): void
    {
        $this->database->execute(
            'UPDATE ' . $this->qualified . ' SET `applied` = ?, `checksum` = ? WHERE `version` = ?',
            [
                $applied,
                $checksum,
                $version,
            ],
        );
    }

    /**
     * Records that the next statement of a file failed and that nothing of it took effect.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function fail(int $version, string $error): void
    {
        // A TEXT column holds 65535 bytes; the cut must not split a UTF-8 sequence.
        if (60000 < strlen($error)) {
            $error = substr($error, 0, 60000);

            while (1 !== preg_match('//u', $error)) {
                $error = substr($error, 0, -1);
            }
        }

        $this->database->execute(
            'UPDATE ' . $this->qualified . ' SET `state` = ?, `error` = ? WHERE `version` = ?',
            [
                MigrationState::Failed->value,
                $error,
                $version,
            ],
        );
    }

    /**
     * Records in one statement how far a file took effect without a failure, as a repair does: a complete file is
     * applied, and any other stops at its next statement.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function settle(int $version, int $applied, string $checksum, bool $complete): void
    {
        $this->database->execute(
            'UPDATE ' . $this->qualified . ' SET `state` = ?, `applied` = ?, `checksum` = ?, `error` = NULL,'
            . ' `finished_at` = ' . ($complete ? 'CURRENT_TIMESTAMP(6)' : 'NULL') . ' WHERE `version` = ?',
            [
                ($complete ? MigrationState::Applied : MigrationState::Failed)->value,
                $applied,
                $checksum,
                $version,
            ],
        );
    }

    /**
     * Records that every statement of a file took effect.
     *
     * @throws MysqlQueryException When MySQL fails
     */
    public function complete(int $version): void
    {
        $this->database->execute(
            'UPDATE ' . $this->qualified . ' SET `state` = ?, `error` = NULL, `finished_at` = CURRENT_TIMESTAMP(6)'
            . ' WHERE `version` = ?',
            [
                MigrationState::Applied->value,
                $version,
            ],
        );
    }
}
