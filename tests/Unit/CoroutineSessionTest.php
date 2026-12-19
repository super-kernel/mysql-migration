<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\Mysql\Factory\MysqlFactory;
use SuperKernel\Mysql\Pool\MysqlPool;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\Exception\MysqlMigrationException;
use SuperKernel\MysqlMigration\Tests\Fixture\ConfigurationRegistry;
use Throwable;

use function Swoole\Coroutine\run;

final class CoroutineSessionTest extends TestCase
{
    public function testTheCommandsRefuseToRunInACoroutine(): void
    {
        $pool = new MysqlPool();
        $session = new CoroutineSession(
            new MysqlFactory($pool, new MysqlOptionLoader(new ConfigurationRegistry())),
            $pool,
        );
        $failure = null;
        $ran = false;

        run(static function () use ($session, &$failure, &$ran): void {
            try {
                $session->run('migration', static function () use (&$ran): int {
                    $ran = true;

                    return 0;
                });
            } catch (Throwable $exception) {
                $failure = $exception;
            }
        });

        self::assertFalse($ran);
        self::assertInstanceOf(MysqlMigrationException::class, $failure);
        self::assertSame(
            'The MySQL migration commands need a coroutine scheduler of their own and cannot run in a coroutine.',
            $failure->getMessage(),
        );
    }
}
