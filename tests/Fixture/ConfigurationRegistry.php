<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture;

use SuperKernel\Contract\ConfigInterface;

use function array_key_first;

/** Serves named items of several configuration classes, the first item of each its default, in place of Config. */
final readonly class ConfigurationRegistry implements ConfigInterface
{
    /** @param array<class-string, array<string, object>> $items Items keyed by their class and name */
    public function __construct(private array $items = [])
    {
    }

    public function has(string $interface, ?string $name = null): bool
    {
        $items = $this->items[$interface] ?? [];

        return null === $name ? [] !== $items : isset($items[$name]);
    }

    public function get(string $interface, ?string $name = null): ?object
    {
        $items = $this->items[$interface] ?? [];

        if (null !== $name) {
            return $items[$name] ?? null;
        }

        return [] === $items ? null : $items[array_key_first($items)];
    }
}
