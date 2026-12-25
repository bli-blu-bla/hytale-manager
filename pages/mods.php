<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Installation;
use App\Hytale\Server;
use App\Hytale\ServerException;
use App\Jobs\Jobs;
use App\Mods\CurseForge;
use App\Mods\Mods as ModFiles;

class mods extends Controller
{
    private const int PER_PAGE = 20;

    public function __construct(
        private readonly ModFiles $mods,
        private readonly CurseForge $curseForge,
        private readonly Installation $installation,
        private readonly Server $server,
        private readonly Jobs $jobs,
    ) {}

    #[Get('/')]
    public function show()
    {
        $list = $this->mods->list();
        $status = $this->server->status();
        return view()->render('mods.installed', $list + [
            'configured' => $this->curseForge->configured(),
            // Changed since the server started: not loaded yet.
            'pending' => $status['uptime'] !== null && $list['changed_at'] > time() - $status['uptime'],
        ]);
    }

    #[Get('/search')]
    public function search()
    {
        session()->release();
        $text = mb_substr(trim((string) request()->query('q', '')), 0, 100);
        $page = max(1, min(500, (int) request()->query('page', 1)));
        $data = ['text' => $text, 'page' => $page, 'pages' => 1, 'mods' => [], 'error' => null, 'version' => $this->installation->version()];
        try {
            $result = $this->mods->search($text, ($page - 1) * self::PER_PAGE);
            $data = ['mods' => $result['mods'], 'pages' => max(1, (int) ceil(min($result['total'], 10_000) / self::PER_PAGE))] + $data;
        } catch (ServerException $e) {
            $data['error'] = $e->getMessage();
        }
        return view()->render('mods.search', $data);
    }

    #[Post('/check')]
    public function check()
    {
        session()->release();
        set_time_limit(120);
        $this->jobs->assertIdle();
        $this->mods->check();
        $updates = count(array_filter(array_column($this->mods->list()['mods'], 'update')));
        return ['message' => $updates ? ($updates === 1 ? 'Ein Update gefunden.' : "$updates Updates gefunden.") : 'Alle Mods sind aktuell.'];
    }

    #[Post('/install')]
    public function install()
    {
        $this->jobs->start('mod-install', 'Mod installieren', ['mod' => (int) request()->string('mod')]);
        return ['job' => true];
    }

    /** Without `file` every mod that has an update. */
    #[Post('/update')]
    public function update()
    {
        $file = request()->string('file');
        $this->jobs->start('mod-update', $file === '' ? 'Mods aktualisieren' : 'Mod aktualisieren', ['files' => $file === '' ? [] : [$file]]);
        return ['job' => true];
    }

    #[Post('/revert')]
    public function revert()
    {
        $this->jobs->assertIdle();
        $this->mods->revert(request()->string('file'));
        return ['message' => 'Die vorige Version ist zurück.'];
    }

    #[Post('/remove')]
    public function remove()
    {
        $this->jobs->assertIdle();
        $this->mods->remove(request()->string('file'));
        return ['message' => 'Mod entfernt.'];
    }
}
