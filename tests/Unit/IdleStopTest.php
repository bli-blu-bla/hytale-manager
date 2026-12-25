<?php

namespace Tests\Unit;

use App\Hytale\History;
use App\Hytale\IdleStop;
use App\Hytale\Installation;
use App\Hytale\LogState;
use App\Hytale\ServerException;
use App\Jobs\Jobs;
use App\Procd\Procd;
use PHPUnit\Framework\TestCase;
use Tests\FakeServer;
use Tests\TempDirectory;

class IdleStopTest extends TestCase
{
    use TempDirectory { setUp as makeDirectory; }

    private FakeServer $server;
    private Jobs $jobs;
    private IdleStop $idle;

    protected function setUp(): void
    {
        $this->makeDirectory();
        $this->server = new class(new Installation($this->dir)) extends FakeServer {
            public array $status = [];
            public function status(): array { return $this->status; }
            public function stop(): void { parent::stop(); $this->status = ['state' => 'stopped', 'players' => [], 'idle_since' => null]; }
        };
        $this->jobs = new Jobs(new class('') extends Procd { public function start(string $key): void {} }, "$this->dir/job.json");
        $this->idle = new IdleStop($this->server, $this->jobs, new LogState($this->dir, "$this->dir/cache.json"), new History($this->dir, "$this->dir/notes", "$this->dir/history.json"), "$this->dir/idle.json", "$this->dir/note.json");
        touch("$this->dir/2026-12-25_10-00-00_server.log");
        $this->put();
    }

    /** By default empty for an hour. */
    private function put(string $state = 'running', array $players = [], int $minutes = 60): void
    {
        $this->server->status = ['state' => $state, 'players' => $players, 'idle_since' => $players ? null : time() - $minutes * 60];
    }

    /** Switched on long ago. */
    private function enable(int $minutes = 30): void
    {
        file_put_contents("$this->dir/idle.json", json_encode(['enabled' => true, 'minutes' => $minutes, 'since' => 0]));
    }

    public function testIsOffUnlessSwitchedOn(): void
    {
        self::assertFalse($this->idle->check());
        self::assertNull($this->idle->status($this->server->status())['idle_stop_at']);
        self::assertSame([], $this->server->calls);
    }

    public function testStopsAnEmptyServerAndSaysSoUntilItRanAgain(): void
    {
        $this->enable();
        self::assertTrue($this->idle->check());
        self::assertSame(['stop'], $this->server->calls);
        self::assertSame(30, $this->idle->status($this->server->status())['idle_stopped']['minutes']);
        self::assertFalse($this->idle->check());

        touch("$this->dir/2026-12-25_12-00-00_server.log");
        self::assertNull($this->idle->status($this->server->status())['idle_stopped']);
    }

    public function testLeavesTheServerAloneOtherwise(): void
    {
        $this->enable();
        foreach ([['running', ['Alice']], ['running', [], 29], ['starting'], ['stopping'], ['external'], ['crashed']] as $status) {
            $this->put(...$status);
            self::assertFalse($this->idle->check(), json_encode($status));
        }
        self::assertSame([], $this->server->calls);
    }

    public function testCountsFromWhenItWasSwitchedOn(): void
    {
        $this->idle->save(true, 30, false);
        self::assertFalse($this->idle->check());
        self::assertEqualsWithDelta(time() + 1800, $this->idle->status($this->server->status())['idle_stop_at'], 2);
    }

    public function testWaitsForAJob(): void
    {
        $this->enable();
        $this->jobs->start('backup', 'Backup');
        self::assertFalse($this->idle->check());
        $this->jobs->write(['state' => 'done'] + $this->jobs->read());
        self::assertTrue($this->idle->check());
    }

    public function testAJoinStartsAStoppedServerWithAndWithoutPowerSaving(): void
    {
        $this->put('stopped');
        self::assertFalse($this->idle->wakes($this->server->status()));
        foreach ([true, false] as $powerSaving) {
            $this->idle->save($powerSaving, 30, true);
            self::assertTrue($this->idle->wakes($this->server->status()));
        }
        foreach (['running', 'starting', 'stopping', 'external', 'crashed', 'failed', 'unavailable'] as $state) {
            $this->put($state);
            self::assertFalse($this->idle->wakes($this->server->status()), $state);
        }
    }

    public function testRefusesUselessTimes(): void
    {
        $this->expectException(ServerException::class);
        $this->idle->save(true, 0, false);
    }
}
