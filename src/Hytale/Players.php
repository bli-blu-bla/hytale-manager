<?php

namespace App\Hytale;

use App\Helper\Files;

/** Whitelist. Changes go through the server's console: it looks up the names and writes permissions.json itself. */
class Players
{
    private const string GROUP = 'hytale:Whitelist';
    /** The server's answers (server.lang: modules.whitelist.*, playerUuidLookup.*). */
    private const string ANSWER = '/^(?:Added .+ to the whitelist!|Removed .+ from the whitelist!|.+ is (?:already|not) on the whitelist!|.+ can still join, .*|Failed to look ?up .*|Could not look up .*|Player ".*" was not found .*)$/';

    /** @param string $namesFile known names by UUID; the server only stores UUIDs */
    public function __construct(
        private readonly Installation $installation,
        private readonly Server $server,
        private readonly string $namesFile,
    ) {}

    public function whitelistEnabled(): bool
    {
        return (bool) ($this->installation->config()['RequireJoinPermission'] ?? false);
    }

    /** @return list<array{uuid: string, name: ?string, admin: bool}> */
    public function whitelist(): array
    {
        $names = $this->names();
        $players = [];
        foreach ($this->members() as $uuid => $groups) {
            $players[] = ['uuid' => $uuid, 'name' => $names[$uuid] ?? null, 'admin' => in_array('hytale:Admin', $groups, true)];
        }
        usort($players, fn($a, $b) => strcasecmp($a['name'] ?? '~', $b['name'] ?? '~'));
        return $players;
    }

    public function add(string $name): string
    {
        if (!preg_match('/^[\w-]{1,40}$/', $name)) {
            throw new ServerException('Das ist kein gültiger Spielername.');
        }
        $before = $this->members();
        $answer = $this->server->ask("whitelist add $name", self::ANSWER, 20)[0];
        $added = array_key_first(array_diff_key($this->membersAfter($before), $before));
        if ($added === null) {
            throw new ServerException(match (true) {
                str_contains($answer, 'not authenticated') => 'Der Server ist nicht bei Hytale angemeldet und kann den Namen nicht nachschlagen. Gib in der Konsole „auth login device“ ein.',
                str_contains($answer, 'already on') => "$name steht schon auf der Whitelist.",
                str_contains($answer, 'was not found') => "Einen Spieler „{$name}“ gibt es bei Hytale nicht.",
                default => "Der Server meldet: $answer",
            });
        }
        if (!preg_match('/^[0-9a-f-]{36}$/i', $name)) {
            $this->remember([$added => $name]);
        }
        return "$name steht auf der Whitelist.";
    }

    public function remove(string $uuid): void
    {
        $before = $this->members();
        if (!isset($before[$uuid])) {
            throw new ServerException('Dieser Eintrag ist schon weg.');
        }
        $answer = $this->server->ask("whitelist remove $uuid", self::ANSWER, 20)[0];
        if (isset($this->membersAfter($before)[$uuid])) {
            throw new ServerException("Der Server meldet: $answer");
        }
    }

    public function enable(bool $on): void
    {
        if ($this->server->isUp()) {
            $this->server->ask($on ? 'whitelist enable' : 'whitelist disable', '/^Whitelist (?:is already )?(?:enabled|disabled)!|^The whitelist setting could not be stored/', 15);
            $this->installation->awaitConfig(fn($config) => ($config['RequireJoinPermission'] ?? false) === $on);
            if ($this->whitelistEnabled() !== $on) {
                throw new ServerException('Der Server konnte die Einstellung nicht speichern. Details stehen in der Konsole.');
            }
        } else {
            $this->installation->changeConfig(fn(\stdClass $config) => $config->RequireJoinPermission = $on);
        }
    }

    /** @return array<string, list<string>> uuid => groups */
    private function members(): array
    {
        $users = json_decode((string) @file_get_contents($this->installation->path('Server', 'permissions.json')), true)['users'] ?? [];
        return array_filter(array_map(fn($user) => $user['groups'] ?? [], $users), fn($groups) => in_array(self::GROUP, $groups, true));
    }

    /** The file is written a moment after the answer. */
    private function membersAfter(array $before): array
    {
        for ($i = 0; $i < 10 && ($now = $this->members()) == $before; $i++) {
            usleep(200_000);
        }
        return $now;
    }

    /** @return array<string, string> from logs not looked at yet and what is known already */
    private function names(): array
    {
        $known = json_decode((string) @file_get_contents($this->namesFile), true) ?: ['time' => 0, 'names' => []];
        $found = [];
        $time = time();
        foreach (glob($this->installation->path('Server', 'logs', '*_server.log')) ?: [] as $file) {
            if (filemtime($file) < $known['time'] || !($handle = @fopen($file, 'rb'))) {
                continue;
            }
            while (($line = fgets($handle)) !== false) {
                if (str_contains($line, '[Universe|P]') && preg_match("/\[Universe\|P\] Adding player '(.+) \(([0-9a-f-]{36})\)/", $line, $m)) {
                    $found[$m[2]] = $m[1];
                }
            }
            fclose($handle);
        }
        return $found ? $this->remember($found, $time) : $known['names'];
    }

    private function remember(array $names, ?int $time = null): array
    {
        $known = json_decode((string) @file_get_contents($this->namesFile), true) ?: ['time' => 0, 'names' => []];
        $known = ['time' => $time ?? $known['time'], 'names' => $names + $known['names']];
        Files::write($this->namesFile, json_encode($known, JSON_UNESCAPED_UNICODE));
        return $known['names'];
    }
}
