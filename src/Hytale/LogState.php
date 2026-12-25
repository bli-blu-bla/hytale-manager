<?php

namespace App\Hytale;

/**
 * What the current run's log file tells: whether the server has finished
 * booting and who is online. Read from Server/logs instead of asking with
 * console commands, which would fill the console on every poll.
 *
 * Only the part added since the last call is read; the position is kept in a
 * small cache file.
 */
class LogState
{
    private const string LINE = '/^\[(\d{4})\/(\d\d)\/(\d\d) (\d\d:\d\d:\d\d)\s+[A-Z]+\]\s+\[([^\]]+)\]\s+(.*)$/';
    private const string UUID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    public function __construct(
        private readonly string $directory,
        private readonly string $cacheFile,
    ) {}

    /**
     * @param int $startedAt unix time the process was started
     * @return array{booted: bool, players: array<string, string>, idle_since: ?int} players: uuid => name;
     *     idle_since: when the last one left or, if nobody came yet, when it had booted
     */
    public function read(int $startedAt): array
    {
        $file = $this->currentFile($startedAt);
        if ($file === null) {
            return ['booted' => false, 'players' => [], 'idle_since' => null];
        }

        $state = $this->cached($file) ?? ['file' => $file, 'offset' => 0, 'booted' => false, 'players' => [], 'idle_since' => null];
        $size = (int) filesize($file);
        if ($size > $state['offset'] && ($handle = @fopen($file, 'rb'))) {
            fseek($handle, $state['offset']);
            while (($line = fgets($handle)) !== false && str_ends_with($line, "\n")) {
                $state['offset'] += strlen($line);
                $this->apply($state, rtrim($line, "\r\n"));
            }
            fclose($handle);
            $this->store($state);
        }
        return ['booted' => $state['booted'], 'players' => $state['players'], 'idle_since' => $state['idle_since']];
    }

    private function apply(array &$state, string $line): void
    {
        // Cheap test first: most lines are neither.
        if (!str_contains($line, 'player \'') && !str_contains($line, 'Hytale Server Booted!')) {
            return;
        }
        // The logger name is checked too, so chat can't fake a line.
        if (!preg_match(self::LINE, preg_replace('/\e\[[0-9;]*m/', '', $line), $m)) {
            return;
        }
        [$logger, $message] = [$m[5], $m[6]];
        $before = $state;

        if ($logger === 'HytaleServer' && str_starts_with(ltrim($message), 'Hytale Server Booted!')) {
            $state['booted'] = true;
        } elseif ($logger === 'Universe|P' && preg_match('/^Adding player \'(.+) \((' . self::UUID . ')\)/', $message, $p)) {
            $state['players'][$p[2]] = $p[1];
        } elseif ($logger === 'Universe|P' && preg_match('/^Removing player \'.*\((' . self::UUID . ')\)/', $message, $p)) {
            unset($state['players'][$p[1]]);
        }
        if ($state !== $before) {
            $state['idle_since'] = $state['booted'] && !$state['players'] ? self::time($m) : null;
        }
    }

    /** Name of the newest log, whichever run it belongs to. */
    public function newest(): ?string
    {
        $files = glob($this->directory . '/*_server.log') ?: [];
        return $files ? basename(max($files)) : null; // names start with the date
    }

    /** Timestamps in the log are UTC. */
    private static function time(array $line): int
    {
        return (int) strtotime("$line[1]-$line[2]-$line[3] $line[4] UTC");
    }

    /** The newest log, if this run wrote it: its first line is not older than the start. */
    private function currentFile(int $startedAt): ?string
    {
        $name = $this->newest();
        if ($name === null) {
            return null;
        }
        $file = "$this->directory/$name";
        $handle = @fopen($file, 'rb');
        $first = $handle ? (string) fgets($handle, 1024) : '';
        $handle && fclose($handle);
        if (!preg_match(self::LINE, preg_replace('/\e\[[0-9;]*m/', '', rtrim($first)), $m)) {
            return null;
        }
        return self::time($m) >= $startedAt - 1 ? $file : null;
    }

    private function cached(string $file): ?array
    {
        $state = is_file($this->cacheFile) ? json_decode((string) @file_get_contents($this->cacheFile), true) : null;
        $valid = is_array($state) && ($state['file'] ?? null) === $file && array_key_exists('idle_since', $state) && filesize($file) >= ($state['offset'] ?? PHP_INT_MAX);
        return $valid ? $state : null;
    }

    private function store(array $state): void
    {
        $temp = $this->cacheFile . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temp, json_encode($state)) !== false) {
            rename($temp, $this->cacheFile);
        }
    }
}
