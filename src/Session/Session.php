<?php

namespace App\Session;

/**
 * PHP's native session, stored as files in var/sessions. Started by
 * public/index.php; in the CLI (tests) it degrades to a plain array.
 */
class Session
{
    private const string TOKEN_KEY = '_token';

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SESSION_DISABLED === session_status() || PHP_SAPI === 'cli') {
            $_SESSION ??= [];
            return;
        }

        $path = root('var', 'sessions');
        if (!is_dir($path)) {
            mkdir($path, 0700, true);
        }
        session_module_name('files'); // php.ini may say redis
        session_save_path($path);
        session_name(config('session.cookie'));
        session_start([
            'cookie_lifetime' => config('session.lifetime') * 60,
            'cookie_path' => '/',
            'cookie_secure' => (bool) config('session.secure'),
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'use_strict_mode' => true,
            'gc_maxlifetime' => config('session.lifetime') * 60,
            'gc_probability' => 1,
            'gc_divisor' => 100,
        ]);
    }

    /**
     * Ends write access early. PHP locks the session per request, so without
     * this a waiting request (console, stop) blocks every other one.
     */
    public function release(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function id(): string
    {
        return session_id() ?: 'cli';
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);
        return $value;
    }

    public function token(): string
    {
        if (!is_string($_SESSION[self::TOKEN_KEY] ?? null)) {
            $_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::TOKEN_KEY];
    }

    /** New session id, same data - after every login to prevent fixation. */
    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION[self::TOKEN_KEY]);
    }

    /** Drops all data and starts over with a fresh id - on logout. */
    public function invalidate(): void
    {
        $_SESSION = [];
        $this->regenerate();
    }
}
