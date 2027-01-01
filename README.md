<p align="right">
  <strong>English</strong> | <a href="README.zh-CN.md">中文文档</a>
</p>

# SuperKernel MySQL Migration

`super-kernel/mysql-migration` applies the schema migrations of a SuperKernel application to MySQL: SQL files that run once each, in the order of their versions, through console commands that record every statement they apply.

## Installation

```bash
composer require super-kernel/mysql-migration
```

The package builds on `super-kernel/mysql`, whose `pdo_mysql` and Swoole extensions SKERNEL builds into the project's PHP, and registers its commands through `super-kernel/command`. It needs MySQL 8.0.19 or later, the server that `super-kernel/mysql` requires; from MySQL 8.0 on, InnoDB statements that change the schema take effect completely or not at all.

## What it provides

- `MysqlMigrationConfig` items, one per set of migrations, that name the `MysqlConfig` item applying them, their directory, and their history table.
- The commands `mysql:migration:run`, `mysql:migration:status`, and `mysql:migration:repair`, which also work in a binary that `skernel package` builds, with the migrations inside it.
- SQL files of several statements each, split by the rules of the `mysql` client, `DELIMITER` included.
- A history table that records each file statement by statement with a SHA-256 checksum, so that a file that failed resumes at its failed statement once that is corrected.
- A named lock that makes a second run wait, and a short `lock_wait_timeout` that keeps a statement from queueing other queries behind a metadata lock.
- Refusal, before any statement runs, of a file that changed after it took effect, a recorded file that is missing, a pending file below an applied version, and a misnamed file.

It does not provide:

- migrations written in PHP, or down migrations;
- files out of order, a target version, a dry run, or a baseline;
- statements that change the session, such as `SET`, `USE`, or `START TRANSACTION`;
- database servers other than MySQL 8.0.19 or later;
- migrations when the service starts: only the commands apply them.

## Quick start

In an application created from `super-kernel/skeleton` with `super-kernel/mysql-migration` installed, and MySQL serving the database `app` to the user `app_migrator`, which may change its schema, declare a MySQL item for the migrations. Save it as `src/Config/MysqlConfigurations.php`, or add the method to the class that already declares your MySQL items:

```php
<?php

declare(strict_types=1);

namespace Src\Config;

use SuperKernel\Attribute\Configuration;
use SuperKernel\Contract\MultipleConfigInterface;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\Mysql\Factory\MysqlConnectionFactory;
use SuperKernel\Pool\Capacity\CoroutineCapacity;
use SuperKernel\Pool\Config\PoolOption;

#[Configuration(MysqlConfig::class)]
final class MysqlConfigurations implements MultipleConfigInterface
{
    #[Configuration]
    public function migration(): MysqlConfig
    {
        return new MysqlConfig(
            poolOption: new PoolOption(
                factory: new MysqlConnectionFactory(),
                capacity: new CoroutineCapacity(1),
            ),
            host: '127.0.0.1',
            port: 3306,
            database: 'app',
            username: 'app_migrator',
            password: 'secret',
        );
    }
}
```

Declare the migrations. Save it as `src/Config/MysqlMigrationConfigurations.php`:

```php
<?php

declare(strict_types=1);

namespace Src\Config;

use SuperKernel\Attribute\Configuration;
use SuperKernel\Contract\MultipleConfigInterface;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;

#[Configuration(MysqlMigrationConfig::class)]
final class MysqlMigrationConfigurations implements MultipleConfigInterface
{
    #[Configuration]
    public function primary(): MysqlMigrationConfig
    {
        return new MysqlMigrationConfig(connection: 'migration');
    }
}
```

Write the first migration. Save it as `migrations/1_create_notes.sql`:

```sql
CREATE TABLE notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    body TEXT NOT NULL
);

INSERT INTO notes (body) VALUES ('Hello from a migration');
```

Apply it and look at the result:

```bash
skernel run mysql:migration:run
skernel run mysql:migration:status
```

The first command prints:

```text
Migrating database app: 1 file pending.
 1_create_notes.sql  2 statements  done in 0.03 s
Database app is at version 1.
```

