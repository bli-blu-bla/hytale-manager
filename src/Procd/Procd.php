<?php

namespace App\Procd;

/**
 * Client for procd's API: one JSON line per request over a Unix socket, one
 * JSON line back. See https://github.com/bli-blu-bla/process-deamon#api.
 */
class Procd
{
    public function __construct(private readonly string $socket) {}

    /** @return array<string, mixed> ProcessInfo */
    public function get(string $key): array
    {
        return $this->call('process.get', ['key' => $key])['process'];
    }

    public function start(string $key): void
    {
        $this->call('process.start', ['key' => $key]);
    }

    /** Answers once the process has exited, at most stop_timeout + shutdown_timeout later. */
    public function stop(string $key): void
    {
        $this->call('process.stop', ['key' => $key], timeout: 120);
    }

    /**
     * Output after the cursor $since (without one the newest lines), waiting
     * up to $waitMs for something new.
     *
     * @return array{lines: list<array{seq: int, time: string, stream: string, text: string}>, next: int, dropped: bool}
     */
    public function console(string $key, ?int $since = null, int $limit = 1000, int $waitMs = 0): array
    {
        $params = ['key' => $key, 'limit' => $limit, 'wait_ms' => $waitMs];
        if ($since !== null) {
            $params['since'] = $since;
        }
        return $this->call('process.console', $params, timeout: intdiv($waitMs, 1000) + 10);
    }

    public function input(string $key, string $line): void
    {
        $this->call('process.input', ['key' => $key, 'line' => $line]);
    }

    /** @return array<string, mixed> */
    private function call(string $method, array $params, int $timeout = 10): array
    {
        $stream = @stream_socket_client('unix://' . $this->socket, $errno, $error, 2.0);
        if (!$stream) {
            throw new ProcdException('procd läuft nicht oder ist nicht erreichbar.', ProcdException::UNREACHABLE);
        }

        try {
            stream_set_timeout($stream, $timeout);
            fwrite($stream, json_encode(['id' => 1, 'method' => $method, 'params' => $params], JSON_THROW_ON_ERROR) . "\n");
            $line = fgets($stream);
        } finally {
            fclose($stream);
        }

        $answer = is_string($line) ? json_decode($line, true) : null;
        if (!is_array($answer)) {
            throw new ProcdException('procd hat nicht geantwortet.', ProcdException::UNREACHABLE);
        }
        if (isset($answer['error'])) {
            throw new ProcdException((string) ($answer['error']['message'] ?? 'Fehler'), (int) ($answer['error']['code'] ?? 0));
        }
        return $answer['result'] ?? [];
    }
}
