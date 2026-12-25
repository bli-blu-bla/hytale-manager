<?php

namespace Tests\Unit;

use App\Hytale\History;
use PHPUnit\Framework\TestCase;
use Tests\TempDirectory;

class HistoryTest extends TestCase
{
    use TempDirectory;

    private const string A = '11111111-2222-3333-4444-555555555555';

    private function log(string $begin, array $lines): void
    {
        $file = "$this->dir/2026-12-25_" . str_replace(':', '-', $begin) . '_server.log';
        $text = self::line($begin, 'HytaleServer', 'Starting HytaleServer');
        foreach ($lines as [$time, $logger, $message]) {
            $text .= self::line($time, $logger, $message);
        }
        file_put_contents($file, $text);
        touch($file, strtotime('2026-12-25 ' . ($lines ? end($lines)[0] : $begin) . ' UTC'));
    }

    private static function line(string $time, string $logger, string $message): string
    {
        return "[2026/12/25 $time   INFO]     [$logger] $message\n";
    }

    private static function join(string $time): array { return [$time, 'Universe|P', "Adding player 'Alice (" . self::A . ')']; }
    private static function leave(string $time): array { return [$time, 'Universe|P', "Removing player 'Alice' (" . self::A . ')']; }
    private static function stop(string $time, int $code = 0): array { return [$time, 'HytaleServer', "Shutting down... $code  'null'"]; }

    private function note(string $time, string $cause, ?int $minutes = null): void
    {
        file_put_contents("$this->dir/notes", json_encode(['time' => strtotime("2026-12-25 $time UTC"), 'cause' => $cause, 'minutes' => $minutes]) . "\n", FILE_APPEND);
    }

    /** @return list<string> oldest first */
    private function events(bool $up = false): array
    {
        $events = new History($this->dir, "$this->dir/notes", "$this->dir/cache.json")->events($up);
        return array_map(fn($e) => gmdate('H:i ', $e['time']) . $e['type'] . (isset($e['seconds']) ? " $e[seconds]" : ''), array_reverse($events));
    }

    public function testAnEveningWithPowerSavingAndWaking(): void
    {
        $this->log('10:00:00', [self::join('10:05:00'), self::leave('10:15:00'), self::leave('10:15:01'), self::stop('10:45:00')]);
        $this->note('10:44:59', 'idle', 30);
        $this->note('12:00:00', 'wake');
        $this->log('12:00:01', [self::join('12:01:00')]);
        $expected = ['10:00 start', '10:05 join', '10:15 leave 600', '10:45 idle', '12:00 wake', '12:01 join'];
        self::assertSame($expected, $this->events(up: true));
        self::assertSame($expected, $this->events(up: true), 'from the cache');
        self::assertSame([...$expected, '12:01 leave 0', '12:01 crash'], $this->events());
    }

    public function testStoppedByHandWithSomebodyOnline(): void
    {
        $this->note('08:00:00', 'idle', 30);
        $this->log('10:00:00', [self::join('10:05:00'), self::stop('10:06:00')]);
        self::assertSame(['10:00 start', '10:05 join', '10:06 leave 60', '10:06 stop'], $this->events());
    }

    public function testFaultyModAndNothingAtAll(): void
    {
        self::assertSame([], $this->events());
        $this->log('10:00:00', [self::stop('10:00:09', 9)]);
        self::assertSame(['10:00 start', '10:00 error'], $this->events());
    }

    public function testClearedKeepsTheLogsAndShowsWhatComesNext(): void
    {
        $this->log('10:00:00', [self::join('10:05:00'), self::stop('10:06:00')]);
        $this->note('10:05:30', 'cleared');
        self::assertSame(['10:06 leave 60', '10:06 stop'], $this->events());

        $file = "$this->dir/2026-12-25_10-00-00_server.log";
        file_put_contents($file, preg_replace('#^\[\S+ \S+#m', '[' . gmdate('Y/m/d H:i:s', time() - 60), (string) file_get_contents($file)));
        file_put_contents("$this->dir/notes", '');
        self::assertCount(4, $this->events());
        new History($this->dir, "$this->dir/notes", "$this->dir/cache.json")->clear();
        self::assertSame([], $this->events());
        self::assertFileExists($file);
    }

    public function testChatCannotFakeAnything(): void
    {
        $this->log('10:00:00', [['10:01:00', 'Chat', "[Universe|P] Adding player 'Fake (" . self::A . ')'], ['10:01:00', 'Chat', "Shutting down... 9"]]);
        self::assertSame(['10:00 start'], $this->events(up: true));
    }
}
