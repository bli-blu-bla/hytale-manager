<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Backups;
use App\Hytale\Worlds as HytaleWorlds;
use App\Hytale\ServerException;
use App\Hytale\WorldSettings;
use App\Jobs\Jobs;

class worlds extends Controller
{
    public function __construct(
        private readonly HytaleWorlds $worlds,
        private readonly WorldSettings $settings,
        private readonly Backups $backups,
        private readonly Jobs $jobs,
    ) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('worlds', ['worlds' => $this->worlds->list(), 'backups' => $this->backups->list()]);
    }

    #[Get('/settings')]
    public function settings()
    {
        $world = (string) request()->query('world', '');
        try {
            $settings = $this->settings->get($world);
        } catch (ServerException) {
            // Deleted meanwhile, or an old bookmark.
            return response()->redirect('/worlds');
        }
        $minutes = fn(?int $seconds) => $seconds === null ? '' : (string) round($seconds / 60, 2);
        $seed = $settings['seed'];
        unset($settings['seed']);
        return view()->render('world', [
            'world' => $world,
            'seed' => $seed,
            'form' => ['day' => $minutes($settings['day']), 'night' => $minutes($settings['night']),
                'death_items' => (string) $settings['death_items'], 'death_durability' => (string) $settings['death_durability']] + $settings,
        ]);
    }

    #[Post('/settings')]
    public function saveSettings()
    {
        session()->release();
        ignore_user_abort(true);
        set_time_limit(180);
        $this->jobs->assertIdle();
        $seconds = fn(string $minutes) => $minutes === '' ? null : (int) round((float) $minutes * 60);
        $restarted = $this->settings->save(request()->string('world'), [
            'game_mode' => request()->string('game_mode'),
            'death' => request()->string('death'),
            'death_items' => (float) request()->string('death_items'),
            'death_durability' => (float) request()->string('death_durability'),
            'pvp' => request()->boolean('pvp'),
            'fall_damage' => request()->boolean('fall_damage'),
            'creatures' => request()->boolean('creatures'),
            'time_paused' => request()->boolean('time_paused'),
            'day' => $seconds(request()->string('day')),
            'night' => $seconds(request()->string('night')),
        ]);
        return ['message' => $restarted ? 'Gespeichert, der Server startet neu.' : 'Gespeichert.'];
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
