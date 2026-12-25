<?php

namespace App\View;

/**
 * Reads the inner markup of the Phosphor SVGs in resources/icons (copied
 * there by `npm run icons`), so <x-ui.icon> can inline them with its own
 * size and attributes.
 */
final class Icons
{
    private static array $cache = [];

    public static function paths(string $name, string $weight = 'regular'): string
    {
        return self::$cache["$weight/$name"] ??= self::load($name, $weight);
    }

    private static function load(string $name, string $weight): string
    {
        $file = root('resources', 'icons', $weight, $name . '.svg');
        if (preg_match('/^[a-z0-9-]+$/', $name . $weight) && is_file($file)) {
            return preg_replace('#^\s*<svg[^>]*>|</svg>\s*$#', '', (string) file_get_contents($file));
        }
        if (config('app.debug')) {
            throw new \InvalidArgumentException("Icon \"$name\" ($weight) fehlt - in scripts/icons.mjs eintragen und `npm run icons` ausführen.");
        }
        return '';
    }
}
