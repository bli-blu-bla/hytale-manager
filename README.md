# Hytale Manager

Kleines Dashboard für einen Hytale-Server: Übersicht mit Start, Stopp und Neustart, dazu die Konsole live im Browser.
PHP 8.5 mit FrankenPHP und Blade; [procd](../process-controll-deamon) startet Dashboard und Server.

## Einrichten

Gebraucht werden `php` (mit `zip`), `composer`, `npm`, `frankenphp` und `procd` (mit Konsole, also ab dem Commit
„feat(console)“) im `PATH`.

```sh
composer install --no-dev
npm install && npm run build
cp .env.example .env        # HYTALE_DIR eintragen
php cmd.php password        # Passwort fürs Dashboard
procd -c process.toml       # http://<rechner>:5050
```

Ein von Hand gestarteter Server muss vorher beendet werden. Das Dashboard erkennt ihn und startet keinen zweiten.

Das Dashboard spricht unverschlüsseltes HTTP und ist fürs eigene Netz gedacht. Nicht ohne HTTPS-Proxy davor ins Internet stellen.

### Beim Hochfahren starten

`/etc/systemd/system/hytale-manager.service`, Pfade und Benutzer anpassen:

```ini
[Unit]
Description=Hytale Manager
After=network-online.target
Wants=network-online.target

[Service]
User=senku
WorkingDirectory=/home/senku/testarea/hytale-dashboard
ExecStart=/usr/local/bin/procd -c process.toml
# procd soll den Server selbst speichern und beenden lassen.
KillMode=mixed
TimeoutStopSec=90
Restart=on-failure

[Install]
WantedBy=multi-user.target
```

Damit läuft nach dem Hochfahren nur das Dashboard. Der Hytale-Server startet erst per Klick, weil `start.sh` bei jedem
Start ein heruntergeladenes Update installiert.

## Entwickeln

```sh
npm run dev      # baut JS und CSS bei Änderungen neu
composer test
npm run icons    # nach neuen Icons in scripts/icons.mjs
```

- `pages/`: eine Klasse pro erstem URL-Segment, Routen als Attribute
- `src/Hytale/`: Serverordner, Logauswertung (Spieler, „fertig gestartet“), Aktionen
- `src/Procd/`: Client für die procd-API
- `var/` ist jederzeit löschbar (meldet alle ab), `storage/` enthält das Passwort als Hash
