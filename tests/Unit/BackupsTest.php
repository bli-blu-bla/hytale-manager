<?php

namespace Tests\Unit;

use App\Hytale\ServerException;
use App\Hytale\Worlds;
use App\Jobs\Progress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\InstallationDirectory;

class BackupsTest extends TestCase
{
    use InstallationDirectory;

    #[TestWith([false])]
    #[TestWith([true])]
    public function testBackupAndRestore(bool $running): void
    {
        $this->server->up = $running;
        $this->backups->createManually(Progress::silent());
        [$backup] = $this->backups->list();
        self::assertSame('manual', $backup['kind']);

        $this->put('Server/universe/worlds/default/config.json', 'changed');
        $this->put('Server/config.json', '{"changed":true}');
        $this->put('Server/universe/worlds/neu/config.json', 'new');
        $this->backups->restoreManually($backup['id'], Progress::silent());

        self::assertSame('world', $this->get('Server/universe/worlds/default/config.json'));
        self::assertFalse($this->get('Server/universe/worlds/neu/config.json'));
        self::assertSame('{"changed":true}', $this->get('Server/config.json'), 'settings stay');
        self::assertDirectoryDoesNotExist("$this->dir/Server/universe/_server");
        self::assertDirectoryDoesNotExist("$this->dir/Server/universe.old");
        self::assertSame($running, $this->server->up);
        self::assertContains('restore', array_column($this->backups->list(), 'kind'), 'state before is kept');
        if (!$running) {
            self::assertSame('data', $this->get('Server/universe/worlds/default/db/1.sst'));
        }
    }

    public function testBrokenBackupLeavesTheWorldsAlone(): void
    {
        $this->put('backups/2026-01-01_00-00-00_manual.zip', 'no zip');
        try {
            $this->backups->restoreManually('own/2026-01-01_00-00-00_manual.zip', Progress::silent());
            self::fail('restored');
        } catch (ServerException) {
        }
        self::assertSame('world', $this->get('Server/universe/worlds/default/config.json'));
    }

    #[TestWith(['own/../Server/x.zip'])]
    #[TestWith(['own/..'])]
    #[TestWith(['etc/x.zip'])]
    #[TestWith([''])]
    public function testOnlyBackupsCanBeDeleted(string $id): void
    {
        $this->put('Server/x.zip', '');
        $this->expectException(ServerException::class);
        $this->backups->delete($id);
    }

    public function testWorldIsDeletedOnlyAfterABackupAndNeverTheDefault(): void
    {
        $worlds = new Worlds($this->installation, $this->server, $this->backups);
        $worlds->delete('zweite', Progress::silent());
        self::assertSame(['default'], array_column($worlds->list(), 'name'));
        self::assertSame('world', $this->backups->list()[0]['kind']);
        foreach (['default', '..', 'gibtsnicht'] as $name) {
            try {
                $worlds->delete($name, Progress::silent());
                self::fail("deleted $name");
            } catch (ServerException) {
            }
        }
        self::assertSame('world', $this->get('Server/universe/worlds/default/config.json'));
    }

    public function testDefaultWorldWhileOffKeepsTheRestOfTheConfig(): void
    {
        new Worlds($this->installation, $this->server, $this->backups)->setDefault('zweite');
        self::assertSame('{"Version":4,"ServerName":"Alt","Modules":{},"Defaults":{"World":"zweite"}}', json_encode(json_decode($this->get('Server/config.json'))));
    }
}
