<?php

namespace App\Wake;

use App\Hytale\History;
use App\Hytale\IdleStop;
use App\Hytale\Server;
use App\Jobs\Jobs;

/** Listens on the server's port while it is off and starts it once somebody wants to join, if that is wanted. */
class Doorbell
{
    /** @var ?resource */
    private $socket = null;

    public function __construct(
        private readonly Server $server,
        private readonly IdleStop $idle,
        private readonly Jobs $jobs,
        private readonly Knocks $knocks,
        private readonly History $history,
        private readonly string $address,
    ) {}

    /** Takes up to $seconds, listening or not. @return bool whether it started the server */
    public function wait(float $seconds): bool
    {
        $end = microtime(true) + $seconds;
        if (!$this->idle->wakes($this->server->status())) {
            $this->close();
            usleep((int) ($seconds * 1e6));
            return false;
        }
        try {
            $this->open();
        } catch (\RuntimeException $e) {
            usleep((int) ($seconds * 1e6));
            throw $e;
        }
        while (($now = microtime(true)) < $end) {
            // Started in the dashboard: the port has to be free before the server wants it, which takes it seconds.
            if ($this->server->isUp()) {
                $this->close();
                return false;
            }
            $read = [$this->socket];
            $none = null;
            if (!stream_select($read, $none, $none, 0, (int) (min(1, $end - $now) * 1e6))) {
                continue;
            }
            $datagram = stream_socket_recvfrom($this->socket, 65535, 0, $sender);
            if ($datagram && $this->knocks->add((string) $sender, $datagram, microtime(true)) && $this->wake()) {
                return true;
            }
        }
        return false;
    }

    private function wake(): bool
    {
        return $this->jobs->whileIdle(function () {
            // Somebody may have started or changed something meanwhile.
            if (!$this->idle->wakes($this->server->status())) {
                return false;
            }
            $this->close();
            $this->history->note('wake');
            $this->server->start(installStaged: true);
            return true;
        }) ?? false;
    }

    private function open(): void
    {
        $this->socket ??= @stream_socket_server("udp://$this->address", $code, $error, STREAM_SERVER_BIND)
            ?: throw new \RuntimeException("Auf Beitrittsversuche warten geht nicht, $this->address ist nicht frei: $error");
    }

    private function close(): void
    {
        $this->socket && fclose($this->socket);
        $this->socket = null;
        $this->knocks->forget();
    }
}
