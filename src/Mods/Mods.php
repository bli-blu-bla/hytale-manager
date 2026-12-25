<?php

namespace App\Mods;

use App\Helper\Files;
use App\Hytale\Installation;
use App\Hytale\ModLog;
use App\Hytale\ServerException;
use App\Jobs\Progress;

/**
 * The files in Server/mods and where they come from. storage/mods.json knows
 * the CurseForge file behind each one; files put there by hand are recognised
 * by their fingerprint.
 *
 * Files are always replaced by renaming, so a running server keeps the ones it
 * has open. Changes take effect with its next start.
 */
class Mods
{
    private const int REQUIRED = 3;

    public function __construct(
        private readonly Installation $installation,
        private readonly CurseForge $curseForge,
        private readonly string $stateFile,
    ) {}

    /** @return array{mods: list<array>, checked_at: ?int, changed_at: ?int} */
    public function list(): array
    {
        $state = $this->sync();
        $log = new ModLog($this->installation);
        $mods = [];
        foreach ($state['files'] as $file => $entry) {
            $mods[] = ['file' => $file, 'start' => $log->of($file)] + $entry + ['name' => $file, 'mod' => null, 'url' => null, 'update' => null, 'previous' => null];
        }
        usort($mods, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return ['mods' => $mods, 'checked_at' => $state['checked_at'] ?? null, 'changed_at' => $state['changed_at'] ?? null];
    }

    /** Recognises unknown files and asks for the newest version of all. */
    public function check(): void
    {
        $state = $this->sync();
        $prints = [];
        foreach ($state['files'] as $file => $entry) {
            if (!isset($entry['mod'])) {
                $prints[Fingerprint::of($this->path($file))] = $file;
            }
        }
        $found = $prints ? $this->curseForge->identify(array_keys($prints)) : [];
        foreach ($found as $print => $file) {
            if (isset($prints[$print])) {
                $state['files'][$prints[$print]] = self::entry($file) + $state['files'][$prints[$print]];
            }
        }

        $ids = array_values(array_filter(array_column($state['files'], 'mod')));
        $mods = $ids ? $this->curseForge->mods($ids) : [];
        $choice = $this->choice();
        $better = [];
        foreach ($state['files'] as $name => $entry) {
            if (!isset($entry['mod'], $mods[$entry['mod']])) {
                continue;
            }
            $best = $choice->best($mods[$entry['mod']], $entry['type']);
            if ($best && $choice->improves($best, ['id' => $entry['id'], 'games' => explode(', ', $entry['games'])])) {
                $better[$name] = $best['id'];
            }
        }
        $files = $better ? $this->curseForge->files($better) : [];
        foreach ($state['files'] as $name => $entry) {
            if (!isset($entry['mod'], $mods[$entry['mod']])) {
                continue;
            }
            $file = $files[$better[$name] ?? 0] ?? null;
            $state['files'][$name] = [
                'name' => $mods[$entry['mod']]['name'],
                'url' => self::url($mods[$entry['mod']]),
                'update' => $file ? [
                    'id' => $file['id'], 'version' => $file['displayName'], 'games' => self::games($file),
                    'fits' => $choice->fits($file['gameVersions'] ?? []), 'loadable' => !empty($file['downloadUrl']),
                ] : null,
            ] + $entry;
        }
        $state['checked_at'] = time();
        $this->save($state);
    }

    /** @return array{mods: list<array>, total: int} what the search page shows */
    public function search(string $text, int $offset): array
    {
        $installed = array_filter(array_column($this->sync()['files'], 'mod'));
        $result = $this->curseForge->search($text, $offset);
        $choice = $this->choice();
        $result['mods'] = array_map(function (array $mod) use ($installed, $choice) {
            $best = $choice->best($mod);
            $logo = $mod['logo']['thumbnailUrl'] ?? '';
            return [
                'id' => $mod['id'],
                'name' => $mod['name'],
                'summary' => $mod['summary'],
                'author' => $mod['authors'][0]['name'] ?? '',
                'downloads' => (int) $mod['downloadCount'],
                'url' => self::url($mod),
                'logo' => str_starts_with($logo, 'https://') ? $logo : null,
                'games' => $best ? implode(', ', $best['games']) : '',
                'fits' => $best !== null && $choice->fits($best['games']),
                'loadable' => $best !== null && ($mod['allowModDistribution'] ?? true),
                'installed' => in_array($mod['id'], $installed, true),
            ];
        }, $result['mods']);
        return $result;
    }

    /** Installs the file of a mod that suits the server and whatever it requires. */
    public function install(int $id, Progress $progress): string
    {
        $progress->step('Mod wird gesucht');
        $state = $this->sync();
        $installed = array_filter(array_column($state['files'], 'mod'));
        if (in_array($id, $installed, true)) {
            throw new ServerException('Diese Mod ist schon installiert.');
        }
        $names = $temp = [];
        foreach ($this->withRequired([$id], $installed) as [$mod, $file]) {
            $temp[$mod['id']] = [$mod, $file, $this->fetch($mod, $file, $progress)];
        }
        foreach ($temp as [$mod, $file, $path]) {
            $name = $this->fileName($file);
            if (file_exists($this->path($name))) {
                throw new ServerException("In Server/mods liegt schon eine Datei $name.");
            }
            Files::move($path, $this->path($name));
            $state['files'][$name] = ['name' => $mod['name'], 'url' => self::url($mod), 'update' => null] + self::entry($file) + $this->stat($name);
            $names[] = $mod['name'];
        }
        $this->changed($state);
        return 'Installiert: ' . implode(', ', $names) . '.';
    }

    /** @param list<string> $files file names; empty = everything with an update */
    public function update(array $files, Progress $progress): string
    {
        $progress->step('Updates werden gesucht');
        $this->check();
        $state = $this->sync();
        $due = array_filter($state['files'], fn($entry, $file) => isset($entry['update']) && $entry['update']['loadable'] && (!$files || in_array($file, $files, true)), ARRAY_FILTER_USE_BOTH);
        if (!$due) {
            throw new ServerException('Es gibt keine Updates zum Installieren.');
        }

        // First load everything, then swap: a failed download changes nothing.
        $installed = array_filter(array_column($state['files'], 'mod'));
        $mods = $this->curseForge->mods(array_column($due, 'mod'));
        $files = $this->curseForge->files(array_map(fn($entry) => $entry['update']['id'], $due));
        $loaded = $required = [];
        foreach ($due as $old => $entry) {
            $mod = $mods[$entry['mod']];
            $file = $files[$entry['update']['id']] ?? throw new ServerException("Das Update für {$mod['name']} gibt es nicht mehr.");
            $loaded[] = [$old, $mod, $file, $this->fetch($mod, $file, $progress)];
            array_push($required, ...self::requiredBy($file));
        }
        foreach ($this->withRequired(array_values(array_diff($required, $installed)), $installed) as [$mod, $file]) {
            $loaded[] = [null, $mod, $file, $this->fetch($mod, $file, $progress)];
        }

        foreach ($loaded as [$old, $mod, $file, $path]) {
            $name = $this->fileName($file);
            $entry = ['name' => $mod['name'], 'url' => self::url($mod), 'update' => null] + self::entry($file);
            if ($old !== null) {
                $this->forgetPrevious($state['files'][$old]);
                Files::move($this->path($old), $this->kept($old));
                $entry['previous'] = ['file' => $old, 'entry' => array_diff_key($state['files'][$old], ['previous' => 1])];
                unset($state['files'][$old]);
            }
            Files::move($path, $this->path($name));
            $state['files'][$name] = $entry + $this->stat($name);
        }
        $this->changed($state);
        return count($due) === 1 ? reset($due)['name'] . ' ist aktualisiert.' : count($due) . ' Mods sind aktualisiert.';
    }

    /** Back to the file before the last update. */
    public function revert(string $file): void
    {
        $state = $this->sync();
        $previous = $state['files'][$file]['previous'] ?? null;
        if ($previous === null || !is_file($this->kept($previous['file']))) {
            throw new ServerException('Die vorige Version ist nicht mehr da.');
        }
        Files::delete($this->path($file));
        unset($state['files'][$file]);
        Files::move($this->kept($previous['file']), $this->path($previous['file']));
        $state['files'][$previous['file']] = $previous['entry'];
        $this->changed($state);
        $this->curseForge->configured() && $this->check();
    }

    public function remove(string $file): void
    {
        $state = $this->sync();
        if (!isset($state['files'][$file])) {
            throw new ServerException('Diese Mod ist schon weg.');
        }
        $this->forgetPrevious($state['files'][$file]);
        Files::delete($this->path($file));
        unset($state['files'][$file]);
        $this->changed($state);
    }

    /** The state, matched with the files that are really there. */
    private function sync(): array
    {
        $state = json_decode((string) @file_get_contents($this->stateFile), true) ?: ['files' => []];
        $files = [];
        foreach (glob($this->path('*')) ?: [] as $path) {
            $name = basename($path);
            if (!is_file($path) || !preg_match('/\.(jar|zip)$/i', $name)) {
                continue;
            }
            $stat = $this->stat($name);
            $entry = $state['files'][$name] ?? null;
            // Same name, other content: replaced by hand, so look at it afresh.
            $files[$name] = $entry !== null && $entry['size'] === $stat['size'] && $entry['time'] === $stat['time'] ? $entry : $stat;
        }
        return ['files' => $files] + $state;
    }

    /** @param list<int> $ids @param list<int> $installed @return array<int, array{array, array}> the mods and everything they require, each with its file */
    private function withRequired(array $ids, array $installed): array
    {
        $all = [];
        while ($ids) {
            $mods = $this->curseForge->mods($ids);
            if (count($mods) < count(array_unique($ids))) {
                throw new ServerException('Eine benötigte Mod gibt es bei CurseForge nicht mehr.');
            }
            $best = [];
            foreach ($mods as $id => $mod) {
                $best[$id] = $this->choice()->best($mod)['id'] ?? throw new ServerException("Für {$mod['name']} gibt es keine Datei.");
            }
            $files = $this->curseForge->files($best);
            $ids = [];
            foreach ($mods as $id => $mod) {
                $file = $files[$best[$id]] ?? throw new ServerException("Für {$mod['name']} gibt es keine Datei.");
                $all[$id] = [$mod, $file];
                array_push($ids, ...self::requiredBy($file));
            }
            $ids = array_values(array_diff($ids, $installed, array_keys($all)));
        }
        return $all;
    }

    private function fetch(array $mod, array $file, Progress $progress): string
    {
        if (empty($file['downloadUrl'])) {
            throw new ServerException("{$mod['name']} darf nur auf der CurseForge-Seite geladen werden: " . self::url($mod));
        }
        $message = "{$mod['name']} wird geladen";
        $progress->step($message);
        $temp = Files::directory($this->installation->path('updater', 'mods')) . '/' . (int) $file['id'];
        $this->curseForge->download($file['downloadUrl'], $temp, fn(int $loaded, int $total) => $progress->tick($message, $total ? $loaded / $total * 100 : null));

        $hashes = array_column($file['hashes'] ?? [], 'value', 'algo');
        $expected = $hashes[1] ?? $hashes[2] ?? null;
        $actual = hash_file(isset($hashes[1]) ? 'sha1' : 'md5', $temp);
        if ($expected !== null ? !hash_equals(strtolower($expected), $actual) : filesize($temp) !== (int) $file['fileLength']) {
            Files::delete($temp);
            throw new ServerException("Der Download von {$mod['name']} ist beschädigt. Bitte noch einmal versuchen.");
        }
        return $temp;
    }

    private function choice(): FileChoice
    {
        return new FileChoice($this->installation->version());
    }

    /** @return list<int> */
    private static function requiredBy(array $file): array
    {
        return array_values(array_column(array_filter($file['dependencies'] ?? [], fn($d) => $d['relationType'] === self::REQUIRED), 'modId'));
    }

    private static function entry(array $file): array
    {
        return [
            'mod' => $file['modId'], 'id' => $file['id'], 'version' => $file['displayName'], 'games' => self::games($file),
            'type' => $file['releaseType'], 'date' => strtotime($file['fileDate']),
        ];
    }

    private static function games(array $file): string
    {
        return implode(', ', array_slice($file['gameVersions'] ?? [], 0, 4));
    }

    private static function url(array $mod): ?string
    {
        $url = $mod['links']['websiteUrl'] ?? '';
        return str_starts_with($url, 'https://') ? $url : null;
    }

    private function fileName(array $file): string
    {
        $name = $file['fileName'];
        if (!preg_match('/^[^\/\\\\\x00-\x1f]+\.(jar|zip)$/i', $name) || $name[0] === '.') {
            throw new ServerException("Mit der Datei $name kann der Server nichts anfangen.");
        }
        return $name;
    }

    private function stat(string $name): array
    {
        clearstatcache();
        return ['size' => (int) filesize($this->path($name)), 'time' => (int) filemtime($this->path($name))];
    }

    private function forgetPrevious(array $entry): void
    {
        if (isset($entry['previous'])) {
            Files::delete($this->kept($entry['previous']['file']));
        }
    }

    private function path(string $name): string
    {
        return $this->installation->path('Server', 'mods', $name);
    }

    private function kept(string $name): string
    {
        return $this->installation->path('updater', 'mods-previous', $name);
    }

    private function changed(array $state): void
    {
        $state['changed_at'] = time();
        $this->save($state);
    }

    private function save(array $state): void
    {
        Files::write($this->stateFile, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
