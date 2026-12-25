<?php

namespace App\Auth;

/** Counts failed sign-ins per address in a small JSON file. */
class RateLimiter
{
    public function __construct(
        private readonly string $file,
        private readonly int $max = 10,
        private readonly int $window = 600,
    ) {}

    /** Seconds until the next attempt is allowed; 0 = now. */
    public function blockedFor(string $key): int
    {
        [$count, $reset] = $this->update(fn(array $all) => $all)[$key] ?? [0, 0];
        return $count >= $this->max ? max(0, $reset - time()) : 0;
    }

    public function hit(string $key): void
    {
        $this->update(function (array $all) use ($key) {
            [$count, $reset] = $all[$key] ?? [0, time() + $this->window];
            $all[$key] = [$count + 1, $reset];
            return $all;
        });
    }

    public function clear(string $key): void
    {
        $this->update(fn(array $all) => array_diff_key($all, [$key => true]));
    }

    /** Read, drop expired entries, change and write under one lock. */
    private function update(callable $change): array
    {
        $handle = fopen($this->file, 'c+');
        flock($handle, LOCK_EX);
        $all = json_decode((string) stream_get_contents($handle), true) ?: [];
        $all = $change(array_filter($all, fn($entry) => $entry[1] > time()));
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($all));
        fclose($handle);
        return $all;
    }
}
