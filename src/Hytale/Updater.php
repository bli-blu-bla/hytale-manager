<?php

namespace App\Hytale;

use App\Helper\Files;
use App\Jobs\Progress;

/**
 * Server updates through Hytale's official downloader, which works whether the
 * server runs or not. The new files are prepared next to the installation;
 * the server is only down for the backup, the swap and its start. If the new
 * version doesn't boot, the old one comes back together with the backup.
 */
class Updater
{
    private const string DOWNLOADER = 'hytale-downloader-linux-amd64';
    private const string DOWNLOADER_URL = 'https://downloader.hytale.com/hytale-downloader.zip';
    private const string CREDENTIALS = '.hytale-downloader-credentials.json';
    /** What an update replaces, relative to HYTALE_DIR. */
    private const array ITEMS = ['Assets.zip', 'start.sh', 'start.bat', 'Server/HytaleServer.jar', 'Server/HytaleServer.aot', 'Server/Licenses'];
    private const int SPACE_NEEDED = 10 * 1024 ** 3;

    public function __construct(
        private readonly Installation $installation,
        private readonly Server $server,
        private readonly Backups $backups,
        private readonly string $cacheFile,
        private readonly int $bootSeconds = 240,
        private readonly int $spaceNeeded = self::SPACE_NEEDED,
    ) {}

    /** @return array{installed: ?string, installable: bool, latest: ?string, checked_at: ?int, ready: bool, previous: ?array{version: ?string, time: int}} */
    public function status(): array
    {
        $check = json_decode((string) @file_get_contents($this->cacheFile), true) ?: [];
        $previous = $this->previous();
        return [
            'installed' => $this->installation->version(),
            'installable' => $this->installation->isNew(),
            'latest' => $check['version'] ?? null,
            'checked_at' => $check['time'] ?? null,
            'ready' => is_file($this->installation->path(self::DOWNLOADER)) && is_file($this->installation->path(self::CREDENTIALS)),
            'previous' => $previous ? ['version' => $previous['version'], 'time' => $previous['time']] : null,
        ];
    }

    /** Asks Hytale for the newest version; downloads nothing. */
    public function check(int $timeout = 20): string
    {
        $output = '';
        $this->download(['-print-version'], function (string $line) use (&$output) {
            $output .= "$line\n";
            if (str_contains($line, 'to authenticate')) {
                throw new ServerException('Die Anmeldung bei Hytale ist abgelaufen. Bitte neu anmelden.');
            }
        }, timeout: $timeout);
        if (!preg_match('/^\s*v?(\d[\w.+-]*)\s*$/m', $output, $m)) {
            throw new ServerException('Hytale hat keine Version gemeldet: ' . mb_strimwidth(trim($output), 0, 200, '…'));
        }
        Files::write($this->cacheFile, json_encode(['version' => $m[1], 'time' => time()]));
        return $m[1];
    }

    /** Fetches the downloader if needed and signs in; the link to open appears in the progress. */
    public function signIn(Progress $progress): string
    {
        $binary = $this->installation->path(self::DOWNLOADER);
        if (!is_file($binary)) {
            $progress->step('Hytale-Downloader wird geladen');
            $zipFile = "$binary.zip";
            if (!@copy(self::DOWNLOADER_URL, $zipFile)) {
                throw new ServerException('Der Hytale-Downloader lässt sich nicht laden.');
            }
            $zip = new \ZipArchive();
            $content = $zip->open($zipFile, \ZipArchive::RDONLY) === true ? $zip->getFromName(self::DOWNLOADER) : false;
            Files::delete($zipFile);
            if ($content === false) {
                throw new ServerException('Im Download fehlt ' . self::DOWNLOADER . '.');
            }
            Files::write($binary, $content);
            chmod($binary, 0755);
        }

        $progress->step('Anmeldung wird vorbereitet');
        // The old login is only replaced once the new one works.
        $credentials = $this->installation->path(self::CREDENTIALS);
        $new = "$credentials.signin";
        Files::delete($new);
        try {
            $this->download(['-print-version', '-credentials-path', $new], function (string $line) use ($progress) {
                if (preg_match('#https://\S+user_code=\S+#', $line, $m)) {
                    $progress->step('Öffne den Link und melde dich mit deinem Hytale-Konto an', link: $m[0]);
                }
            }, timeout: 900);
            if (!is_file($new)) {
                throw new ServerException('Die Anmeldung hat nicht geklappt.');
            }
            chmod($new, 0600);
            Files::move($new, $credentials);
        } finally {
            Files::delete($new);
        }
        $this->check();
        return 'Bei Hytale angemeldet.';
    }

