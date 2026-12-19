<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

use function array_slice;
use function hash_final;
use function hash_init;
use function hash_update;
use function strlen;

/**
 * The SHA-256 checksum of the leading statements of a file, each preceded by its length in bytes and a colon, so that
 * comments and the text between statements do not count.
 *
 * @internal
 */
final class Checksum
{
    /**
     * @param list<Statement> $statements
     * @param int             $count      The number of leading statements to include
     *
     * @return non-empty-string 64 lowercase hexadecimal digits
     */
    public static function of(array $statements, int $count): string
    {
        $context = hash_init('sha256');

        foreach (array_slice($statements, 0, $count) as $statement) {
            hash_update($context, strlen($statement->sql) . ':' . $statement->sql);
        }

        return hash_final($context);
    }
}
