<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Server as HytaleServer;
use App\Procd\ProcdException;

class console extends Controller
{
    /** How long a request waits for new output. Holds a PHP thread meanwhile. */
    private const int WAIT_MS = 15_000;

    public function __construct(private readonly HytaleServer $server) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('console');
    }

    /** Without `since` the newest lines at once, otherwise waits for newer ones. */
    #[Get('/lines')]
    public function lines()
    {
        session()->release();
        set_time_limit(60);
        $since = request()->query('since');
        $since = is_string($since) && ctype_digit($since) ? (int) $since : null;
        try {
            return $this->server->console($since, $since === null ? 0 : self::WAIT_MS);
        } catch (ProcdException $e) {
            return response()->json(['error' => $e->userMessage()], 502);
        }
    }

    #[Post('/send')]
    public function send()
    {
        session()->release();
        // The console takes commands without the slash used in the game.
        $command = ltrim(request()->string('command'), '/');
        if ($command === '' || strlen($command) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $command)) {
            return response()->json(['error' => 'Bitte einen einzeiligen Befehl eingeben.'], 422);
        }
        try {
            $this->server->send($command);
        } catch (ProcdException $e) {
            return response()->json(['error' => $e->userMessage()], 409);
        }
        return ['sent' => $command];
    }
}
