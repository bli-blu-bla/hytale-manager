<?php

namespace App\Hytale;

use App\Procd\Procd;
use App\Procd\ProcdException;

/** The Hytale server as the dashboard sees it: state, actions and console. */
class Server
{
    /** Key in process.toml. */
    public const string KEY = 'hytale';

    public function __construct(
        private readonly Procd $procd,
        private readonly Installation $installation,
        private readonly LogState $log,
    ) {}

    /**
     * `state` is procd's, refined by what it can't know: `starting` until the
     * server reports it has booted, `external` for a server started by hand,
     * `unavailable` when procd or the installation is missing.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $config = $this->installation->config();
        $status = [
            'state' => 'unavailable',
            'error' => null,
            'installable' => false,
            'name' => (string) (($config['ServerName'] ?? '') ?: 'Hytale Server'),
            'version' => $this->installation->version(),
            'staged' => $this->installation->stagedVersion(),
            'uptime' => null,
            'memory' => null,
            'cpu' => null,
            'exit' => null,
            'culprits' => [],
            'players' => [],
            'idle_since' => null,
            'max_players' => $config['MaxPlayers'] ?? null,
        ];

        if ($this->installation->isNew()) {
            return ['installable' => true] + $status;
        }
        if ($problem = $this->installation->problem()) {
            return ['error' => $problem] + $status;
        }
        try {
            $info = $this->procd->get(self::KEY);
        } catch (ProcdException $e) {
            return ['error' => $e->userMessage()] + $status;
        }

        $state = (string) $info['state'];
        if (!in_array($state, ['running', 'starting', 'stopping'], true)) {
            return [
                'state' => match (true) {
                    $this->installation->runsElsewhere() => 'external',
                    $state === 'exited' => 'stopped',
                    default => $state,
                },
                'culprits' => $state === 'crashed' || $state === 'failed' ? $this->modLog()->culprits() : [],
                'exit' => ($info['exit_signal'] ?? '') ?: ($info['exit_code'] ?? null),
            ] + $status;
        }

        $log = $this->log->read((int) strtotime((string) $info['started_at']));
        return [
            'state' => $state === 'running' && !$log['booted'] ? 'starting' : $state,
            'uptime' => $info['uptime_seconds'] ?? 0,
            'memory' => $info['rss_bytes'] ?? 0,
            'cpu' => $info['cpu_percent'] ?? 0,
            'players' => array_values($log['players']),
            'idle_since' => $log['idle_since'],
        ] + $status;
    }

    /** What the last start said about the mods. */
    public function modLog(): ModLog
    {
        return new ModLog($this->installation);
    }

    /** @param bool $installStaged the user agreed to install the waiting update */
    public function start(bool $installStaged = false): void
    {
        $this->guardStart($installStaged);
        $this->procd->start(self::KEY);
    }

    public function stop(): void
    {
        $this->procd->stop(self::KEY);
    }

    /** @param ?callable $between runs while the server is off */
    public function restart(bool $installStaged = false, ?callable $between = null): void
    {
        // Before stopping: a refused start must not leave the server down.
        $this->guardStaged($installStaged);
        try {
            $this->procd->stop(self::KEY);
        } catch (ProcdException $e) {
            if ($e->getCode() !== ProcdException::ALREADY) {
                throw $e;
            }
        }
        try {
            $between && $between();
        } finally {
            $this->start($installStaged);
        }
    }

    public function isUp(): bool
    {
        return in_array($this->procd->get(self::KEY)['state'], ['running', 'starting', 'stopping'], true);
    }

    /** @return bool false if it stopped on its own or takes longer than $seconds */
    public function waitUntilBooted(int $seconds): bool
    {
        for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
            $state = $this->status()['state'];
            if ($state === 'running') {
                return true;
            }
            if ($state !== 'starting') {
                return false;
            }
        }
        return false;
    }

    /**
     * Sends a command and waits for the line of the answer that matches.
     *
     * @param ?\Closure(string): void $onLine sees the lines before it
     * @return array<int, string> the regex match
     */
    public function ask(string $command, string $pattern, int $seconds, ?\Closure $onLine = null): array
    {
        if ($this->status()['state'] !== 'running') {
            throw new ServerException('Dafür muss der Server laufen.');
        }
        $cursor = $this->console(null, 0)['next'];
        $this->send($command);
        for ($end = time() + $seconds; time() < $end;) {
            $chunk = $this->console($cursor, 1000);
            $cursor = $chunk['next'];
            foreach ($chunk['lines'] as $line) {
                if ($line['stream'] === 'stdin') {
                    continue;
                }
                $onLine && $onLine(trim($line['text']));
                if (preg_match($pattern, trim($line['text']), $match)) {
                    return $match;
                }
            }
            if (!$this->isUp()) {
                break;
            }
        }
        throw new ServerException("Der Server hat auf „{$command}“ nicht wie erwartet geantwortet. Details stehen in der Konsole.");
    }

    /** Would start() be refused? For work that stops the server and starts it again. */
    public function assertStartable(): void
    {
        $this->guardStaged(false);
    }

    /** @return array{lines: list<array<string, mixed>>, next: int, dropped: bool} */
    public function console(?int $since, int $waitMs): array
    {
        $chunk = $this->procd->console(self::KEY, $since, 1000, $waitMs);
        foreach ($chunk['lines'] as &$line) {
            // Terminal colours and other control sequences mean nothing in a browser.
            $line['text'] = preg_replace('/\e\[[0-9;?]*[A-Za-z]|[\x00-\x08\x0B-\x1F\x7F]/', '', $line['text']);
        }
        return $chunk;
    }

    public function send(string $command): void
    {
        $this->procd->input(self::KEY, $command);
    }

    private function guardStart(bool $installStaged): void
    {
        if ($problem = $this->installation->problem()) {
            throw new ServerException($problem);
        }
        if ($this->installation->runsElsewhere()) {
            throw new ServerException('In diesem Ordner läuft schon ein Server, der nicht über das Dashboard gestartet wurde. Beende ihn zuerst.');
        }
        $this->guardStaged($installStaged);
    }

    private function guardStaged(bool $installStaged): void
    {
        $version = $this->installation->stagedVersion();
        if ($version !== null && !$installStaged) {
            throw new ServerException("Das Update auf $version liegt bereit und würde beim Start installiert.", staged: $version);
        }
    }
}