    /** Updates the server, or installs the first one into an empty folder. */
    public function install(Progress $progress): string
    {
        $fresh = $this->installation->isNew();
        $progress->step('Neueste Version wird abgefragt');
        $old = $this->installation->version();
        $latest = $this->check();
        if ($latest === $old) {
            throw new ServerException("Version $old ist schon die neueste.");
        }
        if (disk_free_space($this->installation->directory) < $this->spaceNeeded) {
            throw new ServerException('Für das Update müssen mindestens ' . Files::readable($this->spaceNeeded) . ' frei sein.');
        }

        $new = $this->installation->path('updater', 'new');
        try {
            $version = $this->prepare($new, $latest, $progress);
            if ($fresh) {
                // Nothing to stop, to back up or to go back to.
                $progress->step("Version $version wird installiert");
                $this->place($new);
                return "Version $version ist installiert.";
            }
            $wasUp = $this->stop($progress);
            try {
                $backup = $this->backups->create('update', $progress);
                $progress->step("Version $version wird installiert");
                $this->swap($new, ['version' => $old, 'backup' => basename($backup), 'time' => time()]);
            } catch (\Throwable $e) {
                $this->swapBack();
                if ($wasUp) {
                    $this->server->start(installStaged: true);
                }
                throw $e;
            }
        } finally {
            Files::delete($new);
        }
        if (!$wasUp) {
            return "Version $version ist installiert. Der Server war aus und bleibt aus.";
        }

        $progress->step("Server startet mit Version $version");
        $this->server->start();
        if ($this->server->waitUntilBooted($this->bootSeconds)) {
            return "Version $version ist installiert und läuft.";
        }

        // Before the old version writes a log of its own.
        $culprits = implode(' ', $this->server->modLog()->culprits());
        $progress->step("Version $version startet nicht, $old wird zurückgeholt");
        $this->stop($progress);
        $this->swapBack();
        $this->backups->restore($backup, $progress, withConfig: true);
        $this->server->start();
        throw new ServerException("Version $version ist nicht gestartet. $old und die Welten von vor dem Update sind wieder da. "
            . ($culprits !== '' ? "Schuld sind Mods: $culprits" : 'Die Ursache steht in der Konsole.'));
    }

    /** Back to the version before the last update, with the worlds as they were then. */
    public function rollback(Progress $progress): string
    {
        $previous = $this->previous() ?? throw new ServerException('Es ist keine ältere Version aufgehoben.');
        $backup = $this->backups->file('own/' . $previous['backup']);
        $wasUp = $this->stop($progress);
        try {
            $this->backups->create('rollback', $progress);
            $this->backups->restore($backup, $progress, withConfig: true);
            $progress->step("Version {$previous['version']} wird zurückgeholt");
            $this->swapBack();
        } finally {
            if ($wasUp) {
                $this->server->start(installStaged: true);
            }
        }
        return "Version {$previous['version']} ist zurück, mit den Welten vom " . date('d.m.Y, H:i', $previous['time']) . '.';
    }

    /** Downloads and unpacks into $new. @return string the version */
    private function prepare(string $new, string $latest, Progress $progress): string
    {
        Files::delete($new);
        Files::directory($new);
        $zipFile = "$new/update.zip";
        $progress->step("Version $latest wird geladen");
        $percent = null;
        $this->download(['-download-path', $zipFile], function (string $line) use (&$percent) {
            if (str_contains($line, 'to authenticate')) {
                throw new ServerException('Die Anmeldung bei Hytale ist abgelaufen. Bitte neu anmelden.');
            }
            $percent = preg_match('/(\d+(?:\.\d+)?)\s*%/', $line, $m) ? (float) $m[1] : $percent;
        }, function () use ($zipFile, $latest, $progress, &$percent) {
            clearstatcache();
            // The file may carry a temporary name while it is loading.
            $size = array_sum(array_map(filesize(...), glob("$zipFile*") ?: []));
            $progress->tick("Version $latest wird geladen (" . Files::readable($size) . ')', $percent);
        }, 7200);

        $progress->step('Download wird entpackt');
        $zip = new \ZipArchive();
        if (!is_file($zipFile) || $zip->open($zipFile, \ZipArchive::RDONLY) !== true) {
            throw new ServerException('Der Download ist beschädigt.');
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            foreach (self::ITEMS as $item) {
                if ($name === $item || str_starts_with($name, "$item/") && !str_contains($name, '..')) {
                    $names[] = $name;
                }
            }
        }
        if (!$zip->extractTo($new, $names)) {
            throw new ServerException('Der Download lässt sich nicht entpacken. Ist noch genug Speicherplatz frei?');
        }
        $zip->close();
        Files::delete($zipFile);
        $version = Installation::jarVersion("$new/Server/HytaleServer.jar");
        if ($version === null || !is_file("$new/Assets.zip") || !is_file("$new/start.sh")) {
            throw new ServerException('Der Download ist unvollständig.');
        }
        chmod("$new/start.sh", 0755);
        return $version;
    }

