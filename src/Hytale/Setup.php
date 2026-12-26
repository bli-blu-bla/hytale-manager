<?php

namespace App\Hytale;

use App\Jobs\Progress;

/**
 * From an empty folder to a server players can join: downloads it, starts it
 * and signs it in. The user only has to open two links.
 */
class Setup
{
    /** The server's device code is valid for this long. */
    private const int SIGN_IN_SECONDS = 600;

    public function __construct(
        private readonly Installation $installation,
        private readonly Updater $updater,
        private readonly Server $server,
        private readonly int $bootSeconds = 240,
    ) {}

    public function run(Progress $progress): string
    {
        if (!$this->installation->isNew()) {
            throw new ServerException('Hier ist schon ein Server.');
        }
        $this->signInDownloader($progress);
        $this->updater->install($progress);

        $progress->step('Server startet');
        $this->server->start();
        if (!$this->server->waitUntilBooted($this->bootSeconds)) {
            throw new ServerException('Der Server ist installiert, aber nicht gestartet. Die Ursache steht in der Konsole.');
        }
        $this->signInServer($progress);
        return 'Der Server läuft. Spieler können jetzt beitreten.';
    }

    private function signInDownloader(Progress $progress): void
    {
        // A login from an earlier attempt is used again, as long as it works.
        if ($this->updater->status()['ready']) {
            try {
                $this->updater->check();
                return;
            } catch (ServerException) {
            }
        }
        $this->updater->signIn($progress);
    }

    private function signInServer(Progress $progress): void
    {
        $manually = 'In der Konsole nachholen: „auth login device“, danach „auth persistence Encrypted“.';
        $progress->step('Der Server wird bei Hytale angemeldet');
        try {
            $this->server->ask('auth login device', '/Authentication successful!/', self::SIGN_IN_SECONDS, function (string $line) use ($progress) {
                if (preg_match('#https://\S+user_code=[\w-]+#', $line, $m)) {
                    $progress->step('Fast fertig: Öffne den Link und bestätige die Anmeldung für den Server', link: $m[0]);
                }
            });
            // Without this the login is gone after the next stop.
            $answer = $this->server->ask('auth persistence Encrypted', '/Credential storage changed to: Encrypted|Failed to save/', 30);
        } catch (ServerException) {
            throw new ServerException("Der Server läuft, ist aber nicht angemeldet. $manually");
        }
        if (str_contains($answer[0], 'Failed')) {
            throw new ServerException('Der Server ist angemeldet, kann die Anmeldung aber nicht speichern. Ist /etc/machine-id eingebunden?');
        }
    }
}
