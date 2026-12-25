<?php

namespace App\Hytale;

/** The few values of Server/config.json one actually changes. */
class Settings
{
    public function __construct(private readonly Installation $installation, private readonly Server $server) {}

    /** @return array{name: string, motd: string, password: string, max_players: int, view_radius: int} */
    public function get(): array
    {
        $config = $this->installation->config();
        return [
            'name' => (string) ($config['ServerName'] ?? ''),
            'motd' => (string) ($config['MOTD'] ?? ''),
            'password' => (string) ($config['Password'] ?? ''),
            'max_players' => (int) ($config['MaxPlayers'] ?? 100),
            'view_radius' => (int) ($config['MaxViewRadius'] ?? 32),
        ];
    }

    /** A running server is restarted: it only reads the file on start and overwrites it on stop. */
    public function save(string $name, string $motd, string $password, int $maxPlayers, int $viewRadius): void
    {
        if (trim($name) === '' || mb_strlen($name) > 100 || mb_strlen($motd) > 500 || mb_strlen($password) > 100) {
            throw new ServerException('Bitte einen Servernamen angeben (höchstens 100 Zeichen).');
        }
        if ($maxPlayers < 1 || $maxPlayers > 1000 || $viewRadius < 2 || $viewRadius > 64) {
            throw new ServerException('Erlaubt sind 1 bis 1000 Spieler und eine Sichtweite von 2 bis 64.');
        }
        $write = fn() => $this->installation->changeConfig(function (\stdClass $config) use ($name, $motd, $password, $maxPlayers, $viewRadius) {
            $config->ServerName = trim($name);
            $config->MOTD = $motd;
            $config->Password = $password;
            $config->MaxPlayers = $maxPlayers;
            $config->MaxViewRadius = $viewRadius;
        });
        if ($this->server->isUp()) {
            $this->server->restart(between: $write);
        } else {
            $write();
        }
    }
}
