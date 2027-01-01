<p align="right">
  <a href="README.md">English</a> | <strong>中文文档</strong>
</p>

# SuperKernel MySQL Migration

`super-kernel/mysql-migration` 把 SuperKernel 应用的数据库结构迁移应用到 MySQL：SQL 文件按版本顺序各执行一次，由控制台命令执行并记录它们执行的每一条语句。

## 安装

```bash
composer require super-kernel/mysql-migration
```

本包基于 `super-kernel/mysql`，SKERNEL 会把它需要的 `pdo_mysql` 和 Swoole 扩展构建进项目的 PHP；本包通过 `super-kernel/command` 注册命令。它需要 MySQL 8.0.19 或更高版本，即 `super-kernel/mysql` 所要求的服务器；从 MySQL 8.0 起，修改数据库结构的 InnoDB 语句要么完整生效，要么完全不生效。

## 提供的能力

- `MysqlMigrationConfig` 条目，每套迁移一个，指明执行迁移的 `MysqlConfig` 条目、迁移文件所在的目录和历史表。
- 命令 `mysql:migration:run`、`mysql:migration:status` 和 `mysql:migration:repair`，它们在 `skernel package` 构建的二进制程序中同样可用，迁移文件就在程序内部。
- 每个文件可以包含多条语句的 SQL 文件，按 `mysql` 客户端的规则拆分，包括 `DELIMITER`。
- 一张历史表，逐条记录每个文件已生效的语句及其 SHA-256 校验和，因此失败的文件在失败的语句改正之后，会从这条语句继续执行。
- 一把命名锁，让第二次运行等待第一次运行结束；以及一个较短的 `lock_wait_timeout`，避免一条语句因等待元数据锁而让其他查询排在它后面。
- 在执行任何语句之前拒绝以下情况：生效之后被修改的文件、已记录但不见了的文件、版本低于已执行版本的待执行文件，以及命名不合规的文件。

它不提供：

- 用 PHP 编写的迁移，或回滚迁移；
- 乱序执行文件、迁移到指定版本、试运行或基线；
- 改变会话的语句，例如 `SET`、`USE` 或 `START TRANSACTION`；
- MySQL 8.0.19 及以上版本以外的数据库服务器；
- 在服务启动时执行迁移：只有这些命令会执行迁移。

## 快速开始

在一个由 `super-kernel/skeleton` 创建、已安装 `super-kernel/mysql-migration` 的应用中，假设 MySQL 为可以修改数据库结构的用户 `app_migrator` 提供数据库 `app`，先为迁移声明一个 MySQL 条目。将它保存为 `src/Config/MysqlConfigurations.php`，或者把这个方法加到已经声明了 MySQL 条目的类中：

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

声明迁移。将它保存为 `src/Config/MysqlMigrationConfigurations.php`：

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

编写第一个迁移。将它保存为 `migrations/1_create_notes.sql`：

```sql
CREATE TABLE notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    body TEXT NOT NULL
);

INSERT INTO notes (body) VALUES ('Hello from a migration');
```

执行迁移并查看结果：

```bash
skernel run mysql:migration:run
skernel run mysql:migration:status
```

第一条命令输出：

```text
Migrating database app: 1 file pending.
 1_create_notes.sql  2 statements  done in 0.03 s
Database app is at version 1.
```

第二条命令输出：

```text
MySQL migrations of database app (table super_kernel_migrations)

Version Description  State   Finished at
1       create_notes applied 2026-12-19 08:59:47
```

`skernel package` 构建的二进制程序可以运行同样的命令，例如 `./target/skeleton mysql:migration:run`，使用的是构建时打包进去的迁移文件。

## 公开接口

