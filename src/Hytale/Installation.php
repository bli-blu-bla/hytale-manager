<?php

namespace App\Hytale;

/** The server's folder on disk (HYTALE_DIR): start.sh, Assets.zip, Server/. */
class Installation
{
    public function __construct(public readonly string $directory) {}

    public function path(string ...$parts): string
    {
        return implode('/', [$this->directory, ...$parts]);
    }

    /** What is missing to run the server at all; null when complete. */
    public function problem(): ?string
    {
        if ($this->directory === '') {
            return 'HYTALE_DIR fehlt in der .env.';
        }
        foreach (['start.sh', 'Assets.zip', 'Server/HytaleServer.jar'] as $file) {
            if (!is_file($this->path($file))) {
                return "{$this->path($file)} fehlt. Zeigt HYTALE_DIR auf den richtigen Ordner?";
            }
        }
        return null;
    }

    /** @return array<string, mixed> Server/config.json, [] if unreadable */
    public function config(): array
    {
        $json = @file_get_contents($this->path('Server', 'config.json'));
        return is_string($json) ? (json_decode($json, true) ?: []) : [];
    }

    /** Version of the installed jar, from its manifest. */
    public function version(): ?string
    {
        return self::jarVersion($this->path('Server', 'HytaleServer.jar'));
    }

    /**
     * Version of a downloaded update waiting in updater/staging. start.sh
     * installs it on the next start, whatever the reason for that start.
     */
    public function stagedVersion(): ?string
    {
        $jar = $this->path('updater', 'staging', 'Server', 'HytaleServer.jar');
        return is_file($jar) ? (self::jarVersion($jar) ?? 'unbekannt') : null;
    }

    /**
     * Is a server running in this folder that procd doesn't know about, e.g.
     * started by hand in a terminal? Two servers would damage the world.
     */
    public function runsElsewhere(): bool
    {
        $directory = realpath($this->path('Server'));
        if ($directory === false) {
            return false;
        }
        foreach (glob('/proc/[0-9]*', GLOB_NOSORT) ?: [] as $process) {
            if (@readlink("$process/cwd") === $directory
                && str_contains((string) @file_get_contents("$process/cmdline"), 'HytaleServer.jar')) {
                return true;
            }
        }
        return false;
    }

    private static function jarVersion(string $jar): ?string
    {
        if (!is_file($jar)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($jar, \ZipArchive::RDONLY) !== true) {
            return null;
        }
        $manifest = (string) $zip->getFromName('META-INF/MANIFEST.MF');
        $zip->close();
        return preg_match('/^Implementation-Version:\s*(\S+)/m', $manifest, $m) ? $m[1] : null;
    }
}
