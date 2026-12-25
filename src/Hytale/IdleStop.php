<?php

namespace App\Hytale;

use App\Helper\Files;
use App\Jobs\Jobs;

/** Power saving: stops the server once nobody has been online for a while. Also keeps whether a join may start it (App\Wake\Doorbell). */
class IdleStop
{
    public const int MIN = 5;
    public const int MAX = 1440;

    /**
     * @param string $settingsFile {enabled, minutes, wake, since}; since = when it was saved
     * @param string $noteFile the last stop, so the overview can explain it
     */
    public function __construct(
        private readonly Server $server,
        private readonly Jobs $jobs,
        private readonly LogState $log,
        private readonly History $history,
        private readonly string $settingsFile,
        private readonly string $noteFile,
    ) {}

    /** @return array{enabled: bool, minutes: int, wake: bool, since: int} */
    public function settings(): array
    {
        return (json_decode((string) @file_get_contents($this->settingsFile), true) ?: []) + ['enabled' => false, 'minutes' => 30, 'wake' => false, 'since' => 0];
    }

    public function save(bool $enabled, int $minutes, bool $wake): void
    {
        if ($minutes < self::MIN || $minutes > self::MAX) {
            throw new ServerException('Erlaubt sind ' . self::MIN . ' bis ' . self::MAX . ' Minuten.');
        }
        Files::write($this->settingsFile, json_encode(['enabled' => $enabled, 'minutes' => $minutes, 'wake' => $wake, 'since' => time()]));
    }

    /**
     * What the overview shows about it.
     *
     * @param array<string, mixed> $status Server::status()
     * @return array{idle_stop_at: ?int, idle_stopped: ?array{time: int, minutes: int}, wakes: bool}
     */
    public function status(array $status): array
    {
        $note = $status['state'] === 'stopped' ? json_decode((string) @file_get_contents($this->noteFile), true) : null;
        // A newer log means the server has run again since.
        $current = is_array($note) && $note['log'] === $this->log->newest();
        return [
            'idle_stop_at' => $this->stopAt($status),
            'idle_stopped' => $current ? ['time' => $note['time'], 'minutes' => $note['minutes']] : null,
            'wakes' => $this->wakes($status),
        ];
    }

    /** Should a join start it? Whoever stopped it, but not after a crash: that could go on forever. */
    public function wakes(array $status): bool
    {
        return $status['state'] === 'stopped' && $this->settings()['wake'];
    }

    /** Called again and again by `cmd.php idle`. @return bool whether it stopped the server */
    public function check(): bool
    {
        if (!$this->due()) {
            return false;
        }
        // No update or backup may begin while the server goes down.
        return $this->jobs->whileIdle(function () {
            if (!$this->due()) {
                return false;
            }
            $this->history->note('idle', $this->settings()['minutes']);
            $this->server->stop();
            Files::write($this->noteFile, json_encode(['time' => time(), 'minutes' => $this->settings()['minutes'], 'log' => $this->log->newest()]));
            return true;
        }) ?? false;
    }

    private function due(): bool
    {
        if (!$this->settings()['enabled']) {
            return false;
        }
        $at = $this->stopAt($this->server->status());
        return $at !== null && $at <= time();
    }

    private function stopAt(array $status): ?int
    {
        $settings = $this->settings();
        if (!$settings['enabled'] || $status['state'] !== 'running' || $status['players'] || $status['idle_since'] === null) {
            return null;
        }
        // Switching it on doesn't stop a server at once that has been empty for hours.
        return max($status['idle_since'], $settings['since']) + $settings['minutes'] * 60;
    }
}
