<?php

namespace App\Jobs;

/** Where a job reports what it is doing; shown on every page of the dashboard. */
class Progress
{
    private float $written = 0;

    /** @param \Closure(array, bool): void $write receives message, percent and link, and whether it is a new step */
    public function __construct(private readonly \Closure $write) {}

    /** A new step. $link is something the user has to open, e.g. a sign-in page. */
    public function step(string $message, ?float $percent = null, ?string $link = null): void
    {
        $this->report($message, $percent, $link, true);
    }

    private function report(string $message, ?float $percent, ?string $link, bool $new): void
    {
        $this->written = microtime(true);
        ($this->write)(['message' => $message, 'percent' => $percent === null ? null : (int) min(100, max(0, $percent)), 'link' => $link], $new);
    }

    /** Like step(), for loops: at most two updates a second. */
    public function tick(string $message, ?float $percent = null): void
    {
        if (microtime(true) - $this->written > 0.5) {
            $this->report($message, $percent, null, false);
        }
    }

    public static function silent(): self
    {
        return new self(fn() => null);
    }
}
