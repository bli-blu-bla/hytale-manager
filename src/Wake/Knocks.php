<?php

namespace App\Wake;

/**
 * Tells somebody joining from everything else that reaches an open port. The game names itself ("hytale/3") in its
 * first packets and repeats them after 1, 3, 7 and 15 seconds; scanners send something else or don't repeat.
 */
class Knocks
{
    private const float REPEATED_AFTER = 0.5;
    private const float FORGOTTEN_AFTER = 20;
    private const int MOST = 500;

    /** @var array<string, array{time: float, crypto: array<int, string>}> */
    private array $seen = [];

    /** @return bool whether this datagram makes it a join */
    public function add(string $sender, string $datagram, float $now): bool
    {
        try {
            $packet = Initial::parse($datagram);
        } catch (\UnexpectedValueException) {
            return false;
        }
        $this->seen = array_filter($this->seen, fn($seen) => $now - $seen['time'] < self::FORGOTTEN_AFTER);
        $key = $sender . ' ' . bin2hex($packet->connection);
        if (!isset($this->seen[$key]) && count($this->seen) >= self::MOST) {
            return false;
        }
        $seen = $this->seen[$key] ?? ['time' => $now, 'crypto' => []];
        if (count($seen['crypto']) < 20) {
            $seen['crypto'] = $packet->crypto + $seen['crypto'];
        }
        $this->seen[$key] = $seen;
        return $now - $seen['time'] >= self::REPEATED_AFTER
            && (bool) preg_grep('#^hytale/\d+$#', Initial::protocols($seen['crypto']));
    }

    public function forget(): void
    {
        $this->seen = [];
    }
}
