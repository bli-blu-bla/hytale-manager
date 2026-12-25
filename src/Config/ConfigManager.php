<?php

namespace App\Config;

/**
 * Holds every file from config/ under its file name: config/auth.php becomes
 * the "auth" key, read with config('auth.throttle.login').
 */
final class ConfigManager
{
    private static ?self $instance = null;

    private array $items = [];

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function load(string $directory): void
    {
        foreach (glob($directory . '/*.php') as $file) {
            $this->items[basename($file, '.php')] = require $file;
        }
    }

    public function all(): array
    {
        return $this->items;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    /** Overrides a value at runtime - meant for tests. */
    public function set(string $key, mixed $value): void
    {
        $target = &$this->items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }
            $target = &$target[$segment];
        }
        $target = $value;
    }
}
