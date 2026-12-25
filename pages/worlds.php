<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Backups;
use App\Hytale\Worlds as HytaleWorlds;
use App\Jobs\Jobs;

class worlds extends Controller
{
    public function __construct(
        private readonly HytaleWorlds $worlds,
        private readonly Backups $backups,
        private readonly Jobs $jobs,
    ) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('worlds', ['worlds' => $this->worlds->list(), 'backups' => $this->backups->list()]);
    }

    #[Post('/create')]
    public function create()
    {
        session()->release();
        $this->jobs->assertIdle();
        $name = request()->string('name');
        $this->worlds->create($name);
        return ['message' => "Welt „{$name}“ angelegt."];
    }

    #[Post('/default')]
    public function setDefault()
    {
        session()->release();
        $this->jobs->assertIdle();
        $name = request()->string('name');
        $this->worlds->setDefault($name);
        return ['message' => "Neue Spieler starten jetzt in „{$name}“."];
    }

    #[Post('/delete')]
    public function delete()
    {
        $this->jobs->start('world-delete', 'Welt löschen', ['name' => request()->string('name')]);
        return ['job' => true];
    }

    #[Post('/backup')]
    public function backup()
    {
        $this->jobs->start('backup', 'Backup');
        return ['job' => true];
    }

    #[Post('/restore')]
    public function restore()
    {
        $this->jobs->start('restore', 'Wiederherstellung', ['id' => request()->string('id')]);
        return ['job' => true];
    }

    #[Post('/delete-backup')]
    public function deleteBackup()
    {
        $this->jobs->assertIdle();
        $this->backups->delete(request()->string('id'));
        return ['message' => 'Backup gelöscht.'];
    }
}
