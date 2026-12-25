<?php

namespace App;

use DI\ContainerBuilder;
use Psr\Container\ContainerInterface;

/**
 * Lazily builds the PHP-DI container from src/di.php.
 */
final class Container
{
    private static ?ContainerInterface $container = null;

    public static function instance(): ContainerInterface
    {
        return self::$container ??= (new ContainerBuilder())
            ->useAutowiring(true)
            ->useAttributes(true)
            ->addDefinitions(require __DIR__ . '/di.php')
            ->build();
    }

    public static function get(string $id): mixed
    {
        return self::instance()->get($id);
    }

    /** Throws the container away so the next get() starts fresh - for tests. */
    public static function reset(): void
    {
        self::$container = null;
    }
}
