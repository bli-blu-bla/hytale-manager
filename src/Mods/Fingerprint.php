<?php

namespace App\Mods;

/** CurseForge's file fingerprint: 32-bit MurmurHash2 (seed 1) over the content without whitespace. */
final class Fingerprint
{
    private const int M = 0x5bd1e995;
    private const int MASK = 0xffffffff;

    public static function of(string $file): int
    {
        return self::hash((string) file_get_contents($file));
    }

    public static function hash(string $data): int
    {
        $data = str_replace(["\t", "\n", "\r", ' '], '', $data);
        $length = strlen($data);
        $h = 1 ^ $length;
        $full = $length - $length % 4;
        for ($offset = 0; $offset < $full; $offset += 65536) {
            foreach (unpack('V*', substr($data, $offset, min(65536, $full - $offset))) as $k) {
                $k = ($k * self::M) & self::MASK;
                $k ^= $k >> 24;
                $h = (($h * self::M) & self::MASK) ^ (($k * self::M) & self::MASK);
            }
        }
        $rest = substr($data, $full);
        if ($rest !== '') {
            $h ^= unpack('V', str_pad($rest, 4, "\0"))[1];
            $h = ($h * self::M) & self::MASK;
        }
        $h ^= $h >> 13;
        $h = ($h * self::M) & self::MASK;
        return $h ^ ($h >> 15);
    }
}