| 名称 | 类别 | 用途 |
| --- | --- | --- |
| `SuperKernel\MysqlMigration\Config\MysqlMigrationConfig` | 类 | 一套迁移：`connection` 是执行这些迁移的 `MysqlConfig` 条目的名称；`directory` 默认为 `migrations`，相对于项目根目录；`table` 是历史表，默认为 `super_kernel_migrations`；`lockWaitTimeout` 默认为 10 秒。 |
| `SuperKernel\Attribute\Configuration` | 注解 | 声明 `MysqlMigrationConfig` 条目的来源类，并标记每个返回条目的方法，用 `default: true` 标记默认条目。 |
| `SuperKernel\Contract\MultipleConfigInterface` | 接口 | 由该来源类实现。 |
| `mysql:migration:run [name]` | 命令 | 执行指定条目（或默认条目）的待执行文件，并从失败处继续执行失败的文件。 |
| `mysql:migration:status [name]` | 命令 | 显示每个文件的状态，不向 MySQL 写入任何内容。 |
| `mysql:migration:repair [name] --applied` 或 `--not-applied` | 命令 | 记录运行中断时正在执行的那条语句是否已经生效。 |
| `<version>_<description>.sql` | 文件 | 一个迁移：版本是正整数，也可以是时间戳；描述由字母、数字、`_` 或 `-` 组成。 |

## 需要了解的行为

- 文件按版本顺序各执行一次。在执行任何语句之前，如果某个文件在其语句生效后被修改、某个已记录的文件不见了或被改名、某个待执行文件的版本低于已执行的最高版本、两个文件版本相同、某个 `.sql` 文件命名不合规，或者目录中有子目录，`run` 都会拒绝运行，输出这些问题并以状态 1 退出。语句之间的注释和空行可以修改，语句本身不可以。
- 引号和注释之外的 `;` 结束一条语句；位于语句之间的 `DELIMITER` 行会为存储过程和触发器的语句体更换分隔符，与 `mysql` 客户端相同。注释不会发送给服务器，`/*! */` 和 `/*+ */` 除外。文件按 UTF-8 读取，换行符的差异不影响结果。
- 语句失败会让运行以状态 1 结束，该文件被记录为在这条语句处失败。改正这条语句或之后的语句后，下一次运行会从这里继续；它之前的语句必须保持不变。
- 在连接断开或语句超时之后，如果无法确定某条语句是否已经生效，`run` 会拒绝这个文件，直到 `mysql:migration:repair --applied` 或 `--not-applied` 记录了数据库中的实际情况。
- 迁移按其 MySQL 条目的设置执行，包括 `statementTimeout`；条目设置了语句超时时，命令会给出提示。请为迁移单独声明一个条目，使用可以修改数据库结构的用户，并且不设语句超时。
- 运行期间，MySQL 的 `lock_wait_timeout` 等于条目的 `lockWaitTimeout`，因此一条语句等待元数据锁的时间超过它时会失败，而不是让这张表上之后的所有查询都排在它后面；运行结束后这项设置会被恢复。
- 第二次运行会不限时地等待第一次运行结束，并输出 `Another migration run holds the lock of app; waiting.`；有运行正在进行时，`repair` 会拒绝执行。
- 当 `run` 会拒绝运行时，`status` 以状态 1 退出，否则以 0 退出，存在待执行文件时也是 0。
- 服务器版本低于 MySQL 8.0.19 或者是 MariaDB 时，会抛出 `SuperKernel\MysqlMigration\Exception\MysqlMigrationException`，消息为 `MySQL migrations need MySQL 8.0.19 or later; the server reports 8.0.18.`。没有声明条目时，命令会抛出 `SuperKernel\Config\Exception\ConfigurationNotFoundException`，消息为 `No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].`；条目设置无效，或者它的 MySQL 条目不存在或没有指定数据库时，会抛出 `SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException`。
- 命令和配置条目从构建元数据中发现：添加、删除或修改条目之后，请重新运行 `skernel build`，或者用会先构建的 `skernel run` 启动。迁移文件在命令运行时读取，因此新增文件不需要重新构建，但打包后的二进制程序只包含构建时的文件。

## 文档

开发者文档介绍了配置、文件格式及其拆分规则、失败与修复、打包后的二进制程序以及不要这样做的事项：[SuperKernel MySQL Migration](https://github.com/super-kernel/.github/blob/main/docs/zh-CN/components/mysql-migration.md)。

## 许可证

基于 MIT 许可证发布，详见 [LICENSE](LICENSE)。
