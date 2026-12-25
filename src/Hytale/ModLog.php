<?php

namespace App\Hytale;

/**
 * What the server said about the mods when it last started, from its newest
 * log. That works for a server that never came up too: one broken mod makes it
 * quit with code 9.
 */
class ModLog
{
    private const string LINE = '/^\[(\d{4})\/(\d\d)\/(\d\d) (\d\d:\d\d:\d\d)\s+([A-Z]+)\]\s+\[[^\]]+\]\s+(.*)$/';

    /** @var array<string, array{id: ?string, error: ?string, warning: ?string}> by file name */
    private array $files = [];
    private int $startedAt = 0;
    private bool $modsStopTheServer = false;

    public function __construct(private readonly Installation $installation)
    {
        $logs = glob($installation->path('Server', 'logs', '*_server.log')) ?: [];
        if ($logs && ($handle = @fopen(max($logs), 'rb'))) {
            // The end of the start is the end of what is of interest here.
            while (($line = fgets($handle)) !== false && $this->read(rtrim(preg_replace('/\e\[[0-9;]*m/', '', $line))));
            fclose($handle);
        }
    }

    /**
     * How the file fared: null when it came after the server's last start.
     *
     * @return ?array{error: ?string, warning: ?string}
     */
    public function of(string $file): ?array
    {
        $path = $this->installation->path('Server', 'mods', $file);
        if ((int) @filemtime($path) > $this->startedAt) {
            return null;
        }
        return ['error' => $this->files[$file]['error'] ?? null, 'warning' => $this->files[$file]['warning'] ?? null];
    }

    /** @return list<string> which mods kept the server from starting and why; empty if that wasn't the reason */
    public function culprits(): array
    {
        if (!$this->modsStopTheServer) {
            return [];
        }
        $culprits = [];
        foreach ($this->files as $file => $entry) {
            if ($entry['error'] !== null) {
                $culprits[] = "$file: {$entry['error']}";
            }
        }
        return $culprits ?: ['Welche Mod es ist, steht in der Konsole.'];
    }

    /** @return bool whether to go on reading */
    private function read(string $line): bool
    {
        if (!preg_match(self::LINE, $line, $m)) {
            return true;
        }
        $this->startedAt = $this->startedAt ?: (int) strtotime("$m[1]-$m[2]-$m[3] $m[4] UTC");
        [$level, $text] = [$m[5], trim($m[6])];

        if (str_starts_with($text, 'Hytale Server Booted!')) {
            return false;
        }
        if (preg_match("/^Shutting down\.\.\. \d+ .*shutdownReason\.(?:plugin|pack|loadOrder|missingRequiredPlugin)/", $text)) {
            $this->modsStopTheServer = true;
            return false;
        }
        if (preg_match('/^(?:-|Loaded pack:) (\S.*?) from (?:path )?(.+)$/', $text, $p)) {
            // Mods with code, then those with content only (and the content of the former).
            $this->files[basename($p[2])] ??= ['id' => $p[1], 'error' => null, 'warning' => null];
        } elseif ($level === 'SEVERE' || $level === 'WARN') {
            $this->readProblem($text);
        }
        return true;
    }

    private function readProblem(string $text): void
    {
        $broken = 'Die Datei ist beschädigt oder keine Mod für Hytale.';
        match (true) {
            (bool) preg_match("/^Failed to load '(.+)' because the dependency '(.+)' could not be found!/", $text, $m),
            (bool) preg_match('/^(\S+) is lacking dependency (\S+) at stage/', $text, $m)
                => $this->note($m[1], error: 'Braucht die Mod ' . self::name($m[2]) . ', die fehlt oder nicht geladen wurde.'),
            (bool) preg_match("/^Failed to load '(.+)' because version of dependency '(.+)'\((.*)\) does not satisfy '(.+)'!/", $text, $m)
                => $this->note($m[1], error: 'Braucht ' . self::name($m[2]) . " in Version $m[4], installiert ist $m[3]."),
            (bool) preg_match("/^Plugin '(.+)' targets server version range '(.+)' which does not match the running server version '(.+)'/", $text, $m)
                => $this->note($m[1], warning: "Gebaut für Hytale $m[2], der Server hat $m[3]. Das kann Probleme machen."),
            (bool) preg_match("/^Plugin '(.+)' does not specify a target server version/", $text, $m)
                => $this->note($m[1], warning: 'Gibt nicht an, für welche Hytale-Version sie gebaut ist.'),
            (bool) preg_match("/^Duplicate asset pack '.+' at (.+) \(already loaded from (.+)\)/", $text, $m)
                => $this->note($m[1], error: 'Dieselbe Mod steckt schon in ' . basename($m[2]) . '. Eine der beiden muss weg.'),
            (bool) preg_match('/^Tried to load duplicate plugin: (.+)$/', $text, $m)
                => $this->note($m[1], error: 'Dieselbe Mod steckt in ' . implode(' und ', array_keys(array_filter($this->files, fn($entry) => $entry['id'] === $m[1]))) . '. Eine davon muss weg.'),
            (bool) preg_match('/^Failed to load manifest for pack at (.+)$/', $text, $m),
            (bool) preg_match('/^Skipping pack at (.+): missing or invalid manifest/', $text, $m)
                => $this->note($m[1], error: $broken),
            (bool) preg_match("/^Failed to load pending plugin (?:from ')?(.+?)'?\. Failed to /", $text, $m),
            (bool) preg_match('/^Failed to load plugin (.+)\. (?:Failed to find main class|Requires default constructor)!/', $text, $m)
                => $this->note($m[1], error: $broken),
            (bool) preg_match('/^Failed to (?:setup plugin|load plugin|start) (\S+)/', $text, $m)
                => $this->note($m[1], error: 'Fehler beim Laden. Einzelheiten stehen in der Konsole.'),
            default => null,
        };
    }

    /** @param string $mod its ID (Group:Name) or its path */
    private function note(string $mod, ?string $error = null, ?string $warning = null): void
    {
        $file = basename($mod);
        foreach ($this->files as $name => $entry) {
            if ($entry['id'] === $mod) {
                $file = $name;
            }
        }
        // Only files in mods/; the server's own parts are not ours to judge.
        if (!isset($this->files[$file]) && !is_file($this->installation->path('Server', 'mods', $file))) {
            return;
        }
        $entry = $this->files[$file] ?? ['id' => null, 'error' => null, 'warning' => null];
        // The first error is the cause, later ones follow from it.
        $this->files[$file] = ['id' => $entry['id'], 'error' => $entry['error'] ?? $error, 'warning' => $entry['warning'] ?? $warning];
    }

    private static function name(string $id): string
    {
        return '„' . (str_contains($id, ':') ? substr(strrchr($id, ':'), 1) : $id) . '“';
    }
}
