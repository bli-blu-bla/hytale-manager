<?php

namespace App\Mods;

use App\Hytale\ServerException;

/** The part of the CurseForge API the dashboard uses. https://docs.curseforge.com/rest-api/ */
class CurseForge
{
    private const string BASE = 'https://api.curseforge.com';

    public function __construct(private readonly string $key, private readonly int $game, private readonly int $class) {}

    public function configured(): bool
    {
        return $this->key !== '';
    }

    /** @return array{mods: list<array>, total: int} */
    public function search(string $text, int $offset = 0, int $limit = 20): array
    {
        $answer = $this->request('/v1/mods/search?' . http_build_query([
            'gameId' => $this->game, 'classId' => $this->class, 'searchFilter' => $text,
            'sortField' => 2, 'sortOrder' => 'desc', // popularity
            'index' => $offset, 'pageSize' => $limit,
        ]));
        return ['mods' => $answer['data'], 'total' => (int) ($answer['pagination']['totalCount'] ?? 0)];
    }

    /** @param list<int> $ids @return array<int, array> by mod ID */
    public function mods(array $ids): array
    {
        $mods = [];
        foreach (array_chunk(array_values(array_unique($ids)), 50) as $chunk) {
            foreach ($this->request('/v1/mods', ['modIds' => $chunk])['data'] as $mod) {
                $mods[$mod['id']] = $mod;
            }
        }
        return $mods;
    }

    /** @param list<int> $ids @return array<int, array> file objects by ID */
    public function files(array $ids): array
    {
        $files = [];
        foreach (array_chunk(array_values(array_unique($ids)), 50) as $chunk) {
            foreach ($this->request('/v1/mods/files', ['fileIds' => $chunk])['data'] as $file) {
                $files[$file['id']] = $file;
            }
        }
        return $files;
    }

    /** @param list<int> $fingerprints @return array<int, array> file objects by fingerprint */
    public function identify(array $fingerprints): array
    {
        $files = [];
        foreach ($this->request("/v1/fingerprints/$this->game", ['fingerprints' => $fingerprints])['data']['exactMatches'] ?? [] as $match) {
            $files[$match['file']['fileFingerprint']] = $match['file'];
        }
        return $files;
    }

    /** @param \Closure(int, int): void $onProgress loaded and total bytes */
    public function download(string $url, string $target, \Closure $onProgress): void
    {
        if (!str_starts_with($url, 'https://')) {
            throw new ServerException('CurseForge hat keine sichere Download-Adresse geliefert.');
        }
        $handle = fopen($target, 'wb');
        $curl = curl_init($url);
        // No API key here: the files come from another host.
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_REDIR_PROTOCOLS_STR => 'https',
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_LOW_SPEED_LIMIT => 1000,
            CURLOPT_LOW_SPEED_TIME => 30,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_XFERINFOFUNCTION => function ($_, int $total, int $loaded) use ($onProgress) {
                $onProgress($loaded, $total);
                return 0;
            },
        ]);
        $ok = curl_exec($curl);
        fclose($handle);
        if (!$ok) {
            throw new ServerException('Der Download von CurseForge ist fehlgeschlagen: ' . curl_error($curl));
        }
    }

    private function request(string $path, ?array $body = null): array
    {
        if (!$this->configured()) {
            throw new ServerException('In der .env fehlt CURSEFORGE_API_KEY.');
        }
        $curl = curl_init(self::BASE . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', "x-api-key: $this->key"],
        ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => json_encode($body)]));
        $answer = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 401 || $status === 403) {
            throw new ServerException('CurseForge lehnt den API-Key ab. In der .env muss er in einfachen Anführungszeichen stehen.');
        }
        $data = is_string($answer) ? json_decode($answer, true) : null;
        if ($status !== 200 || !is_array($data)) {
            throw new ServerException('CurseForge antwortet gerade nicht' . ($status ? " (Fehler $status)" : '') . '.');
        }
        return $data;
    }
}
