<?php

namespace App\Mods;

/**
 * Which file of a mod suits the server. Authors publish one per Hytale version
 * ("0.8", before that "Early Access"), so the newest may be for a server that
 * isn't installed yet.
 */
class FileChoice
{
    private readonly ?string $server;

    public function __construct(?string $serverVersion)
    {
        $this->server = self::minor((string) $serverVersion);
    }

    /**
     * The best file, at least as stable as $type (1 release, 2 beta, 3 alpha).
     *
     * @return ?array{id: int, games: list<string>, type: int}
     */
    public function best(array $mod, int $type = 3): ?array
    {
        $files = [];
        foreach ($mod['latestFiles'] ?? [] as $file) {
            if ($file['isAvailable'] ?? true) {
                $files[$file['id']] = ['id' => $file['id'], 'games' => $file['gameVersions'] ?? [], 'type' => $file['releaseType']];
            }
        }
        // One row per file and Hytale version, including the older ones.
        foreach ($mod['latestFilesIndexes'] ?? [] as $row) {
            $files[$row['fileId']] ??= ['id' => $row['fileId'], 'games' => [], 'type' => $row['releaseType']];
            if (!in_array($row['gameVersion'], $files[$row['fileId']]['games'], true)) {
                $files[$row['fileId']]['games'][] = $row['gameVersion'];
            }
        }
        $files = array_filter($files, fn($file) => $file['type'] <= $type);
        usort($files, fn($a, $b) => [...$this->rank($b['games']), -$b['type'], $b['id']] <=> [...$this->rank($a['games']), -$a['type'], $a['id']]);
        return $files[0] ?? null;
    }

    /** @param list<string> $games */
    public function fits(array $games): bool
    {
        return $this->server === null || $this->rank($games)[0] === 2;
    }

    /** Whether $new is the better file for this server than the installed one. */
    public function improves(array $new, array $installed): bool
    {
        return $new['id'] !== $installed['id']
            && [...$this->rank($new['games']), $new['id']] > [...$this->rank($installed['games']), $installed['id']];
    }

    /**
     * Made for this server, before one for an older server (the closer the
     * better), before one for a newer server.
     *
     * @param list<string> $games
     * @return array{int, int}
     */
    private function rank(array $games): array
    {
        $versions = array_values(array_filter(array_map(self::minor(...), $games)));
        if ($this->server === null) {
            return [1, 0];
        }
        if (in_array($this->server, $versions, true)) {
            return [2, 0];
        }
        $older = array_filter($versions, fn($version) => version_compare($version, $this->server, '<'));
        if ($older || !$versions) {
            return [1, max([0, ...array_map(self::number(...), $older)])];
        }
        return [0, -min(array_map(self::number(...), $versions))];
    }

    private static function minor(string $version): ?string
    {
        return preg_match('/^(\d+\.\d+)(?:\.|$|-|\+)/', $version, $m) ? $m[1] : null;
    }

    private static function number(string $minor): int
    {
        [$major, $minor] = explode('.', $minor);
        return (int) $major * 10_000 + (int) $minor;
    }
}
