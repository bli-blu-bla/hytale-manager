<?php

namespace App\View;

/**
 * Resolves entry points through public/build/.vite/manifest.json, which
 * `npm run build` / `npm run dev` (build --watch) write.
 */
final class Vite
{
    public static function tags(string $entry = 'resources/js/app.js'): string
    {
        $manifest = self::manifest();
        $chunk = $manifest[$entry] ?? null;
        if ($chunk === null) {
            return config('app.debug')
                ? '<!-- Vite: "' . e($entry) . '" fehlt im Manifest. npm run build ausführen. -->'
                : '';
        }

        $tags = [];
        foreach ($chunk['css'] ?? [] as $css) {
            $tags[] = '<link rel="stylesheet" href="/build/' . e($css) . '">';
        }
        $tags[] = '<script type="module" src="/build/' . e($chunk['file']) . '"></script>';

        return implode("\n    ", $tags);
    }

    private static function manifest(): array
    {
        static $manifest = null;
        if ($manifest === null) {
            $file = root('public', 'build', '.vite', 'manifest.json');
            $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) ?: [] : [];
        }
        return $manifest;
    }
}
