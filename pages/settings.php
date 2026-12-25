<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\IdleStop;
use App\Hytale\Settings as HytaleSettings;
use App\Jobs\Jobs;

class settings extends Controller
{
    public function __construct(private readonly HytaleSettings $settings, private readonly Jobs $jobs, private readonly IdleStop $idle) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('settings', $this->settings->get() + ['idle' => $this->idle->settings()]);
    }

    #[Post('/save')]
    public function save()
    {
        session()->release();
        ignore_user_abort(true);
        set_time_limit(180);
        $this->jobs->assertIdle();
        $this->settings->save(
            request()->string('name'),
            request()->string('motd'),
            request()->string('password'),
            (int) request()->string('max_players'),
            (int) request()->string('view_radius'),
        );
        return ['message' => 'Einstellungen gespeichert.'];
    }

    #[Post('/idle')]
    public function idle()
    {
        $enabled = request()->boolean('enabled');
        $this->idle->save($enabled, (int) request()->string('minutes'), request()->boolean('wake'));
        return ['message' => $enabled ? 'Energiesparmodus ist an.' : 'Energiesparmodus ist aus.'];
    }
}
