<?php

namespace Tests\Unit;

use App\Hytale\ServerException;
use App\Jobs\Progress;
use App\Mods\CurseForge;
use App\Mods\FileChoice;
use App\Mods\Fingerprint;
use App\Mods\Mods;
use PHPUnit\Framework\TestCase;
use Tests\InstallationDirectory;

class ModsTest extends TestCase
{
    use InstallationDirectory { setUp as makeInstallation; }

    private object $curseForge;
    private Mods $mods;

    protected function setUp(): void
    {
        $this->makeInstallation();
        mkdir("$this->dir/Server/mods");
        $this->curseForge = new class extends CurseForge {
            public array $mods = [];
            public array $known = [];
            public string $broken = '';
            public function __construct() {}
            public function configured(): bool { return true; }
            public function mods(array $ids): array { return array_intersect_key($this->mods, array_flip($ids)); }
            public function files(array $ids): array
            {
                $all = array_merge(...array_column($this->mods, 'latestFiles'), ...array_column($this->mods, 'older'));
                return array_intersect_key(array_column($all, null, 'id'), array_flip($ids));
            }
            public function identify(array $fingerprints): array { return array_intersect_key($this->known, array_flip($fingerprints)); }
            public function download(string $url, string $target, \Closure $onProgress): void { file_put_contents($target, $url . $this->broken); }
        };
        $this->mods = new Mods($this->installation, $this->curseForge, "$this->dir/mods.json");
        $this->publish(1, 'Karte', 10, '1.0');
    }

    private function publish(int $mod, string $name, int $file, string $version, array $needs = [], int $type = 1, bool $loadable = true): array
    {
        $url = "https://cdn.example/$file";
        $entry = [
            'id' => $file, 'modId' => $mod, 'displayName' => "$name $version", 'fileName' => "$name-$version.jar", 'releaseType' => $type,
            'fileDate' => date('c', 1_700_000_000 + $file * 1000), 'downloadUrl' => $loadable ? $url : null, 'gameVersions' => ['0.8'],
            'hashes' => [['algo' => 1, 'value' => sha1($url)]], 'fileFingerprint' => Fingerprint::hash($url),
            'dependencies' => array_map(fn($id) => ['modId' => $id, 'relationType' => 3], $needs),
        ];
        $this->curseForge->mods[$mod] ??= ['id' => $mod, 'name' => $name, 'links' => ['websiteUrl' => "https://www.curseforge.com/$mod"], 'latestFiles' => []];
        $this->curseForge->mods[$mod]['latestFiles'][] = $entry;
        return $entry;
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_map(basename(...), glob("$this->dir/Server/mods/*"));
    }

    public function testInstallBringsRequiredMods(): void
    {
        $this->publish(2, 'Basis', 20, '3.1');
        $this->publish(3, 'Zusatz', 30, '1.0', needs: [2]);
        $this->mods->install(3, Progress::silent());
        self::assertSame(['Basis-3.1.jar', 'Zusatz-1.0.jar'], $this->files());
        self::assertSame(['Basis', 'Zusatz'], array_column($this->mods->list()['mods'], 'name'));
    }

    public function testUpdateAndBack(): void
    {
        $this->mods->install(1, Progress::silent());
        $this->mods->check();
        self::assertNull($this->mods->list()['mods'][0]['update']);

        $this->publish(1, 'Karte', 11, '1.1');
        $this->publish(1, 'Karte', 12, '2.0-beta', type: 2);
        $this->mods->check();
        self::assertSame('Karte 1.1', $this->mods->list()['mods'][0]['update']['version'], 'no beta for a release');

        $this->mods->update([], Progress::silent());
        self::assertSame(['Karte-1.1.jar'], $this->files());

        $this->mods->revert('Karte-1.1.jar');
        self::assertSame(['Karte-1.0.jar'], $this->files());
        self::assertSame('Karte 1.1', $this->mods->list()['mods'][0]['update']['version']);
    }

    public function testUpdateBringsNewRequirements(): void
    {
        $this->mods->install(1, Progress::silent());
        $this->publish(2, 'Basis', 20, '3.1');
        $this->publish(1, 'Karte', 11, '1.1', needs: [2]);
        $this->mods->update([], Progress::silent());
        self::assertSame(['Basis-3.1.jar', 'Karte-1.1.jar'], $this->files());
    }

