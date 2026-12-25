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
        $line = self::line($line);
        if (!$line) {
            return;
        }
        $before = $state;

        if ($line['logger'] === 'HytaleServer' && str_starts_with($line['message'], 'Hytale Server Booted!')) {
            $state['booted'] = true;
        } elseif ($player = self::player($line)) {
            if ($player['joins']) {
                $state['players'][$player['uuid']] = $player['name'];
            } else {
                unset($state['players'][$player['uuid']]);
            }
        }
        if ($state !== $before) {
            $state['idle_since'] = $state['booted'] && !$state['players'] ? $line['time'] : null;
        }
    }

    /** Name of the newest log, whichever run it belongs to. */
    public function newest(): ?string
    {
        $files = glob($this->directory . '/*_server.log') ?: [];
        return $files ? basename(max($files)) : null; // names start with the date
    }

    /** @return ?array{time: int, logger: string, message: string} null if the text isn't the start of an entry */
    public static function line(string $text): ?array
    {
        if (!preg_match(self::LINE, preg_replace('/\e\[[0-9;]*m/', '', rtrim($text)), $m)) {
            return null;
        }
        // Timestamps in the log are UTC.
        return ['time' => (int) strtotime("$m[1]-$m[2]-$m[3] $m[4] UTC"), 'logger' => $m[5], 'message' => ltrim($m[6])];
    }

    /**
     * Somebody joining or leaving the server. The logger is checked, so chat can't fake it.
     *
     * @param array{logger: string, message: string} $line
     * @return ?array{joins: bool, uuid: string, name: ?string}
     */
    public static function player(array $line): ?array
    {
        if ($line['logger'] !== 'Universe|P') {
            return null;
        }
        return match (1) {
            preg_match('/^Adding player \'(.+) \((' . self::UUID . ')\)/', $line['message'], $m) => ['joins' => true, 'uuid' => $m[2], 'name' => $m[1]],
            preg_match('/^Removing player \'.*\((' . self::UUID . ')\)/', $line['message'], $m) => ['joins' => false, 'uuid' => $m[1], 'name' => null],
            default => null,
        };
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
        $line = self::line($first);
        return $line && $line['time'] >= $startedAt - 1 ? $file : null;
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
