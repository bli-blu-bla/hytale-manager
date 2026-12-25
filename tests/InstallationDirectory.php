<?php

namespace Tests;

use App\Hytale\Backups;
use App\Hytale\Installation;

/** An installed 0.8.3 with one world. */
trait InstallationDirectory
{
    use TempDirectory { setUp as makeDirectory; }

    protected Installation $installation;
    protected FakeServer $server;
    protected Backups $backups;

    protected function setUp(): void
    {
        $this->makeDirectory();
        $this->jar('Server/HytaleServer.jar', '0.8.3');
        $this->put('Assets.zip', 'old assets');
        $this->put('start.sh', 'old start');
        $this->put('Server/Licenses/old.txt', 'old');
        $this->put('Server/config.json', '{"Version":4,"ServerName":"Alt","Modules":{},"Defaults":{"World":"default"}}');
        $this->put('Server/permissions.json', '{"users":{}}');
        $this->put('Server/universe/worlds/default/config.json', 'world');
        $this->put('Server/universe/worlds/default/db/1.sst', 'data');
        $this->put('Server/universe/worlds/zweite/config.json', 'world 2');
        $this->installation = new Installation($this->dir);
        $this->server = new FakeServer($this->installation);
        $this->backups = new Backups($this->installation, $this->server);
    }

    protected function put(string $path, string $content): void
    {
        @mkdir(dirname("$this->dir/$path"), recursive: true);
        file_put_contents("$this->dir/$path", $content);
    }

    protected function get(string $path): string|false
    {
        return @file_get_contents("$this->dir/$path");
    }
}
