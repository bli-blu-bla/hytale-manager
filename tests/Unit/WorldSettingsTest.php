<?php

namespace Tests\Unit;

use App\Hytale\ServerException;
use App\Hytale\Worlds;
use App\Hytale\WorldSettings;
use PHPUnit\Framework\TestCase;
use Tests\InstallationDirectory;

class WorldSettingsTest extends TestCase
{
    use InstallationDirectory { setUp as makeInstallation; }

    private const string FILE = 'Server/universe/worlds/default/config.json';
    private WorldSettings $settings;

    protected function setUp(): void
    {
        $this->makeInstallation();
        $this->put(self::FILE, '{"Seed":1797700684158,"ChunkConfig":{},"IsPvpEnabled":false,"SunHeight":100.0,"DaytimeDurationSeconds":601}');
        $this->settings = new WorldSettings($this->installation, $this->server, new Worlds($this->installation, $this->server, $this->backups));
    }

    private function change(array $values): bool
    {
        return $this->settings->save('default', $values + $this->settings->get('default'));
    }

    public function testWritesOnlyWhatChanged(): void
    {
        self::assertFalse($this->change(['pvp' => true, 'death' => 'None']));
        self::assertSame(
            ['Seed' => 1797700684158, 'ChunkConfig' => [], 'IsPvpEnabled' => true, 'SunHeight' => 100.0, 'DaytimeDurationSeconds' => 601, 'Death' => ['ItemsLossMode' => 'None', 'ItemsAmountLossPercentage' => 50.0, 'ItemsDurabilityLossPercentage' => 10.0]],
            json_decode($this->get(self::FILE), true),
        );
        self::assertStringContainsString('"ChunkConfig": {}', $this->get(self::FILE));

        $this->change(['day' => null]);
        self::assertSame(['Seed', 'ChunkConfig', 'IsPvpEnabled', 'SunHeight', 'Death'], array_keys(json_decode($this->get(self::FILE), true)));
    }

    public function testRunningServerAppliesWhatItCanAtOnce(): void
    {
        $this->server->up = true;
        self::assertFalse($this->change(['pvp' => true, 'game_mode' => 'Creative']));
        self::assertEqualsCanonicalizing(['world settings pvp set true --world=default', 'world settings gamemode set creative --world=default'], $this->server->calls);
        self::assertTrue($this->settings->get('default')['pvp']);
    }

    public function testDeathRules(): void
    {
        self::assertSame(['Configured', 50.0, 10.0], $this->death(), 'the game\'s own');
        $this->put(self::FILE, '{"Death":{"ItemsLossMode":"Configured","ItemsAmountLossPercentage":25.0,"RespawnController":{"Type":"X"}}}');
        self::assertSame(['Configured', 25.0, 10.0], $this->death());
        $this->change(['death_durability' => 16.0]);
        self::assertSame(['Configured', 25.0, 16.0], $this->death());
        self::assertSame('X', json_decode($this->get(self::FILE), true)['Death']['RespawnController']['Type']);
    }

    private function death(): array
    {
        $settings = $this->settings->get('default');
        return [$settings['death'], $settings['death_items'], $settings['death_durability']];
    }

    public function testRefusesNonsense(): void
    {
        $before = $this->get(self::FILE);
        foreach ([['day' => 5], ['night' => 90_000], ['game_mode' => 'x --world=y'], ['death' => 'x'], ['death_items' => 101.0]] as $values) {
            try {
                $this->change($values);
                self::fail(json_encode($values));
            } catch (ServerException) {
            }
        }
        self::assertSame($before, $this->get(self::FILE));
        $this->expectException(ServerException::class);
        $this->settings->get('../..');
    }
}
