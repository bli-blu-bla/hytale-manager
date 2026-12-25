<?php

namespace App\Session;

/**
 * Messages that survive exactly one redirect: set before redirecting, read
 * (and thereby removed) by the next page that renders them.
 *
 * Besides user-facing toasts, put()/pull() carry one-off data like freshly
 * generated recovery codes, which must not stay in the session.
 */
class FlashMessage
{
    private const string KEY = '_flash';

    public function success(string $message): void
    {
        $this->push('success', $message);
    }

    public function error(string $message): void
    {
        $this->push('error', $message);
    }

    public function info(string $message): void
    {
        $this->push('info', $message);
    }

    /** @return list<array{type: string, message: string}> and clears them */
    public function messages(): array
    {
        return session()->pull(self::KEY . '.messages', []);
    }

    public function put(string $key, mixed $value): void
    {
        session()->set(self::KEY . ".data.$key", $value);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        return session()->pull(self::KEY . ".data.$key", $default);
    }

    private function push(string $type, string $message): void
    {
        $messages = session()->get(self::KEY . '.messages', []);
        $messages[] = ['type' => $type, 'message' => $message];
        session()->set(self::KEY . '.messages', $messages);
    }
}
