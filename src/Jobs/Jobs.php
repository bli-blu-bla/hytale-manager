<?php

namespace App\Jobs;

use App\Hytale\ServerException;
use App\Procd\Procd;
use App\Procd\ProcdException;

/**
 * Long-running work (update, backup, mods …) in procd's process "job", one at
 * a time. The order and its progress live in var/job.json; the web requests
 * only write the order and read the progress.
 */
class Jobs
{
    /** Key in process.toml. */
    public const string KEY = 'job';

    public function __construct(private readonly Procd $procd, private readonly string $file) {}

    /** @param array<string, scalar|list<scalar>> $params */
    public function start(string $type, string $title, array $params = []): void
    {
        $lock = fopen($this->file . '.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $this->assertIdle();
            $this->write([
                'id' => bin2hex(random_bytes(8)), 'type' => $type, 'title' => $title, 'params' => $params,
                'state' => 'running', 'message' => 'Wird vorbereitet', 'percent' => null, 'link' => null, 'queued_at' => time(),
            ]);
            try {
                $this->procd->start(self::KEY);
            } catch (ProcdException $e) {
                @unlink($this->file);
                throw $e->getCode() === ProcdException::UNKNOWN_KEY
                    ? new ServerException('In der process.toml fehlt der Prozess „job“.')
                    : $e;
            }
        } finally {
            fclose($lock);
        }
    }

    /** Runs $work unless a job is running (then null); no job can start meanwhile. */
    public function whileIdle(callable $work): mixed
    {
        $lock = fopen($this->file . '.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            return ($this->current()['state'] ?? null) === 'running' ? null : $work();
        } finally {
            fclose($lock);
        }
    }

    public function assertIdle(): void
    {
        $job = $this->current();
        if ($job !== null && $job['state'] === 'running') {
            throw new ServerException("Bitte warten, gerade läuft noch: {$job['title']}.");
        }
    }

    /** The running job or the last finished one. */
    public function current(): ?array
    {
        $job = $this->read();
        if ($job === null || $job['state'] !== 'running' || time() - $job['queued_at'] < 5) {
            return $job;
        }
        try {
            $alive = in_array($this->procd->get(self::KEY)['state'], ['running', 'starting', 'stopping'], true);
        } catch (ProcdException) {
            return $job;
        }
        // Read again: it may have finished between the two looks.
        $job = $this->read();
        if (!$alive && $job !== null && $job['state'] === 'running') {
            $job = ['state' => 'failed', 'message' => 'Der Vorgang wurde unterbrochen (' . $job['message'] . ').'] + $job;
            $this->write($job);
        }
        return $job;
    }

    /** Removes a finished job, so its error is no longer shown. */
    public function dismiss(): void
    {
        if (($this->current()['state'] ?? 'running') !== 'running') {
            @unlink($this->file);
        }
    }

    public function read(): ?array
    {
        $job = json_decode((string) @file_get_contents($this->file), true);
        return is_array($job) ? $job : null;
    }

    public function write(array $job): void
    {
        file_put_contents("$this->file.tmp", json_encode($job, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        rename("$this->file.tmp", $this->file);
    }
}