The second prints:

```text
MySQL migrations of database app (table super_kernel_migrations)

Version Description  State   Finished at
1       create_notes applied 2026-12-19 08:59:47
```

A binary that `skernel package` builds runs the same commands, such as `./target/skeleton mysql:migration:run`, with the migrations it was built with.

## Public surface

| Name | Kind | Purpose |
| --- | --- | --- |
| `SuperKernel\MysqlMigration\Config\MysqlMigrationConfig` | Class | One set of migrations: `connection`, the name of the `MysqlConfig` item that applies them; `directory`, `migrations` by default, relative to the project root; `table`, the history table, `super_kernel_migrations` by default; and `lockWaitTimeout`, 10 seconds by default. |
| `SuperKernel\Attribute\Configuration` | Attribute | Declares the source class of the `MysqlMigrationConfig` items and marks each method that returns one, with `default: true` for the default. |
| `SuperKernel\Contract\MultipleConfigInterface` | Interface | Implemented by that source class. |
| `mysql:migration:run [name]` | Command | Applies the pending files of the named item, or of the default item, and resumes a file that failed. |
| `mysql:migration:status [name]` | Command | Shows the state of every file without writing to MySQL. |
| `mysql:migration:repair [name] --applied` or `--not-applied` | Command | Records whether the statement that a run stopped during took effect. |
| `<version>_<description>.sql` | File | One migration: a positive integer version, which may be a timestamp, and a description of letters, digits, `_`, or `-`. |

## Behavior to know

- Files run once each, in the order of their versions. Before any statement runs, `run` refuses to start when a file changed after its statements took effect, a recorded file is missing or renamed, a pending file has a version below the highest applied one, two files share a version, a `.sql` file is misnamed, or the directory holds a subdirectory; it prints the problems and exits with status 1. Comments and blank lines between statements may change; the statements may not.
- A `;` outside quotes and comments ends a statement, and a `DELIMITER` line between statements changes the delimiter for routine and trigger bodies, as in the `mysql` client. Comments are not sent, except `/*! */` and `/*+ */`. Files are read as UTF-8, and their line endings do not count.
- A statement that fails stops the run with status 1, and the file is recorded as failed at that statement. Once that statement or a later one is corrected, the next run resumes there; the statements before it must stay as they are.
- When whether a statement took effect is unknown, after a lost connection or a statement timeout, `run` refuses the file until `mysql:migration:repair --applied` or `--not-applied` records what the database shows.
- Migrations run under the settings of their MySQL item, its `statementTimeout` included, and the commands warn when the item has one. Give migrations an item of their own, with a user that may change the schema and no statement timeout.
- During a run, MySQL's `lock_wait_timeout` is the item's `lockWaitTimeout`, so a statement that waits longer for a metadata lock fails instead of queueing every later query on its table; the setting is restored afterwards.
- A second run waits for the first without a limit and prints `Another migration run holds the lock of app; waiting.`; `repair` refuses while a run is in progress.
- `status` exits with status 1 when `run` would refuse to start, and with 0 otherwise, pending files included.
- A server older than MySQL 8.0.19, or MariaDB, raises `SuperKernel\MysqlMigration\Exception\MysqlMigrationException` with `MySQL migrations need MySQL 8.0.19 or later; the server reports 5.7.44.` Without a declared item, the commands raise `SuperKernel\Config\Exception\ConfigurationNotFoundException` with `No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].`, and an item with invalid settings, or whose MySQL item is missing or names no database, raises `SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException`.
- The commands and the configuration items are found in the build metadata: run `skernel build` again after adding, removing, or changing items, or start with `skernel run`, which builds first. Migration files are read when a command runs, so a new file needs no build, but a packaged binary holds the files that it was built with.

## Documentation

The developer documentation covers the configuration, the file format and its splitting rules, failures and repairs, packaged binaries, and what not to do: [SuperKernel MySQL Migration](https://github.com/super-kernel/.github/blob/main/docs/en/components/mysql-migration.md).

## License

Released under the MIT License. See [LICENSE](LICENSE).
