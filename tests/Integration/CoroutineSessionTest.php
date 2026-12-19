<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\Mysql\Database;
use SuperKernel\Mysql\Factory\MysqlFactory;
use SuperKernel\Mysql\Pool\MysqlPool;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\Tests\Fixture\ConfigurationRegistry;
use SuperKernel\MysqlMigration\Tests\Support\MysqlServer;
use Swoole\Coroutine;
use Swoole\Runtime;
use Throwable;

use const SWOOLE_HOOK_ALL;
use const SWOOLE_HOOK_TCP;
use const SWOOLE_HOOK_UNIX;

final class CoroutineSessionTest extends TestCase
{
    /** @throws Throwable When the session fails */
    public function testTheWorkHooksOnlyTheSocketsAndTheHooksAreRestored(): void
    {
        $session = $this->session();
        $before = Coroutine::getOptions()['hook_flags'] ?? SWOOLE_HOOK_ALL;
        $hooks = null;

        $status = $session->run('migration', static function (Database $database) use (&$hooks): int {
            $hooks = Runtime::getHookFlags();

            return (int) $database->scalar('SELECT 7');
        });

        self::assertSame(7, $status);
        self::assertSame(SWOOLE_HOOK_TCP | SWOOLE_HOOK_UNIX, $hooks);
        self::assertSame($before, Coroutine::getOptions()['hook_flags'] ?? SWOOLE_HOOK_ALL);
    }

    /** @throws Throwable When the session fails other than expected */
    public function testAFailureOfTheWorkReachesTheCommand(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The work failed.');

        $this->session()->run('migration', static function (): int {
            throw new RuntimeException('The work failed.');
        });
    }

    private function session(): CoroutineSession
    {
        $mysql = new MysqlOptionLoader(new ConfigurationRegistry([
            MysqlConfig::class => [
                'migration' => MysqlServer::config(),
            ],
        ]));
        $pool = new MysqlPool();

        return new CoroutineSession(new MysqlFactory($pool, $mysql), $pool);
    }
}
