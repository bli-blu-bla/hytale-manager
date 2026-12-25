<?php

namespace App\Auth;

/**
 * The one admin password, stored as a hash in storage/password.hash
 * (`php cmd.php password`). A session belongs to the hash it was opened with,
 * so changing the password signs everybody out.
 */
class Password
{
    private const string SESSION_KEY = '_auth';

    public function __construct(private readonly string $file) {}

    public function isSet(): bool
    {
        return $this->hash() !== null;
    }

    public function set(#[\SensitiveParameter] string $password): void
    {
        $old = umask(0077);
        try {
            if (file_put_contents($this->file, password_hash($password, PASSWORD_ARGON2ID), LOCK_EX) === false) {
                throw new \RuntimeException("{$this->file} ist nicht beschreibbar.");
            }
        } finally {
            umask($old);
        }
    }

    public function attempt(#[\SensitiveParameter] string $password): bool
    {
        $hash = $this->hash();
        if ($hash === null || !password_verify($password, $hash)) {
            return false;
        }
        session()->regenerate();
        session()->set(self::SESSION_KEY, hash('sha256', $hash));
        return true;
    }

    public function signedIn(): bool
    {
        $hash = $this->hash();
        $session = session()->get(self::SESSION_KEY);
        return $hash !== null && is_string($session) && hash_equals(hash('sha256', $hash), $session);
    }

    private function hash(): ?string
    {
        return is_file($this->file) ? (trim((string) file_get_contents($this->file)) ?: null) : null;
    }
}
