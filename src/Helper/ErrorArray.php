<?php

namespace App\Helper;

use Illuminate\Support\MessageBag;

/**
 * Validation errors of the current request, keyed by field. Templates read
 * them through Blade's @error directive (the View shares them as $errors).
 */
class ErrorArray
{
    private MessageBag $bag;

    public function __construct()
    {
        $this->bag = new MessageBag();
    }

    public function add(string $field, string $message): static
    {
        $this->bag->add($field, $message);
        return $this;
    }

    public function has(string $field): bool
    {
        return $this->bag->has($field);
    }

    public function first(string $field): ?string
    {
        return $this->bag->first($field) ?: null;
    }

    public function any(): bool
    {
        return $this->bag->isNotEmpty();
    }

    /** @return array<string, list<string>> */
    public function all(): array
    {
        return $this->bag->toArray();
    }

    public function clear(): void
    {
        $this->bag = new MessageBag();
    }

    public function bag(): MessageBag
    {
        return $this->bag;
    }
}
