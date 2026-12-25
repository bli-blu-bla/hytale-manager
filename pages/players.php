<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\Players as HytalePlayers;
use App\Jobs\Jobs;

class players extends Controller
{
    public function __construct(private readonly HytalePlayers $players, private readonly Jobs $jobs) {}

    #[Get('/')]
    public function show()
    {
        return view()->render('players', ['enabled' => $this->players->whitelistEnabled(), 'players' => $this->players->whitelist()]);
    }

    #[Post('/{action:add|remove|enable|disable}')]
    public function change(string $action)
    {
        session()->release();
        $this->jobs->assertIdle();
        switch ($action) {
            case 'add':
                return ['message' => $this->players->add(request()->string('name'))];
            case 'remove':
                $this->players->remove(request()->string('uuid'));
                return ['message' => 'Von der Whitelist entfernt.'];
            default:
                $this->players->enable($action === 'enable');
                return ['message' => $action === 'enable' ? 'Whitelist eingeschaltet.' : 'Whitelist ausgeschaltet.'];
        }
    }
}
