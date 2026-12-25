<?php

namespace App\Hytale;

use App\Helper\Files;

/**
 * What happened on the server: starts, stops, who came and went. Taken from the server's own logs, so it also knows
 * the time before the dashboard. Only why it started or stopped is noted here, when the dashboard did it by itself.
 */
class History
{
    /** Logs looked at, newest first */
    private const int LOGS = 100;

    /**
     * @param string $notesFile one JSON line each: {time, cause: wake|idle|cleared, minutes}
     * @param string $cacheFile events of logs no longer written to
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $notesFile,
        private readonly string $cacheFile,
    ) {}

    /** To be called right before the server is started or stopped. */
    public function note(string $cause, ?int $minutes = null): void
    {
        file_put_contents($this->notesFile, json_encode(['time' => time(), 'cause' => $cause, 'minutes' => $minutes]) . "\n", FILE_APPEND | LOCK_EX);
    }

    /** Hides everything up to now. The server's logs stay: the mod diagnosis and the players' names need them. */
    public function clear(): void
    {
        Files::write($this->notesFile, json_encode(['time' => time(), 'cause' => 'cleared', 'minutes' => null]) . "\n");
    }

    /**
     * @param bool $up is the server running? Then the newest log has no end yet.
     * @return list<array{type: string, time: int, name?: string, seconds?: int, code?: int, minutes?: int}> newest first;
     *     type: start, wake, join, leave, stop, idle, error (ended with a code), crash (no goodbye in the log)
     */
    public function events(bool $up, int $limit = 200): array
    {
        $files = array_slice(array_reverse(glob($this->directory . '/*_server.log') ?: []), 0, self::LOGS); // names start with the date
        $cache = json_decode((string) @file_get_contents($this->cacheFile), true) ?: [];
        $notes = $this->notes();
        $cleared = max([0, ...array_column(array_filter($notes, fn($note) => $note['cause'] === 'cleared'), 'time')]);
        $known = $events = [];
        foreach ($files as $i => $file) {
            $name = basename($file);
            $size = (int) @filesize($file);
            $run = ($cache[$name]['size'] ?? null) === $size ? $cache[$name]['events'] : $this->read($file);
            if ($i > 0 || !$up) {
                $known[$name] = ['size' => $size, 'events' => $run];
            } elseif ($run && end($run)['type'] === 'crash') {
                // Still running. Those online haven't left either.
                $run = array_values(array_filter($run, fn($event) => $event['type'] !== 'crash' && !isset($event['open'])));
            }
            $run = array_filter($this->explain($run, $notes), fn($event) => $event['time'] > $cleared);
            array_push($events, ...array_reverse($run));
            if (count($events) >= $limit) {
                break;
            }
        }
        if ($known != $cache) {
            Files::write($this->cacheFile, json_encode($known, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        return array_slice($events, 0, $limit);
    }

    /** One log is one run of the server. */
    private function read(string $file): array
    {
        $handle = @fopen($file, 'rb');
        if (!$handle) {
            return [];
        }
        $events = $online = [];
        $code = $last = null;
        while (($text = fgets($handle)) !== false) {
            // Cheap test first: most lines are nothing of interest.
            if ($last !== null && !str_contains($text, "ing player '") && !str_contains($text, 'Shutting down... ') && !str_contains($text, 'Shutdown completed!')) {
                continue;
            }
            if (!$line = LogState::line($text)) {
                continue;
            }
            $last = $line['time'];
            if (!$events) {
                $events[] = ['type' => 'start', 'time' => $last];
            }
            if ($line['logger'] === 'HytaleServer' && preg_match('/^Shutting down\.\.\. (-?\d+)/', $line['message'], $m)) {
                $code = (int) $m[1];
            } elseif ($player = LogState::player($line)) {
                ['joins' => $joins, 'uuid' => $uuid, 'name' => $name] = $player;
                // The server sometimes reports the same one twice.
                if ($joins && !isset($online[$uuid])) {
                    $online[$uuid] = ['name' => $name, 'time' => $last];
                    $events[] = ['type' => 'join', 'time' => $last, 'name' => $name];
                } elseif (!$joins && isset($online[$uuid])) {
                    $events[] = ['type' => 'leave', 'time' => $last, 'name' => $online[$uuid]['name'], 'seconds' => $last - $online[$uuid]['time']];
                    unset($online[$uuid]);
                }
            }
        }
        fclose($handle);
        if ($last === null) {
            return [];
        }
        $end = $code === null ? max($last, (int) filemtime($file)) : $last;
        foreach ($online as $player) {
            $events[] = ['type' => 'leave', 'time' => $end, 'name' => $player['name'], 'seconds' => $end - $player['time'], 'open' => true];
        }
        $events[] = ['time' => $end] + match ($code) {
            null => ['type' => 'crash'],
            0 => ['type' => 'stop'],
            default => ['type' => 'error', 'code' => $code],
        };
        return $events;
    }

    /** Adds the dashboard's reasons to the start and end of a run. */
    private function explain(array $run, array $notes): array
    {
        foreach ($run as &$event) {
            [$cause, $within] = match ($event['type']) {
                'start' => ['wake', 300], // an update may be installed in between
                'stop' => ['idle', 90],
                default => [null, 0],
            };
            foreach ($cause ? $notes : [] as $note) {
                if ($note['cause'] === $cause && $note['time'] <= $event['time'] + 1 && $note['time'] >= $event['time'] - $within) {
                    $event = ['type' => $cause, 'minutes' => $note['minutes']] + $event;
                    break;
                }
            }
        }
        return $run;
    }

    /** @return list<array{time: int, cause: string, minutes: ?int}> */
    private function notes(): array
    {
        return array_values(array_filter(array_map(fn($line) => json_decode($line, true), @file($this->notesFile) ?: [])));
    }
}
