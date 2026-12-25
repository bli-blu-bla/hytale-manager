<?php

namespace Tests;

/** A folder of its own per test, removed afterwards. */
trait TempDirectory
{
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/hytale-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        new \Illuminate\Filesystem\Filesystem()->deleteDirectory($this->dir);
    }

    protected function jar(string $path, string $version): void
    {
        @mkdir(dirname("$this->dir/$path"), recursive: true);
        $zip = new \ZipArchive();
        $zip->open("$this->dir/$path", \ZipArchive::CREATE);
        $zip->addFromString('META-INF/MANIFEST.MF', "Manifest-Version: 1.0\r\nImplementation-Version: $version\r\n");
        $zip->close();
    }
}
