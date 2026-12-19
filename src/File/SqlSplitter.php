<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

use SuperKernel\MysqlMigration\Exception\InvalidMigrationFileException;

use function preg_match;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function substr_compare;
use function substr_count;
use function trim;

/**
 * Splits a migration file into statements by the rules of the mysql client: a delimiter outside quotes and comments
 * ends a statement, a DELIMITER line between statements changes the delimiter, and comments are left out, except the
 * /*! and /*+ forms, which MySQL reads.
 *
 * @internal
 */
final class SqlSplitter
{
    /**
     * @return list<Statement> The statements in their order, each with the line where it starts
     *
     * @throws InvalidMigrationFileException When a quote or a comment is not closed, or a DELIMITER line is invalid
     */
    public static function split(string $sql): array
    {
        if (str_starts_with($sql, "\u{FEFF}")) {
            $sql = substr($sql, 3);
        }

        // A checkout with other line endings must yield the same statements and checksums.
        $sql = str_replace([
            "\r\n",
            "\r",
        ], "\n", $sql);
        $statements = [];
        $delimiter = ';';
        $buffer = '';
        // The line where the buffered statement starts, or 0 while the buffer holds no statement text.
        $start = 0;
        $line = 1;
        $lineStart = true;
        $length = strlen($sql);
        $index = 0;

        while ($index < $length) {
            if ($lineStart) {
                $lineStart = false;
                $end = strpos($sql, "\n", $index);
                $text = false === $end ? substr($sql, $index) : substr($sql, $index, $end - $index);

                if (1 === preg_match('/\A[ \t]*delimiter(?:[ \t]+(\S+))?[ \t]*\z/i', $text, $match)) {
                    if (0 !== $start) {
                        throw new InvalidMigrationFileException(sprintf(
                            'line %d: DELIMITER comes before the statement above it ends.',
                            $line,
                        ));
                    }

                    $next = $match[1] ?? '';

                    if ('' === $next || str_contains($next, '\\')) {
                        throw new InvalidMigrationFileException(sprintf(
                            'line %d: DELIMITER needs a delimiter without a backslash.',
                            $line,
                        ));
                    }

                    $delimiter = $next;
                    $buffer = '';
                    $index = false === $end ? $length : $end + 1;
                    ++$line;
                    $lineStart = true;

                    continue;
                }
            }

            if (0 === substr_compare($sql, $delimiter, $index, strlen($delimiter))) {
                $text = trim($buffer);

                if ('' !== $text) {
                    $statements[] = new Statement($text, $start);
                }

                $buffer = '';
                $start = 0;
                $index += strlen($delimiter);

                continue;
            }

            $character = $sql[$index];

            if ("\n" === $character) {
                $buffer .= "\n";
                ++$line;
                ++$index;
                $lineStart = true;

                continue;
            }

            if ("'" === $character || '"' === $character || '`' === $character) {
                $opened = $line;
                $next = $index + 1;

                while (true) {
                    if ($next >= $length) {
                        throw new InvalidMigrationFileException(sprintf(
                            'line %d: %s is not closed.',
                            $opened,
                            '`' === $character ? 'a quoted identifier' : 'a quoted string',
                        ));
                    }

                    $current = $sql[$next];

                    // A backslash escapes the next character in strings, but not in identifiers.
                    if ('\\' === $current && '`' !== $character) {
                        if ("\n" === ($sql[$next + 1] ?? '')) {
                            ++$line;
                        }

                        $next += 2;

                        continue;
                    }

                    if ("\n" === $current) {
                        ++$line;
                    }

                    if ($character === $current) {
                        // A doubled quote stands for the quote itself.
                        if ($character === ($sql[$next + 1] ?? '')) {
                            $next += 2;

                            continue;
                        }

                        break;
                    }

                    ++$next;
                }

                if (0 === $start) {
                    $start = $opened;
                }

                $buffer .= substr($sql, $index, $next + 1 - $index);
                $index = $next + 1;

                continue;
            }

            // MySQL reads -- as a comment only when whitespace or the end of the file follows it.
            if ('#' === $character || (
                '-' === $character
                && '-' === ($sql[$index + 1] ?? '')
                && '' === trim($sql[$index + 2] ?? ' ')
            )) {
                $end = strpos($sql, "\n", $index);
                $index = false === $end ? $length : $end;

                continue;
            }

            if ('/' === $character && '*' === ($sql[$index + 1] ?? '')) {
                $end = strpos($sql, '*/', $index + 2);

                if (false === $end) {
                    throw new InvalidMigrationFileException(sprintf('line %d: a comment is not closed.', $line));
                }

                $comment = substr($sql, $index, $end + 2 - $index);
                $kind = $sql[$index + 2];

                // MySQL executes /*! comments and reads optimizer hints from /*+ comments.
                if ('!' === $kind || '+' === $kind) {
                    if (0 === $start) {
                        $start = $line;
                    }

                    $buffer .= $comment;
                } else {
                    $buffer .= ' ';
                }

                $line += substr_count($comment, "\n");
                $index = $end + 2;

                continue;
            }

            if (0 === $start && '' !== trim($character)) {
                $start = $line;
            }

            $buffer .= $character;
            ++$index;
        }

        $text = trim($buffer);

        if ('' !== $text) {
            $statements[] = new Statement($text, $start);
        }

        return $statements;
    }
}