    public function testTakesTheFileForTheInstalledServer(): void
    {
        // As at CurseForge: latestFiles has only the newest, the rest is in latestFilesIndexes.
        $file = fn(int $id, string $game) => ['gameVersions' => [$game]] + $this->publish(7, 'Vielfach', $id, $game);
        $files = [$file(70, '0.7'), $file(71, '0.8'), $file(72, '0.9')];
        $mod = &$this->curseForge->mods[7];
        $mod['latestFiles'] = [$files[2]];
        $mod['older'] = $files;
        $mod['latestFilesIndexes'] = array_map(fn($f) => ['fileId' => $f['id'], 'gameVersion' => $f['gameVersions'][0], 'releaseType' => 1], $files);

        $this->mods->install(7, Progress::silent());
        self::assertSame(['Vielfach-0.8.jar'], $this->files());
        $this->mods->check();
        self::assertNull($this->mods->list()['mods'][0]['update'], '0.9 is no update for a 0.8 server');
    }

    public function testChoiceWithoutAnExactFile(): void
    {
        $mod = fn(array ...$files) => ['latestFilesIndexes' => array_map(fn($f) => ['fileId' => $f[0], 'gameVersion' => $f[1], 'releaseType' => $f[2] ?? 1], $files)];
        $choice = new FileChoice('0.8.3');
        self::assertSame(3, $choice->best($mod([9, 'Early Access'], [3, '0.7'], [2, '0.6'], [10, '0.9']))['id'], 'closest older one');
        self::assertSame(4, $choice->best($mod([4, '0.8', 2], [9, '0.7']))['id'], 'a fitting beta beats an old release');
        self::assertSame(4, $choice->best($mod([4, '0.8'], [5, '0.8', 2]))['id'], 'release before beta');
        self::assertFalse($choice->fits(['0.10']));
        self::assertTrue($choice->improves(['id' => 1, 'games' => ['0.8']], ['id' => 2, 'games' => ['0.9']]), 'after going back to an older server');
        self::assertSame(12, new FileChoice('0.10.0')->best($mod([12, '0.10'], [13, '0.9']))['id']);
    }

    public function testBrokenDownloadChangesNothing(): void
    {
        $this->mods->install(1, Progress::silent());
        $this->publish(1, 'Karte', 11, '1.1');
        $this->curseForge->broken = 'x';
        try {
            $this->mods->update([], Progress::silent());
            self::fail('updated');
        } catch (ServerException) {
        }
        self::assertSame(['Karte-1.0.jar'], $this->files());
    }

    public function testFilesPutThereByHandAreRecognised(): void
    {
        $file = $this->publish(5, 'Hand', 50, '1.0');
        $this->curseForge->known[$file['fileFingerprint']] = $file;
        $this->put('Server/mods/irgendwie.jar', 'https://cdn.example/50');
        $this->put('Server/mods/eigene.zip', 'my own');
        $this->mods->check();
        self::assertSame([['eigene.zip', null], ['Hand', 5]], array_map(fn($m) => [$m['name'], $m['mod']], $this->mods->list()['mods']));

        // Replaced by hand: must not pass as the old mod any more.
        $this->put('Server/mods/irgendwie.jar', 'something else');
        self::assertSame(['irgendwie.jar', null], [$this->mods->list()['mods'][1]['name'], $this->mods->list()['mods'][1]['mod']]);
    }

    public function testModWithoutPermissionIsNotLoaded(): void
    {
        $this->publish(6, 'Gesperrt', 60, '1.0', loadable: false);
        $this->expectExceptionMessage('nur auf der CurseForge-Seite');
        $this->mods->install(6, Progress::silent());
    }

    public function testFingerprintMatchesReferenceImplementation(): void
    {
        foreach (['a' => 626045324, 'ab' => 1692487918, 'abc' => 1621425345, 'abcd' => 3376380438, 'hello world, this is it' => 1486439717] as $text => $expected) {
            self::assertSame($expected, Fingerprint::hash($text));
        }
        $data = '';
        for ($i = 0; $i < 200_003; $i++) {
            $data .= chr(($i * 7 + intdiv($i, 251)) % 256);
        }
        self::assertSame(3983776836, Fingerprint::hash($data));
    }
}
