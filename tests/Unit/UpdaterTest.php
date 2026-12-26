<?php

namespace Tests\Unit;

use App\Helper\Files;
use App\Hytale\ServerException;
use App\Hytale\Setup;
use App\Hytale\Updater;
use App\Jobs\Progress;
use PHPUnit\Framework\TestCase;
use Tests\InstallationDirectory;

/** With a shell script in place of Hytale's downloader. */
class UpdaterTest extends TestCase
{
    use InstallationDirectory { setUp as makeInstallation; }

    private Updater $updater;

    protected function setUp(): void
    {
        $this->makeInstallation();
        $this->jar('src/Server/HytaleServer.jar', '0.9.0');
        $zip = new \ZipArchive();
        $zip->open("$this->dir/src/new.zip", \ZipArchive::CREATE);
        $zip->addFile("$this->dir/src/Server/HytaleServer.jar", 'Server/HytaleServer.jar');
        $zip->addFromString('Server/HytaleServer.aot', 'new aot');
        $zip->addFromString('Server/Licenses/new.txt', 'new');
        $zip->addFromString('Server/config.json', 'must not be installed');
        $zip->addFromString('Assets.zip', 'new assets');
        $zip->addFromString('start.sh', 'new start');
        $zip->close();
        $this->downloader('case "$*" in *-print-version*) echo 0.9.0;; *) echo "50.5%"; cp src/new.zip "$3";; esac');
        $this->updater = $this->updater(spaceNeeded: 0); // the test machine's disk must not matter
    }

    private function updater(int $spaceNeeded): Updater
    {
        return new Updater($this->installation, $this->server, $this->backups, "$this->dir/check.json", spaceNeeded: $spaceNeeded);
    }

    private function downloader(string $script): void
    {
        $this->put('hytale-downloader-linux-amd64', "#!/bin/sh\n$script\n");
        chmod("$this->dir/hytale-downloader-linux-amd64", 0755);
    }

    private function assertOldVersion(): void
    {
        self::assertSame('0.8.3', $this->installation->version());
        self::assertSame(['old assets', 'old start', 'old', false, false], [
            $this->get('Assets.zip'), $this->get('start.sh'), $this->get('Server/Licenses/old.txt'),
            $this->get('Server/Licenses/new.txt'), $this->get('Server/HytaleServer.aot'),
        ]);
        self::assertSame('world', $this->get('Server/universe/worlds/default/config.json'));
        self::assertStringContainsString('"Alt"', $this->get('Server/config.json'));
    }

    public function testInstallsAndGoesBack(): void
    {
        $this->server->up = true;
        $steps = [];
        $this->updater->install(new Progress(function ($step) use (&$steps) { $steps[] = $step['message']; }));

        self::assertSame(['stop', 'start 0.9.0'], $this->server->calls);
        self::assertSame(['0.9.0', 'new assets', 'new'], [$this->installation->version(), $this->get('Assets.zip'), $this->get('Server/Licenses/new.txt')]);
        self::assertFalse($this->get('Server/Licenses/old.txt'));
        self::assertStringContainsString('"Alt"', $this->get('Server/config.json'));
        self::assertDirectoryDoesNotExist("$this->dir/updater/new");
        self::assertSame('0.8.3', $this->updater->status()['previous']['version']);

        $this->put('Server/config.json', '{"Version":5}');
        $this->put('Server/universe/worlds/default/config.json', 'migrated');
        $this->updater->rollback(Progress::silent());
        $this->assertOldVersion();
        self::assertNull($this->updater->status()['previous']);
        self::assertTrue($this->server->up);
    }

    public function testVersionThatDoesNotBootIsUndone(): void
    {
        $this->server->up = true;
        $this->server->boots = function () {
            $this->put('Server/config.json', '{"Version":5}');
            $this->put('Server/universe/worlds/default/config.json', 'migrated');
            $this->put('Server/mods/alt.jar', '');
            $this->put('Server/logs/2026-12-25_10-00-00_server.log', "[2026/12/25 10:00:00 SEVERE]   [PluginManager] Failed to load plugin mods/alt.jar. Failed to find main class!\n[2026/12/25 10:00:00   INFO]   [HytaleServer] Shutting down... 9  'client.disconnection.shutdownReason.pluginError.detail'\n");
            return false;
        };
        try {
            $this->updater->install(Progress::silent());
            self::fail('no error');
        } catch (ServerException $e) {
            self::assertStringContainsString('nicht gestartet', $e->getMessage());
            self::assertStringContainsString('alt.jar', $e->getMessage());
        }
        $this->assertOldVersion();
        self::assertSame('start 0.8.3', end($this->server->calls));
    }

