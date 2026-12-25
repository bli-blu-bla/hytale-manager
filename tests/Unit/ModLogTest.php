<?php

namespace Tests\Unit;

use App\Hytale\ModLog;
use PHPUnit\Framework\TestCase;
use Tests\InstallationDirectory;

/** With the lines a real 0.8.3 wrote. */
class ModLogTest extends TestCase
{
    use InstallationDirectory;

    private function log(string ...$lines): ModLog
    {
        foreach (['gut', 'zu-alt', 'ohne-basis', 'kaputt', 'muell'] as $name) {
            $this->put("Server/mods/$name.jar", '');
            touch("$this->dir/Server/mods/$name.jar", strtotime('2026-12-25 09:00 UTC'));
        }
        $this->put('Server/logs/2026-12-25_13-00-00_server.log', implode("\n", array_map(
            fn($line) => preg_replace('/^(\w+) (\S+) /', "[2026/12/25 12:00:00 $1]          [$2] ", $line) . "\e[m",
            [
                'INFO PluginManager - Nitrado:Gut from path gut.jar',
                'INFO PluginManager - Nitrado:Kaputt from path kaputt.jar',
                'INFO PluginManager - Nitrado:OhneBasis from path ohne-basis.jar',
                'INFO PluginManager - Nitrado:ZuAlt from path zu-alt.jar',
                ...$lines,
            ],
        )) . "\n");
        return new ModLog($this->installation);
    }

    public function testExplainsWhyTheServerDidNotStart(): void
    {
        $log = $this->log(
            'SEVERE PluginManager Failed to load pending plugin mods/muell.jar. Failed to load manifest file!',
            "SEVERE PluginManager Failed to load 'Nitrado:OhneBasis' because the dependency 'Foo:Fehlt' could not be found!",
            "WARN PluginManager Plugin 'Nitrado:ZuAlt' targets server version range '>=0.7.0 <0.8.0' which does not match the running server version '0.8.3'. You may encounter issues, please check for plugin updates.",
            'SEVERE PluginManager Failed to load plugin mods/kaputt.jar. Failed to find main class!',
            "INFO HytaleServer Shutting down... 9  'client.disconnection.shutdownReason.pluginError.detail'",
        );
        self::assertSame(['error' => null, 'warning' => null], $log->of('gut.jar'));
        self::assertStringContainsString('„Fehlt“', $log->of('ohne-basis.jar')['error']);
        self::assertStringContainsString('>=0.7.0 <0.8.0', $log->of('zu-alt.jar')['warning']);
        self::assertNotNull($log->of('muell.jar')['error']);
        self::assertCount(3, $log->culprits(), 'a warning is no reason');
    }

    public function testRunningServerHasNoCulprits(): void
    {
        $log = $this->log('INFO HytaleServer Hytale Server Booted! [Multiplayer] took 9sec', "INFO HytaleServer Shutting down... 9  'client.disconnection.shutdownReason.pluginError.detail'");
        self::assertSame([], $log->culprits());
    }

    public function testContentPacks(): void
    {
        $this->put('Server/mods/paket.zip', '');
        $this->put('Server/mods/doppelt.zip', '');
        $this->put('Server/mods/leer.zip', '');
        array_map(fn($name) => touch("$this->dir/Server/mods/$name.zip", strtotime('2026-12-25 09:00 UTC')), ['paket', 'doppelt', 'leer']);
        $log = $this->log(
            'WARN AssetModule|P Skipping pack at leer.zip: missing or invalid manifest.json',
            'WARN AssetModule|P Skipping pack at Hytale_Shop: missing or invalid manifest.json',
            "INFO AssetModule|P Loaded pack: Alec:Alec's Paket! from paket.zip",
            "WARN AssetModule|P Plugin 'Alec:Alec's Paket!' targets server version range '>=0.7.0 <0.8.0' which does not match the running server version '0.8.3'. You may encounter issues, please check for plugin updates.",
            "SEVERE AssetModule|P Duplicate asset pack 'Alec:Alec's Paket!' at mods/doppelt.zip (already loaded from /hytale/Server/mods/paket.zip). Remove the duplicate.",
            "INFO HytaleServer Shutting down... 9  'client.disconnection.shutdownReason.packDuplicate'",
        );
        self::assertStringContainsString('>=0.7.0', $log->of('paket.zip')['warning']);
        self::assertNotNull($log->of('leer.zip')['error']);
        self::assertStringContainsString('paket.zip', implode(' ', $log->culprits()));
    }

    public function testSameModTwice(): void
    {
        $log = $this->log(
            'INFO PluginManager - Nitrado:Gut from path kopie.jar',
            'SEVERE PluginManager Tried to load duplicate plugin: Nitrado:Gut',
            "INFO HytaleServer Shutting down... 9  'client.disconnection.shutdownReason.pluginDuplicate'",
        );
        self::assertCount(1, $log->culprits());
        self::assertStringContainsString('gut.jar und kopie.jar', $log->culprits()[0]);
    }

    public function testNewFileHasNotBeenLoadedYet(): void
    {
        $log = $this->log('INFO HytaleServer Hytale Server Booted!');
        $this->put('Server/mods/neu.jar', '');
        touch("$this->dir/Server/mods/gut.jar", strtotime('2026-12-25 13:00 UTC'));
        clearstatcache();
        self::assertNull($log->of('neu.jar'));
        self::assertNull($log->of('gut.jar'), 'replaced since');
    }
}
