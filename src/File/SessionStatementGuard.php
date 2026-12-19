<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

use function array_map;
use function array_slice;
use function in_array;
use function preg_match_all;
use function preg_replace;
use function str_starts_with;
use function strtoupper;
use function substr;

/**
 * Finds the statements that change the session or its transaction, which a migration file that resumes at a later
 * statement would no longer have.
 *
 * @internal
 */
final class SessionStatementGuard
{
    /** Statements whose first word alone changes the session, a transaction, or a lock */
    private const array SESSION_WORDS = [
        'BEGIN',
        'COMMIT',
        'EXECUTE',
        'HANDLER',
        'LOCK',
        'PREPARE',
        'ROLLBACK',
        'SAVEPOINT',
        'UNLOCK',
        'USE',
        'XA',
    ];

    /** The words after SET that change the server or an account instead of the session */
    private const array SERVER_SET_WORDS = [
        'DEFAULT',
        'GLOBAL',
        'PASSWORD',
        'PERSIST',
        'PERSIST_ONLY',
    ];

    /** @return string|null The words that make the statement change the session, such as START TRANSACTION, or null */
    public static function refusal(string $sql): ?string
    {
        // A statement that mysqldump writes into a /*! comment starts inside it.
        $text = preg_replace('/\A\/\*![0-9]*/', '', $sql) ?? $sql;
        preg_match_all('/[A-Za-z_@][A-Za-z0-9_@.$]*/', substr($text, 0, 256), $matches);
        $words = array_map(strtoupper(...), array_slice($matches[0], 0, 2));
        $first = $words[0] ?? '';
        $second = $words[1] ?? '';
        $serverSet = in_array($second, self::SERVER_SET_WORDS, true)
            || str_starts_with($second, '@@GLOBAL.')
            || str_starts_with($second, '@@PERSIST');

        return match (true) {
            'START' === $first && 'TRANSACTION' === $second                         => 'START TRANSACTION',
            'RELEASE' === $first && 'SAVEPOINT' === $second                         => 'RELEASE SAVEPOINT',
            ('DEALLOCATE' === $first || 'DROP' === $first) && 'PREPARE' === $second => $first . ' PREPARE',
            ('CREATE' === $first || 'DROP' === $first) && 'TEMPORARY' === $second   => $first . ' TEMPORARY TABLE',
            'SET' === $first                                                        => $serverSet ? null : 'SET',
            in_array($first, self::SESSION_WORDS, true)                             => $first,
            default                                                                 => null,
        };
    }
}