    private function stop(Progress $progress): bool
    {
        if (!$this->server->isUp()) {
            return false;
        }
        $progress->step('Server wird gestoppt');
        $this->server->stop();
        return true;
    }

    /** The first installation: all or nothing, so it can simply be tried again. */
    private function place(string $new): void
    {
        $moved = [];
        try {
            foreach (self::ITEMS as $item) {
                if (file_exists("$new/$item")) {
                    Files::move("$new/$item", $this->installation->path($item));
                    $moved[] = $item;
                }
            }
        } catch (\Throwable $e) {
            foreach ($moved as $item) {
                Files::delete($this->installation->path($item));
            }
            throw $e;
        }
    }

    /** Moves the current files to updater/previous and the new ones into place. */
    private function swap(string $new, array $meta): void
    {
        $previous = $this->installation->path('updater', 'previous');
        Files::delete($previous);
        Files::directory($previous);
        $items = array_values(array_filter(self::ITEMS, fn($item) => file_exists("$new/$item")));
        $meta['items'] = $items;
        $meta['existed'] = array_values(array_filter($items, fn($item) => file_exists($this->installation->path($item))));
        // First of all, so an interrupted swap can still be undone.
        Files::write("$previous/meta.json", json_encode($meta));
        foreach ($items as $item) {
            if (in_array($item, $meta['existed'], true)) {
                Files::move($this->installation->path($item), "$previous/$item");
            }
            Files::move("$new/$item", $this->installation->path($item));
        }
        // An update loaded by the server itself is older or the same now.
        Files::delete($this->installation->path('updater', 'staging'));
    }

    private function swapBack(): void
    {
        $previous = $this->previous();
        if ($previous === null) {
            return;
        }
        $directory = $this->installation->path('updater', 'previous');
        foreach ($previous['items'] as $item) {
            $current = $this->installation->path($item);
            if (file_exists("$directory/$item")) {
                Files::delete($current);
                Files::move("$directory/$item", $current);
            } elseif (!in_array($item, $previous['existed'], true)) {
                Files::delete($current); // new with the update
            }
        }
        Files::delete($directory);
    }

    private function previous(): ?array
    {
        $meta = json_decode((string) @file_get_contents($this->installation->path('updater', 'previous', 'meta.json')), true);
        return is_array($meta) ? $meta : null;
    }

    /**
     * @param list<string> $arguments
     * @param \Closure(string): void $onLine
     */
    private function download(array $arguments, \Closure $onLine, ?\Closure $onTick = null, int $timeout = 60): void
    {
        $binary = $this->installation->path(self::DOWNLOADER);
        if (!is_file($binary)) {
            throw new ServerException('Der Hytale-Downloader fehlt. Melde dich zuerst bei Hytale an.');
        }
        $process = proc_open(
            [$binary, '-skip-update-check', ...$arguments],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $this->installation->directory,
        );
        if (!$process) {
            throw new ServerException('Der Hytale-Downloader lässt sich nicht starten.');
        }
        stream_set_blocking($pipes[1], false);
        $deadline = time() + $timeout;
        $buffer = $last = '';
        try {
            do {
                $running = proc_get_status($process);
                $buffer .= stream_get_contents($pipes[1]);
                // \r: progress display
                while (preg_match('/^(.*?)[\r\n]+/s', $buffer, $m)) {
                    $buffer = substr($buffer, strlen($m[0]));
                    $last = $m[1] !== '' ? $m[1] : $last;
                    $onLine($m[1]);
                }
                $onTick && $onTick();
                if (time() > $deadline) {
                    throw new ServerException('Hytale hat nicht rechtzeitig geantwortet.');
                }
                $running['running'] && usleep(100_000);
            } while ($running['running']);
            if ($buffer !== '') {
                $onLine($last = $buffer);
            }
        } finally {
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            fclose($pipes[1]);
            proc_close($process);
        }
        if ($running['exitcode'] !== 0) {
            throw new ServerException('Der Hytale-Downloader meldet: ' . mb_strimwidth($last, 0, 300, '…'));
        }
    }
}
