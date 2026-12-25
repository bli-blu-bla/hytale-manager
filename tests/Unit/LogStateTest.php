<?php

namespace Tests\Unit;

use App\Hytale\LogState;
use PHPUnit\Framework\TestCase;
use Tests\TempDirectory;

class LogStateTest extends TestCase
{
    use TempDirectory;

    private const string A = '11111111-2222-3333-4444-555555555555';
    private const string B = '99999999-2222-3333-4444-555555555555';

    private function log(string $lines, string $file = '2026-12-25_10-00-00_server.log'): void
    {
        file_put_contents("$this->dir/$file", $lines, FILE_APPEND);
    }

    private static function line(string $logger, string $message, string $time = '10:00:00'): string
    {
        return "[2026/12/25 $time   INFO]     [$logger] $message\e[m\n";
    }

    private function read(string $start = '10:00:00'): array
    {
        return new LogState($this->dir, "$this->dir/cache.json")->read(strtotime("2026-12-25 $start UTC"));
    }

    public function testNoLogMeansNotBooted(): void
    {
        self::assertSame(['booted' => false, 'players' => [], 'idle_since' => null], $this->read());
    }

    public function testFollowsTheLogAcrossCalls(): void
    {
        $this->log(self::line('HytaleServer', 'Starting'));
        self::assertFalse($this->read()['booted']);

        $this->log(self::line('HytaleServer', '   Hytale Server Booted! [Multiplayer] took 9sec'));
        $this->log(self::line('Universe|P', "Adding player 'Alice (" . self::A . ')'));
        $this->log(self::line('Universe|P', "Adding player 'Bob (" . self::B . ')'));
        self::assertSame(['booted' => true, 'players' => [self::A => 'Alice', self::B => 'Bob'], 'idle_since' => null], $this->read());

        // Leaving a world is not leaving the server.
        $this->log(self::line('PlayerSystems', "Removing player 'Alice (Alice)' from world 'default' (" . self::A . ')'));
        $this->log(self::line('Universe|P', "Removing player 'Bob' (" . self::B . ')'));
        self::assertSame([self::A => 'Alice'], $this->read()['players']);
    }

    public function testHalfWrittenLineIsReadOnceComplete(): void
    {
        $line = self::line('Universe|P', "Adding player 'Alice (" . self::A . ')');
        $this->log(self::line('HytaleServer', 'Starting') . substr($line, 0, 60));
        self::assertSame([], $this->read()['players']);
        $this->log(substr($line, 60));
        self::assertSame([self::A => 'Alice'], $this->read()['players']);
    }

    public function testChatCannotFakeAPlayer(): void
    {
        $this->log(self::line('Chat', "x: [Universe|P] Adding player 'Fake (" . self::A . ')'));
        self::assertSame([], $this->read()['players']);
    }

    public function testLogOfAnEarlierRunIsIgnored(): void
    {
        $this->log(self::line('HytaleServer', 'Hytale Server Booted!'));
        self::assertTrue($this->read()['booted']);
        self::assertFalse($this->read('11:00:00')['booted']);
    }

    public function testNewLogStartsOver(): void
    {
        $this->log(self::line('HytaleServer', 'Hytale Server Booted!') . self::line('Universe|P', "Adding player 'Alice (" . self::A . ')'));
        $this->read();
        $this->log(self::line('HytaleServer', 'Starting', '10:05:00'), '2026-12-25_10-05-00_server.log');
        self::assertSame(['booted' => false, 'players' => [], 'idle_since' => null], $this->read());
    }

    public function testKnowsSinceWhenNobodyIsOnline(): void
    {
        $this->log(self::line('HytaleServer', 'Starting'));
        self::assertNull($this->read()['idle_since']);
        $this->log(self::line('HytaleServer', 'Hytale Server Booted!', '10:00:09'));
        self::assertSame(strtotime('2026-12-25 10:00:09 UTC'), $this->read()['idle_since']);

        $this->log(self::line('Universe|P', "Adding player 'Alice (" . self::A . ')', '10:10:00'));
        self::assertNull($this->read()['idle_since']);
        $this->log(self::line('Universe|P', "Removing player 'Alice' (" . self::A . ')', '10:20:00'));
        // Somebody who never got in is taken off the list as well.
        $this->log(self::line('Universe|P', "Removing player 'Bob' (" . self::B . ')', '10:30:00'));
        self::assertSame(strtotime('2026-12-25 10:20:00 UTC'), $this->read()['idle_since']);
    }
}
