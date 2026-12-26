<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\IdleStop;
use App\Hytale\Server as HytaleServer;
use App\Hytale\ServerException;
use App\Jobs\Jobs;

/** State and start/stop, as JSON for the page's scripts. */
class server extends Controller
{
    public function __construct(private readonly HytaleServer $server, private readonly Jobs $jobs, private readonly IdleStop $idle) {}

    #[Get('/state')]
    public function state()
    {
        session()->release();
        return $this->answer();
    }

    #[Post('/dismiss')]
    public function dismiss()
    {
        $this->jobs->dismiss();
        return $this->answer();
    }

    /** The first installation, into an empty folder. */
    #[Post('/setup')]
    public function setup()
    {
        $this->jobs->start('setup', 'Server wird eingerichtet');
        return ['job' => true];
    }

    private function answer(): array
    {
        $job = $this->jobs->current();
        $status = $this->server->status();
        return $status + $this->idle->status($status) + ['job' => $job ? array_intersect_key($job, array_flip(['id', 'title', 'state', 'message', 'percent', 'link'])) : null];
    }

    #[Post('/{action:start|stop|restart}')]
    public function act(string $action)
    {
        session()->release();
        // A stop takes as long as the server needs to save; a restart must
        // reach its second half even if the tab is closed meanwhile.
        ignore_user_abort(true);
        set_time_limit(180);

        $this->jobs->assertIdle();
        $installStaged = request()->boolean('install_staged');
        try {
            match ($action) {
                'start' => $this->server->start($installStaged),
                'stop' => $this->server->stop(),
                'restart' => $this->server->restart($installStaged),
            };
        } catch (ServerException $e) {
            return response()->json(['error' => $e->getMessage(), 'staged' => $e->staged], 409);
        }
        return $this->answer();
    }
}
