<?php

namespace App\Hytale;

use App\Helper\Files;
use App\Jobs\Progress;

/**
 * Backups of the worlds and players, in <HYTALE_DIR>/backups. They have the
 * format of the server's own backups (a ZIP of Server/universe), plus the
 * configuration under _server/. The server's automatic ones in Server/backups
 * are listed too and can be restored the same way.
 */
class Backups
{
    private const array KINDS = [
        'manual' => 'Von Hand',
        'update' => 'Vor Update',
        'rollback' => 'Vor Rückkehr zur alten Version',
        'restore' => 'Vor Wiederherstellung',
        'world' => 'Vor Löschen einer Welt',
        'auto' => 'Automatisch vom Server',
    ];
    private const array CONFIGS = ['config.json', 'permissions.json', 'bans.json'];
    /** Safety backups to keep per kind; manual ones are never deleted. */
    private const int KEEP = 5;

    public function __construct(private readonly Installation $installation, private readonly Server $server) {}

    /** @return list<array{id: string, label: string, time: int, size: int, kind: string}> newest first */
    public function list(): array
    {
        $list = [];
        foreach (['own' => $this->directory(), 'auto' => $this->installation->path('Server', 'backups')] as $source => $directory) {
            foreach (glob("$directory/*.zip") ?: [] as $file) {
                $kind = $source === 'auto' ? 'auto' : (preg_match('/_([a-z]+)\.zip$/', $file, $m) ? $m[1] : 'manual');
                $list[] = [
                    'id' => "$source/" . basename($file),
                    'label' => self::KINDS[$kind] ?? $kind,
                    'kind' => $kind,
                    'time' => (int) filemtime($file),
                    'size' => (int) filesize($file),
                ];
            }
        }
        usort($list, fn($a, $b) => $b['time'] <=> $a['time']);
        return $list;
    }

    public function createManually(Progress $progress): string
    {
        $file = $this->create('manual', $progress);
        return 'Backup angelegt (' . Files::readable((int) filesize($file)) . ').';
    }

    /** Works with the server running (it then writes the backup itself) or stopped. @return string the file */
    public function create(string $kind, Progress $progress): string
    {
        $progress->step('Backup wird angelegt');
        $target = Files::directory($this->directory()) . '/' . date('Y-m-d_H-i-s') . "_$kind.zip";
        $temp = "$target.tmp";

        if ($this->server->isUp()) {
            $answer = $this->server->ask('backup', '/Successfully created backup (\S+\.zip)|Backup failed|must be started with --backup-dir/', 600);
            if (!isset($answer[1])) {
                throw new ServerException('Der Server konnte kein Backup anlegen. Details stehen in der Konsole.');
            }
            // Relative to the folder the server runs in.
            Files::move($this->installation->path('Server', $answer[1]), $temp);
        } else {
            $this->zipUniverse($temp, $progress);
        }

        $zip = new \ZipArchive();
        if ($zip->open($temp) !== true) {
            throw new \RuntimeException('Das Backup lässt sich nicht öffnen.');
        }
        foreach (self::CONFIGS as $config) {
            if (is_file($file = $this->installation->path('Server', $config))) {
                $zip->addFile($file, "_server/$config");
            }
        }
        $this->close($zip);
        Files::move($temp, $target);
        $this->prune($kind);
        return $target;
    }

    public function restoreManually(string $id, Progress $progress): string
    {
        $file = $this->file($id);
        $wasUp = $this->server->isUp();
        if ($wasUp) {
            $this->server->assertStartable();
            $progress->step('Server wird gestoppt');
            $this->server->stop();
        }
        try {
            if (is_dir($this->installation->path('Server', 'universe'))) {
                $this->create('restore', $progress);
            }
            $this->restore($file, $progress);
        } finally {
            if ($wasUp) {
                $this->server->start();
            }
        }
        return 'Backup vom ' . date('d.m.Y, H:i', (int) filemtime($file)) . ' wiederhergestellt.';
    }

    /**
     * Replaces the universe; the server has to be off. The old one is only
     * deleted once the new one is in place.
     *
     * @param bool $withConfig also configuration, whitelist and bans
     */
    public function restore(string $file, Progress $progress, bool $withConfig = false): void
    {
        $progress->step('Backup wird eingespielt');
        $universe = $this->installation->path('Server', 'universe');
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true || $zip->locateName('worlds/') === false && !$this->hasWorlds($zip)) {
            throw new ServerException('Die Datei ist kein lesbares Backup.');
        }
        Files::delete("$universe.new");
        Files::directory("$universe.new");
        if (!$zip->extractTo("$universe.new")) {
            Files::delete("$universe.new");
            throw new ServerException('Das Backup ist beschädigt oder der Speicherplatz reicht nicht.');
        }
        $zip->close();

        Files::delete("$universe.old");
        if (is_dir($universe)) {
            Files::move($universe, "$universe.old");
        }
        Files::move("$universe.new", $universe);
        foreach ($withConfig ? self::CONFIGS : [] as $config) {
            if (is_file("$universe/_server/$config")) {
                Files::write($this->installation->path('Server', $config), (string) file_get_contents("$universe/_server/$config"));
            }
        }
        Files::delete("$universe/_server");
        Files::delete("$universe.old");
    }

    public function delete(string $id): void
    {
        Files::delete($this->file($id));
    }

    /** Full path of a backup from list(). */
    public function file(string $id): string
    {
        [$source, $name] = explode('/', $id, 2) + [1 => ''];
        $directory = $source === 'auto' ? $this->installation->path('Server', 'backups') : $this->directory();
        if (!in_array($source, ['own', 'auto'], true) || !preg_match('/^[\w.-]+\.zip$/', $name) || !is_file("$directory/$name")) {
            throw new ServerException('Dieses Backup gibt es nicht mehr.');
        }
        return "$directory/$name";
    }

    private function directory(): string
    {
        return $this->installation->path('backups');
    }

    private function zipUniverse(string $target, Progress $progress): void
    {
        $universe = $this->installation->path('Server', 'universe');
        if (!is_dir($universe)) {
            throw new ServerException('Es gibt noch keine Welten zum Sichern.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("$target lässt sich nicht anlegen.");
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($universe, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($files as $path => $info) {
            $name = substr($path, strlen($universe) + 1);
            if ($info->isDir()) {
                $zip->addEmptyDir($name);
            } else {
                $zip->addFile($path, $name);
                // The world data is compressed already.
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }
        }
        $zip->registerProgressCallback(0.02, fn(float $done) => $progress->tick('Backup wird angelegt', $done * 100));
        $this->close($zip);
    }

    private function close(\ZipArchive $zip): void
    {
        if (!@$zip->close()) {
            throw new ServerException('Das Backup lässt sich nicht schreiben. Ist noch genug Speicherplatz frei?');
        }
    }

    private function hasWorlds(\ZipArchive $zip): bool
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with((string) $zip->getNameIndex($i), 'worlds/')) {
                return true;
            }
        }
        return false;
    }

    private function prune(string $kind): void
    {
        $files = $kind === 'manual' ? [] : (glob($this->directory() . "/*_$kind.zip") ?: []);
        rsort($files);
        foreach (array_slice($files, self::KEEP) as $file) {
            Files::delete($file);
        }
    }
}
