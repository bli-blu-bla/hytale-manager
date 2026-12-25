<?php

use App\Auth\Password;
use App\Auth\RateLimiter;
use App\Hytale\IdleStop;
use App\Hytale\Installation;
use App\Hytale\LogState;
use App\Hytale\Backups;
use App\Hytale\Players;
use App\Hytale\Server;
use App\Hytale\Updater;
use App\Jobs\Jobs;
use App\Mods\CurseForge;
use App\Mods\Mods;
use App\Procd\Procd;
use App\Wake\Doorbell;
use App\Wake\Knocks;

use function DI\factory;

/*
 * Everything not listed here is autowired. Services live as long as the request.
 */
return [
    Procd::class => factory(fn() => new Procd(config('hytale.socket'))),
    Installation::class => factory(fn() => new Installation(config('hytale.directory'))),
    LogState::class => factory(fn(Installation $i) => new LogState($i->path('Server', 'logs'), root('var', 'log-state.json'))),
    Jobs::class => factory(fn(Procd $procd) => new Jobs($procd, root('var', 'job.json'))),
    IdleStop::class => factory(fn(Server $s, Jobs $j, LogState $l) => new IdleStop($s, $j, $l, root('storage', 'idle.json'), root('storage', 'idle-stop.json'))),
    Doorbell::class => factory(fn(Server $s, IdleStop $i, Jobs $j) => new Doorbell($s, $i, $j, new Knocks(), config('hytale.address'))),
    Updater::class => factory(fn(Installation $i, Server $s, Backups $b) => new Updater($i, $s, $b, root('var', 'update-check.json'))),
    Players::class => factory(fn(Installation $i, Server $s) => new Players($i, $s, root('storage', 'players.json'))),
    CurseForge::class => factory(fn() => new CurseForge(config('curseforge.key'), config('curseforge.game'), config('curseforge.class'))),
    Mods::class => factory(fn(Installation $i, CurseForge $c) => new Mods($i, $c, root('storage', 'mods.json'))),
    Password::class => factory(fn() => new Password(root('storage', 'password.hash'))),
    RateLimiter::class => factory(fn() => new RateLimiter(root('var', 'login-attempts.json'))),
];
