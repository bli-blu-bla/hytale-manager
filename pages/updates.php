<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Updater;
use App\Jobs\Jobs;

class updates extends Controller
{
    public function __construct(private readonly Updater $updater, private readonly Jobs $jobs) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('updates', $this->updater->status());
    }

    #[Post('/check')]
    public function check()
    {
        session()->release();
        $latest = $this->updater->check();
        return ['message' => $latest === $this->updater->status()['installed'] ? 'Der Server ist aktuell.' : "Version $latest ist verfügbar."];
    }

    #[Post('/install')]
    public function install()
    {
        $this->jobs->start('update', 'Server-Update');
        return ['job' => true];
    }

    #[Post('/rollback')]
    public function rollback()
    {
        $this->jobs->start('rollback', 'Rückkehr zur alten Version');
        return ['job' => true];
    }

    #[Post('/signin')]
    public function signIn()
    {
        $this->jobs->start('downloader', 'Anmeldung bei Hytale');
        return ['job' => true];
    }
}
