<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Server as HytaleServer;
use App\Hytale\ServerException;
use App\Procd\ProcdException;

/** State and start/stop, as JSON for the page's scripts. */
class server extends Controller
{
    public function __construct(private readonly HytaleServer $server) {}

    #[Get('/state')]
    public function state()
    {
        session()->release();
        return $this->server->status();
    }

    #[Post('/{action:start|stop|restart}')]
    public function act(string $action)
    {
        session()->release();
        // A stop takes as long as the server needs to save; a restart must
        // reach its second half even if the tab is closed meanwhile.
        ignore_user_abort(true);
        set_time_limit(180);

        $installStaged = request()->boolean('install_staged');
        try {
            match ($action) {
                'start' => $this->server->start($installStaged),
                'stop' => $this->server->stop(),
                'restart' => $this->server->restart($installStaged),
            };
        } catch (ServerException $e) {
            return response()->json(['error' => $e->getMessage(), 'staged' => $e->staged], 409);
        } catch (ProcdException $e) {
            return response()->json(['error' => $e->userMessage()], 502);
        }
        return $this->server->status();
    }
}
