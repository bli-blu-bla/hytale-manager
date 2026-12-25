<?php

namespace Tests\Unit;

use App\Hytale\Installation;
use App\Hytale\LogState;
use App\Hytale\Server;
use App\Hytale\ServerException;
use App\Procd\Procd;
use App\Procd\ProcdException;
use PHPUnit\Framework\TestCase;
use Tests\TempDirectory;

class ServerTest extends TestCase
{
    use TempDirectory { setUp as makeDirectory; }

    /** @var list<string> */
    public array $calls = [];

    protected function setUp(): void
    {
        $this->makeDirectory();
        $this->jar('Server/HytaleServer.jar', '0.8.3');
        touch("$this->dir/start.sh");
        touch("$this->dir/Assets.zip");
        file_put_contents("$this->dir/Server/config.json", '{"ServerName":"Testwelt","MaxPlayers":20}');
    }

    private function server(array $info = [], ?ProcdException $stopError = null, array $lines = []): Server
    {
        $procd = new class($this, $info, $stopError, $lines) extends Procd {
            public function __construct(private ServerTest $test, private array $info, private ?ProcdException $stopError, private array $lines) {}
            public function get(string $key): array { return $this->info + ['state' => 'stopped']; }
            public function start(string $key): void { $this->test->calls[] = 'start'; }
            public function stop(string $key): void { $this->test->calls[] = 'stop'; if ($this->stopError) throw $this->stopError; }
            public function console(string $key, ?int $since = null, int $limit = 1000, int $waitMs = 0): array { return ['lines' => $this->lines, 'next' => 1, 'dropped' => false]; }
        };
        return new Server($procd, new Installation($this->dir), new LogState("$this->dir/Server/logs", "$this->dir/cache.json"));
    }

    public function testStatusOfAStoppedServer(): void
    {
        $status = $this->server()->status();
        self::assertSame(['stopped', 'Testwelt', '0.8.3', null, 20], [$status['state'], $status['name'], $status['version'], $status['staged'], $status['max_players']]);
    }

    public function testRunningCountsAsStartingUntilBooted(): void
    {
        $server = $this->server(['state' => 'running', 'started_at' => '2026-12-25T11:00:00+01:00', 'uptime_seconds' => 5]);
        self::assertSame('starting', $server->status()['state']);

        mkdir("$this->dir/Server/logs");
        file_put_contents("$this->dir/Server/logs/2026-12-25_10-00-01_server.log", "[2026/12/25 10:00:01   INFO]   [HytaleServer] Hytale Server Booted!\n");
        self::assertSame('running', $server->status()['state']);
    }

    public function testMissingInstallationIsExplained(): void
    {
        unlink("$this->dir/Assets.zip");
        self::assertStringContainsString('Assets.zip fehlt', $this->server()->status()['error']);
        $this->expectException(ServerException::class);
        $this->server()->start();
    }

    public function testStagedUpdateNeedsConsentForStart(): void
    {
        $this->jar('updater/staging/Server/HytaleServer.jar', '0.9.0');
        try {
            $this->server()->start();
            self::fail('started');
        } catch (ServerException $e) {
            self::assertSame('0.9.0', $e->staged);
        }
        self::assertSame([], $this->calls);
        $this->server()->start(installStaged: true);
        self::assertSame(['start'], $this->calls);
    }

    public function testRefusedRestartLeavesTheServerRunning(): void
    {
        $this->jar('updater/staging/Server/HytaleServer.jar', '0.9.0');
        try {
            $this->server()->restart();
            self::fail('restarted');
        } catch (ServerException) {
        }
        self::assertSame([], $this->calls);
    }

    public function testRestartAlsoStartsAStoppedServerButNotAfterAFailedStop(): void
    {
        $this->server(stopError: new ProcdException('', ProcdException::ALREADY))->restart();
        self::assertSame(['stop', 'start'], $this->calls);

        $this->calls = [];
        try {
            $this->server(stopError: new ProcdException('', ProcdException::UNREACHABLE))->restart();
            self::fail('restarted');
        } catch (ProcdException) {
        }
        self::assertSame(['stop'], $this->calls);
    }

    public function testNeverStartsASecondServerInTheSameFolder(): void
    {
        $process = proc_open([PHP_BINARY, '-r', 'sleep(20);', 'HytaleServer.jar'], [], $pipes, "$this->dir/Server");
        try {
            usleep(200_000);
            self::assertSame('external', $this->server()->status()['state']);
            try {
                $this->server()->start(installStaged: true);
                self::fail('started');
            } catch (ServerException $e) {
                self::assertStringContainsString('läuft schon ein Server', $e->getMessage());
            }
            self::assertSame([], $this->calls);
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }

    public function testConsoleStripsTerminalCodes(): void
    {
        $chunk = $this->server(lines: [['text' => "\e[33mAchtung\e[m\tÜber\x07"]])->console(null, 0);
        self::assertSame("Achtung\tÜber", $chunk['lines'][0]['text']);
    }
}
