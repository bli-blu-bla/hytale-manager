<?php

use App\Auth\Password;
use App\Auth\RateLimiter;
use App\Hytale\Installation;
use App\Hytale\LogState;
use App\Procd\Procd;

use function DI\factory;

/*
 * Everything not listed here is autowired. Services live as long as the request.
 */
return [
    Procd::class => factory(fn() => new Procd(config('hytale.socket'))),
    Installation::class => factory(fn() => new Installation(config('hytale.directory'))),
    LogState::class => factory(fn(Installation $i) => new LogState($i->path('Server', 'logs'), root('var', 'log-state.json'))),
    Password::class => factory(fn() => new Password(root('storage', 'password.hash'))),
    RateLimiter::class => factory(fn() => new RateLimiter(root('var', 'login-attempts.json'))),
];
