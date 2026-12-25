# Hytale Manager

Kleines Dashboard für einen Hytale-Server: Übersicht mit Start, Stopp und Neustart, dazu die Konsole live im Browser.
PHP 8.5 mit FrankenPHP und Blade; [procd](../process-controll-deamon) startet Dashboard und Server.

## Vorhandenen Server übernehmen

1. Server mit `stop` beenden und seinen bisherigen Autostart (systemd, cron, screen) abschalten.
2. `./setup.sh /pfad/zum/hytale-server` ausführen und ein Passwort fürs Dashboard wählen.
3. Im Dashboard auf „Starten“ klicken.

Es wird nichts kopiert oder verändert: Welten, Mods, Configs, Whitelist und die Hytale-Anmeldung bleiben, wo sie sind.
Zurück geht es genauso einfach: Dashboard beenden, `./start.sh` wie früher starten.

Läuft der Server beim ersten Aufruf noch, liest das Skript seinen Port und eigene Startparameter aus, schreibt sie in die
`.env` und bittet dich, ihn zu beenden. Danach einfach noch einmal ausführen. War er schon aus und lief nicht auf Port
5520 oder mit eigenen Parametern, trage `HYTALE_PORT` und `HYTALE_ARGS` in der `.env` nach.

`setup.sh` richtet Docker ein. Ohne Docker: `./setup.sh --native /pfad/zum/hytale-server`.

## Ohne Docker

Gebraucht werden `java` 25, `php` 8.5 (mit `zip`), `composer`, `npm`, `frankenphp` und `procd` ab v0.1.0 im `PATH`. Nach
`./setup.sh --native` startet `procd -c process.toml` das Dashboard auf `http://<rechner>:5050`.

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

## Mit Docker

Ein Container für alles: Dashboard, procd und Java. Der Serverordner bleibt auf dem Host und wird eingebunden.
`./setup.sh` erledigt die Einrichtung; danach gelten die üblichen Befehle:

```sh
docker compose up -d --build                  # starten, nach Änderungen neu bauen
docker compose exec app dashboard password    # Passwort ändern
docker compose logs -f
```

- **Vorher einen Server auf dem Host beenden.** Aus dem Container heraus ist er nicht zu erkennen. Nur der belegte Port
  verhindert, dass beide in denselben Welten laufen.
- `/etc/machine-id` wird eingebunden, weil der Server damit seine Hytale-Anmeldung (`Server/auth.enc`) verschlüsselt. Bei
  einem Umzug auf einen anderen Rechner im Server neu anmelden: `auth login device`.
- Den Container nicht mit `docker kill` beenden: `docker compose stop` lässt dem Server bis zu 90 s zum Speichern.
- Docker öffnet die Ports an Firewalls wie ufw vorbei. Mit `DASHBOARD_BIND=127.0.0.1` bleibt das Dashboard lokal.

Ein Tag `v1.2.3` baut das Image über `.forgejo/workflows/publish.yaml` und legt es in die Registry der Forgejo-Instanz
(Secrets `REGISTRY_USER` und `REGISTRY_TOKEN`). Danach `HYTALE_MANAGER_IMAGE` in der `.env` darauf setzen.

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
