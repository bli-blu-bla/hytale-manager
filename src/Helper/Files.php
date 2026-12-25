<?php

namespace App\Helper;

/** File operations that either work or throw. */
final class Files
{
    public static function directory(string $path): string
    {
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException("$path lässt sich nicht anlegen.");
        }
        return $path;
    }

    public static function move(string $from, string $to): void
    {
        self::directory(dirname($to));
        if (!@rename($from, $to)) {
            throw new \RuntimeException("$from lässt sich nicht nach $to verschieben.");
        }
    }

    /** Never follows links: a linked folder loses the link, not its content. */
    public static function delete(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
        } elseif (is_dir($path)) {
            foreach (scandir($path) as $name) {
                if ($name !== '.' && $name !== '..') {
                    self::delete("$path/$name");
                }
            }
            @rmdir($path);
        }
        if (file_exists($path)) {
            throw new \RuntimeException("$path lässt sich nicht löschen.");
        }
    }

    public static function size(string $path): int
    {
        if (!is_dir($path)) {
            return (int) @filesize($path);
        }
        $size = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {
            // A running server may delete files while we count.
            $size += (int) @filesize((string) $file);
        }
        return $size;
    }

    /** Replaces the file in one go, so no reader ever sees half of it. */
    public static function write(string $path, string $content): void
    {
        $temp = "$path.new";
        if (@file_put_contents($temp, $content) !== strlen($content)) {
            throw new \RuntimeException("$path lässt sich nicht schreiben.");
        }
        if (is_file($path)) {
            @chmod($temp, fileperms($path) & 0777);
        }
        self::move($temp, $path);
    }

    public static function readable(int $bytes): string
    {
        return match (true) {
            $bytes >= 1024 ** 3 => number_format($bytes / 1024 ** 3, 1, ',', '.') . ' GB',
            $bytes >= 1024 ** 2 => number_format($bytes / 1024 ** 2, 0, ',', '.') . ' MB',
            default => number_format(ceil($bytes / 1024), 0, ',', '.') . ' KB',
        };
    }
}
