<?php

namespace Tests;

use App\Hytale\Installation;
use App\Hytale\ModLog;
use App\Hytale\Server;
use App\Hytale\ServerException;

/** A Hytale server without Java: notes what is asked of it and boots unless told otherwise. */
class FakeServer extends Server
{
    /** @var list<string> */
    public array $calls = [];
    public bool $up = false;
    /** @var \Closure(): bool */
    public \Closure $boots;

    public function __construct(private Installation $installation)
    {
        $this->boots = fn() => true;
    }

    public function isUp(): bool { return $this->up; }
    public function start(bool $installStaged = false): void { $this->calls[] = 'start ' . $this->installation->version(); $this->up = true; }
    public function stop(): void { $this->calls[] = 'stop'; $this->up = false; }
    public function assertStartable(): void {}
    public function modLog(): ModLog { return new ModLog($this->installation); }
    public function waitUntilBooted(int $seconds): bool { return $this->up = ($this->boots)(); }

    public function ask(string $command, string $pattern, int $seconds, ?\Closure $onLine = null): array
    {
        $this->calls[] = $command;
        if (!$this->up) {
            throw new ServerException('Dafür muss der Server laufen.');
        }
        if ($command === 'backup') {
            @mkdir($this->installation->path('Server', 'backups'));
            $zip = new \ZipArchive();
            $zip->open($this->installation->path('Server', 'backups', 'x.zip'), \ZipArchive::CREATE);
            $zip->addFile($this->installation->path('Server', 'universe', 'worlds', 'default', 'config.json'), 'worlds/default/config.json');
            $zip->close();
            return ['', 'backups/x.zip'];
        }
        return [''];
    }
}
