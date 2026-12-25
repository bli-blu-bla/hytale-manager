<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Controller;
use App\Hytale\History as HytaleHistory;
use App\Hytale\Server as HytaleServer;

class history extends Controller
{
    private const array MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public function __construct(private readonly HytaleHistory $history, private readonly HytaleServer $server) {}

    #[Get('/')]
    public function show()
    {
        session()->release();
        $days = [];
        foreach ($this->history->events(up: in_array($this->server->status()['state'], ['running', 'starting', 'stopping', 'external'], true)) as $event) {
            $days[self::day($event['time'])][] = $event + self::describe($event);
        }
        return view()->render('history', ['days' => $days]);
    }

    #[Post('/clear')]
    public function clear()
    {
        $this->history->clear();
        return ['message' => 'Verlauf geleert.'];
    }

    /** @return array{icon: ?string, text: string} without an icon: a player */
    private static function describe(array $event): array
    {
        [$icon, $text] = match ($event['type']) {
            'start' => ['play', 'Server gestartet'],
            'wake' => ['bell-ringing', 'Server durch einen Beitrittsversuch aufgeweckt'],
            'join' => [null, 'ist beigetreten'],
            'leave' => [null, 'ist gegangen, war ' . self::duration($event['seconds']) . ' online'],
            'stop' => ['stop', 'Server gestoppt'],
            'idle' => ['moon', "Server nach {$event['minutes']} Minuten ohne Spieler schlafen gelegt"],
            'error' => ['warning-circle', "Server hat sich mit Fehler {$event['code']} beendet"],
            'crash' => ['warning-circle', 'Server unerwartet beendet'],
        };
        return ['icon' => $icon, 'text' => $text];
    }

    private static function duration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        return match (true) {
            $minutes < 1 => 'unter 1 min',
            $minutes < 60 => "$minutes min",
            default => intdiv($minutes, 60) . ' h ' . $minutes % 60 . ' min',
        };
    }

    private static function day(int $time): string
    {
        return match (date('Y-m-d', $time)) {
            date('Y-m-d') => 'Heute',
            date('Y-m-d', strtotime('yesterday')) => 'Gestern',
            default => date('j. ', $time) . self::MONTHS[date('n', $time) - 1] . (date('Y', $time) === date('Y') ? '' : date(' Y', $time)),
        };
    }
}
