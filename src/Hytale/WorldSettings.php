<?php

namespace App\Hytale;

/**
 * The values of a world's config.json one actually changes. Only what differs
 * is written, so anything set by hand stays as it is.
 */
class WorldSettings
{
    /** Setting => name in "world settings <name> set", which a running server applies at once. */
    private const array LIVE = ['pvp' => 'pvp', 'creatures' => 'spawningnpc', 'time_paused' => 'timepaused', 'game_mode' => 'gamemode'];

    public const array GAME_MODES = ['Adventure', 'Creative'];
    /** What dying costs. The share of resources only counts for Configured, the durability always. */
    public const array LOSSES = ['Configured', 'None', 'All'];

    public function __construct(
        private readonly Installation $installation,
        private readonly Server $server,
        private readonly Worlds $worlds,
    ) {}

    /**
     * `day` and `night` are in seconds, null for the game's own length.
     *
     * @return array{game_mode: string, pvp: bool, fall_damage: bool, creatures: bool, time_paused: bool, death: string, death_items: float, death_durability: float, day: ?int, night: ?int, seed: string}
     */
    public function get(string $world): array
    {
        $config = json_decode((string) @file_get_contents($this->file($world)), true);
        if (!is_array($config)) {
            throw new ServerException("Die Einstellungen der Welt „{$world}“ sind nicht lesbar.");
        }
        // A world's own entry replaces the game's rules (GameplayConfigs/Default.json)
        // as a whole; what it leaves out has the server's fallback, not the game's value.
        $death = isset($config['Death'])
            ? $config['Death'] + ['ItemsLossMode' => 'None', 'ItemsAmountLossPercentage' => 10, 'ItemsDurabilityLossPercentage' => 10]
            : ['ItemsLossMode' => 'Configured', 'ItemsAmountLossPercentage' => 50, 'ItemsDurabilityLossPercentage' => 10];
        return [
            'game_mode' => $config['GameMode'] ?? $this->installation->config()['Defaults']['GameMode'] ?? 'Adventure',
            'pvp' => $config['IsPvpEnabled'] ?? false,
            'fall_damage' => $config['IsFallDamageEnabled'] ?? true,
            'creatures' => $config['IsSpawningNPC'] ?? true,
            'time_paused' => $config['IsGameTimePaused'] ?? false,
            'death' => $death['ItemsLossMode'],
            'death_items' => (float) $death['ItemsAmountLossPercentage'],
            'death_durability' => (float) $death['ItemsDurabilityLossPercentage'],
            'day' => $config['DaytimeDurationSeconds'] ?? null,
            'night' => $config['NighttimeDurationSeconds'] ?? null,
            'seed' => (string) ($config['Seed'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $new as from get(), without `seed`
     * @return bool whether the server was restarted for it
     */
    public function save(string $world, array $new): bool
    {
        $new = array_diff_key($new, ['seed' => 1]);
        $old = $this->get($world);
        $changed = array_filter($new, fn($value, $key) => $value !== $old[$key], ARRAY_FILTER_USE_BOTH);
        if (!in_array($changed['game_mode'] ?? 'Adventure', self::GAME_MODES, true) || !in_array($changed['death'] ?? 'None', self::LOSSES, true)) {
            throw new ServerException('Diese Auswahl kennt der Server nicht.');
        }
        foreach (['death_items', 'death_durability'] as $key) {
            if (isset($changed[$key]) && ($changed[$key] < 0 || $changed[$key] > 100)) {
                throw new ServerException('Verluste beim Tod gehen von 0 bis 100 Prozent.');
            }
        }
        foreach (['day', 'night'] as $key) {
            if (isset($changed[$key]) && ($changed[$key] < 60 || $changed[$key] > 86_400)) {
                throw new ServerException('Tag und Nacht dürfen je 1 bis 1440 Minuten dauern.');
            }
        }
        if (!$changed) {
            return false;
        }

        $write = fn() => $this->installation->changeConfig(fn(\stdClass $config) => self::apply($config, $changed, $new + $old), $this->file($world));
        if (!$this->server->isUp()) {
            $write();
            return false;
        }
        if (array_diff_key($changed, self::LIVE)) {
            $this->server->restart(between: $write);
            return true;
        }
        foreach ($changed as $key => $value) {
            $value = is_bool($value) ? ($value ? 'true' : 'false') : strtolower($value);
            $this->server->ask('world settings ' . self::LIVE[$key] . " set $value --world=$world", '/ in world "' . $world . '" set to "' . $value . '"/i', 15);
        }
        // The server has the values in memory and writes them with its next save, which a crash would skip.
        $write();
        return false;
    }

    private static function apply(\stdClass $config, array $changed, array $all): void
    {
        $names = ['game_mode' => 'GameMode', 'pvp' => 'IsPvpEnabled', 'fall_damage' => 'IsFallDamageEnabled', 'creatures' => 'IsSpawningNPC',
            'time_paused' => 'IsGameTimePaused', 'day' => 'DaytimeDurationSeconds', 'night' => 'NighttimeDurationSeconds'];
        foreach ($changed as $key => $value) {
            if (str_starts_with($key, 'death')) {
                $config->Death ??= new \stdClass();
                $config->Death->ItemsLossMode = $all['death'];
                $config->Death->ItemsAmountLossPercentage = $all['death_items'];
                $config->Death->ItemsDurabilityLossPercentage = $all['death_durability'];
            } elseif ($value === null) {
                unset($config->{$names[$key]});
            } else {
                $config->{$names[$key]} = $value;
            }
        }
    }

    private function file(string $world): string
    {
        return $this->worlds->directory($world) . '/config.json';
    }
}