    public function testServerThatWasOffStaysOff(): void
    {
        $this->updater->install(Progress::silent());
        self::assertSame([], $this->server->calls);
        self::assertSame('0.9.0', $this->installation->version());
    }

    public function testFailedOrBrokenDownloadNeverStopsTheServer(): void
    {
        $this->server->up = true;
        foreach (['echo "no access"; exit 1', 'echo broken > "$3"', 'cp Assets.zip "$3"', ':'] as $download) {
            $this->downloader("case \"\$*\" in *-print-version*) echo 0.9.0;; *) $download;; esac");
            try {
                $this->updater->install(Progress::silent());
                self::fail('installed');
            } catch (ServerException) {
            }
            $this->assertOldVersion();
            self::assertSame([], $this->server->calls);
        }
    }

    public function testTooLittleSpaceNeverStopsTheServer(): void
    {
        $this->server->up = true;
        try {
            $this->updater(spaceNeeded: PHP_INT_MAX)->install(Progress::silent());
            self::fail('installed');
        } catch (ServerException $e) {
            self::assertStringContainsString('frei sein', $e->getMessage());
        }
        $this->assertOldVersion();
        self::assertSame([], $this->server->calls);
    }

    public function testFailedBackupStartsTheOldVersionAgain(): void
    {
        $this->server->up = true;
        $this->put('backups', 'a file where the folder should be');
        try {
            $this->updater->install(Progress::silent());
            self::fail('installed');
        } catch (\RuntimeException) {
        }
        $this->assertOldVersion();
        self::assertSame(['stop', 'start 0.8.3'], $this->server->calls);
    }

    public function testInstallsIntoAnEmptyFolder(): void
    {
        $this->emptyFolder();
        self::assertTrue($this->installation->isNew());

        $this->updater->install(Progress::silent());

        self::assertSame([], $this->server->calls);
        self::assertNull($this->installation->problem());
        self::assertSame(['0.9.0', 'new assets', 'new start', false], [
            $this->installation->version(), $this->get('Assets.zip'), $this->get('start.sh'), $this->get('Server/config.json'),
        ]);
        self::assertNull($this->updater->status()['previous']);
        self::assertFalse($this->installation->isNew());
    }

    public function testSetupInstallsStartsAndSignsTheServerIn(): void
    {
        $this->emptyFolder();
        $this->put('.hytale-downloader-credentials.json', 'there');

        (new Setup($this->installation, $this->updater, $this->server))->run(Progress::silent());

        self::assertSame(['start 0.9.0', 'auth login device', 'auth persistence Encrypted'], $this->server->calls);
    }

    public function testSetupNeverTouchesAnExistingServer(): void
    {
        $this->expectExceptionMessage('schon ein Server');
        (new Setup($this->installation, $this->updater, $this->server))->run(Progress::silent());
    }

    private function emptyFolder(): void
    {
        foreach (['Server', 'Assets.zip', 'start.sh'] as $item) {
            Files::delete("$this->dir/$item");
        }
    }

    public function testExpiredLoginIsReported(): void
    {
        $this->downloader('echo "Please visit the following URL to authenticate:"; sleep 5');
        $this->expectExceptionMessage('neu anmelden');
        $this->updater->check();
    }

    public function testSignInShowsTheLinkAndKeepsTheOldLoginUntilItWorked(): void
    {
        $this->put('.hytale-downloader-credentials.json', 'old');
        $this->downloader('case "$*" in *signin*) echo "https://oauth.example/verify?user_code=AB12"; exit 1;; esac');
        $links = [];
        try {
            $this->updater->signIn(new Progress(function ($step) use (&$links) { $links[] = $step['link']; }));
            self::fail('signed in');
        } catch (ServerException) {
        }
        self::assertContains('https://oauth.example/verify?user_code=AB12', $links);
        self::assertSame('old', $this->get('.hytale-downloader-credentials.json'));

        $this->downloader('case "$*" in *signin*) echo new > "$4";; esac; echo 0.9.0');
        $this->updater->signIn(Progress::silent());
        self::assertSame("new\n", $this->get('.hytale-downloader-credentials.json'));
        self::assertTrue($this->updater->status()['ready']);
    }
}
