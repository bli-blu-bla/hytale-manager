<?php

namespace App\Hytale;

use App\Helper\Files;
use App\Jobs\Progress;

class Worlds
{
    public const string NAME = '/^[A-Za-z0-9_-]{1,40}$/';

    public function __construct(
        private readonly Installation $installation,
        private readonly Server $server,
        private readonly Backups $backups,
    ) {}

    /** @return list<array{name: string, size: int, default: bool}> */
    public function list(): array
    {
        $default = $this->installation->config()['Defaults']['World'] ?? 'default';
        $worlds = [];
        foreach (glob($this->installation->path('Server', 'universe', 'worlds', '*', 'config.json')) ?: [] as $config) {
            $name = basename(dirname($config));
            // The game's temporary dungeons; they come and go by themselves.
            if (!str_starts_with($name, 'instance-')) {
                $worlds[] = ['name' => $name, 'size' => Files::size(dirname($config)), 'default' => $name === $default];
            }
        }
        usort($worlds, fn($a, $b) => [$b['default'], $a['name']] <=> [$a['default'], $b['name']]);
        return $worlds;
    }

    public function create(string $name): void
    {
        if (!preg_match(self::NAME, $name)) {
            throw new ServerException('Der Name darf nur Buchstaben, Ziffern, - und _ enthalten (höchstens 40 Zeichen).');
        }
        if (file_exists($this->installation->path('Server', 'universe', 'worlds', $name))) {
            throw new ServerException("Die Welt „{$name}“ gibt es schon.");
        }
        $this->server->ask("world add $name", '/^Created world "' . $name . '"/', 60);
    }

    public function setDefault(string $name): void
    {
        $this->directory($name);
        if ($this->server->isUp()) {
            $this->server->ask("world setdefault $name", "/^Set default world to $name/", 15);
        }
        // Also with the server running: it keeps the new value in memory and
        // only writes it with its next save, which a crash would skip.
        $this->installation->changeConfig(function (\stdClass $config) use ($name) {
            $config->Defaults ??= new \stdClass();
            $config->Defaults->World = $name;
        });
    }

    public function delete(string $name, Progress $progress): string
    {
        $directory = $this->directory($name);
        foreach ($this->list() as $world) {
            if ($world['name'] === $name && $world['default']) {
                throw new ServerException('Das ist die Standardwelt. Wähle zuerst eine andere.');
            }
        }
        $this->backups->create('world', $progress);
        $progress->step("Welt „{$name}“ wird gelöscht");
        if ($this->server->isUp()) {
            $this->server->ask("world remove $name", "/^Removed world $name|^World doesn't exist!/", 60);
        }
        Files::delete($directory);
        return "Welt „{$name}“ gelöscht. Sie steckt noch im Backup von eben.";
    }

    /** Of an existing world; refuses anything else, so the name is safe to use. */
    public function directory(string $name): string
    {
        $directory = $this->installation->path('Server', 'universe', 'worlds', $name);
        if (!preg_match(self::NAME, $name) || !is_dir($directory)) {
            throw new ServerException('Diese Welt gibt es nicht mehr.');
        }
        return $directory;
    }
}
