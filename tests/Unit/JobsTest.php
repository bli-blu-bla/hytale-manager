<?php

namespace Tests\Unit;

use App\Hytale\ServerException;
use App\Jobs\Jobs;
use App\Procd\Procd;
use PHPUnit\Framework\TestCase;
use Tests\TempDirectory;

class JobsTest extends TestCase
{
    use TempDirectory;

    public string $state = 'running';

    public function testOneAtATimeAndInterruptedJobsAreNoticed(): void
    {
        $procd = new class($this) extends Procd {
            public function __construct(private JobsTest $test) {}
            public function get(string $key): array { return ['state' => $this->test->state]; }
            public function start(string $key): void {}
        };
        $jobs = new Jobs($procd, "$this->dir/job.json");
        $jobs->start('backup', 'Backup');
        try {
            $jobs->start('update', 'Update');
            self::fail('two at once');
        } catch (ServerException) {
        }
        self::assertSame('Backup', $jobs->current()['title']);

        $jobs->write(['queued_at' => time() - 60] + $jobs->read());
        self::assertSame('running', $jobs->current()['state']);
        $this->state = 'exited';
        self::assertSame('failed', $jobs->current()['state']);

        $jobs->dismiss();
        self::assertNull($jobs->current());
    }
}
