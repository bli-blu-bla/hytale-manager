<div align="center">

<img src="public/icon.svg" width="88" alt="">

# Hytale Manager

**Dein Hytale-Server im Browser: starten, zuschauen, aktualisieren, ohne Terminal.**

[![test](https://github.com/bli-blu-bla/hytale-manager/actions/workflows/test.yaml/badge.svg)](https://github.com/bli-blu-bla/hytale-manager/actions/workflows/test.yaml)
[![release](https://img.shields.io/github/v/release/bli-blu-bla/hytale-manager)](https://github.com/bli-blu-bla/hytale-manager/releases)
![Docker](https://img.shields.io/badge/Docker-ghcr.io-2496ed?logo=docker&logoColor=white)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777bb4?logo=php&logoColor=white)

<img src="docs/screenshots/uebersicht.png" width="900" alt="Übersicht: Der Server läuft, drei Spieler stehen als Klötzchenfiguren in der Landschaft">

</div>

## Was er kann

| | |
|---|---|
| 🚀 **Einrichten** | Neuen Server per Klick installieren und anmelden, oder einen vorhandenen übernehmen |
| ▶️ **Steuern** | Starten, Stoppen, Neustarten, dazu die Konsole live im Browser |
| ⬆️ **Updates** | Server per Klick aktualisieren, mit Backup. Startet die neue Version nicht, kommt die alte von selbst zurück |
| 🌍 **Welten** | Anlegen, löschen, einstellen (Spielmodus, PvP, Verluste beim Tod, Tag und Nacht …), Backups und Wiederherstellen |
| 🧩 **Mods** | Von CurseForge suchen, installieren, aktualisieren. Macht eine Mod Ärger, steht da welche und warum |
| 💤 **Energiesparen** | Leeren Server schlafen legen und beim nächsten Beitrittsversuch wecken |
| 🕓 **Verlauf** | Wann der Server lief und wer wann online war |
| 🔒 **Zugang** | Whitelist, die wichtigsten Einstellungen, alles hinter einem Passwort |

## Einblicke

<table>
<tr>
<td width="50%"><img src="docs/screenshots/konsole.png" alt="Konsole"><br><sub><b>Konsole</b>: live, auf Wunsch nur Warnungen und Fehler</sub></td>
<td width="50%"><img src="docs/screenshots/welten.png" alt="Welten und Backups"><br><sub><b>Welten</b> und Backups</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/mods.png" alt="Installierte Mods"><br><sub><b>Mods</b> mit Updates und Warnungen</sub></td>
<td><img src="docs/screenshots/verlauf.png" alt="Verlauf"><br><sub><b>Verlauf</b>: wer war wann da</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/welt-einstellungen.png" alt="Einstellungen einer Welt"><br><sub><b>Regeln</b> je Welt</sub></td>
<td><img src="docs/screenshots/updates.png" alt="Ein Server-Update ist da"><br><sub><b>Updates</b> nur dann, wenn du klickst</sub></td>
</tr>
</table>

<div align="center">
<img src="docs/screenshots/handy.png" width="260" alt="Übersicht auf dem Handy"><br>
<sub>Geht auch vom Sofa aus.</sub>
</div>

<sub>Die Bilder zeigen eine Demo mit erfundenen Spielern und Mods.</sub>

## Loslegen

Gebraucht werden Linux (x86_64), Docker mit Compose und ein Hytale-Konto, dem das Spiel gehört. Der Server steckt
nicht im Image: Das Dashboard lädt ihn herunter, oder du gibst ihm deinen vorhandenen. 

In einem leeren Ordner, z. B. `hytale-manager/`, eine `compose.yaml` anlegen:

```yaml
services:
  app:
    image: ghcr.io/bli-blu-bla/hytale-manager:latest
    restart: unless-stopped
    init: true
    # Der Server bekommt bis zu 60 s zum Speichern.
    stop_grace_period: 90s
    environment:
      PUID: 1000 # Besitzer des Hytale-Ordners
      PGID: 1000
      TZ: Europe/Berlin
      HYTALE_ARGS: "" # eigene Parameter für start.sh, z. B. --disable-sentry
      CURSEFORGE_API_KEY: ${CURSEFORGE_API_KEY:-} # für Mods, siehe unten
    ports:
      - "5050:5050" # Dashboard
      - "5520:5520/udp" # Spieler; bei anderem Port nur die linke Zahl ändern
    volumes:
      - ./server:/hytale # der Server; leer = wird im Dashboard installiert
      - ./storage:/app/storage # Passwort und Einstellungen des Dashboards
      # Damit verschlüsselt der Server seine Hytale-Anmeldung.
      - /etc/machine-id:/etc/machine-id:ro
```

Bei `PUID` und `PGID` die Ausgabe von `id -u` und `id -g` eintragen, dann:

```sh
docker compose up -d
docker compose exec app dashboard password    # Passwort festlegen
```

Danach `http://<rechner>:5050` öffnen und auf „Server installieren“ klicken. Du meldest dich zweimal bei Hytale an (für
den Download und für den Server), den Rest macht das Dashboard. Wie lange es dauert, hängt vor allem von der
Internetleitung ab.

### So sieht der Ordner aus

Anlegen muss man nur die `compose.yaml` (und für Mods die `.env`), der Rest entsteht beim Einrichten und im Betrieb:

```text
hytale-manager/
├── compose.yaml
├── .env                     # nur für den CurseForge-Key
├── storage/                 # Passwort (als Hash) und Einstellungen des Dashboards
└── server/                  # im Container /hytale
    ├── start.sh
    ├── Assets.zip
    ├── jvm.options          # optional und selbst angelegt, z. B. -Xmx4G
    ├── backups/             # Backups des Dashboards
    ├── updater/             # vorige Version von Server und Mods
    ├── hytale-downloader-linux-amd64
    ├── .hytale-downloader-credentials.json   # geheim
    └── Server/
        ├── HytaleServer.jar
        ├── HytaleServer.aot
        ├── config.json
        ├── permissions.json
        ├── bans.json
        ├── auth.enc         # Anmeldung des Servers, geheim
        ├── mods/
        ├── universe/        # Welten und Spieler
        ├── logs/
        └── backups/         # automatische Backups des Servers
```

### Vorhandenen Server übernehmen

1. Server mit `stop` beenden und seinen bisherigen Autostart (systemd, cron, screen) abschalten.
2. Wie oben einrichten, aber statt `./server` seinen Ordner einbinden. Er muss wie `server/` oben aussehen, mindestens
   mit `start.sh`, `Assets.zip` und `Server/HytaleServer.jar`. Bei `PUID` und `PGID` seinen Besitzer eintragen:
   `stat -c '%u %g' /pfad/zum/hytale-server/Server`. Lief er nicht auf Port 5520 oder mit eigenen Parametern, den Port
   und `HYTALE_ARGS` anpassen.
3. Im Dashboard auf „Starten“ klicken.

Es wird nichts kopiert oder verschoben: Welten, Mods, Configs, Whitelist und die Hytale-Anmeldung bleiben, wo sie sind.
Zurück geht es genauso einfach: Dashboard beenden, `./start.sh` wie früher starten.

Verweist der Serverordner mit Symlinks nach außerhalb, müssen diese Ziele zusätzlich unter `volumes` eingebunden werden.

### Im Alltag

```sh
docker compose pull && docker compose up -d   # neue Version holen
docker compose exec app dashboard password    # Passwort ändern
docker compose logs -f
```

> [!IMPORTANT]
> Das Dashboard spricht unverschlüsseltes HTTP und ist fürs eigene Netz gedacht. Nicht ohne HTTPS-Proxy davor ins
> Internet stellen. Docker öffnet Ports an Firewalls wie ufw vorbei; mit `"127.0.0.1:5050:5050"` unter `ports` bleibt
> das Dashboard lokal. Steht ein HTTPS-Proxy davor, zusätzlich `SESSION_SECURE: "true"` unter `environment` setzen.

- **Vorher einen Server auf dem Host beenden.** Aus dem Container heraus ist er nicht zu erkennen. Nur der belegte Port
  verhindert, dass beide in denselben Welten laufen.
- `/etc/machine-id` wird eingebunden, weil der Server damit seine Hytale-Anmeldung (`Server/auth.enc`) verschlüsselt. Bei
  einem Umzug auf einen anderen Rechner im Server neu anmelden: `auth login device`.
- Den Container nicht mit `docker kill` beenden: `docker compose stop` lässt dem Server bis zu 90 s zum Speichern.

## Mods und Updates

**CurseForge:** Einen API-Key von https://console.curseforge.com/ in eine Datei `.env` neben der `compose.yaml` eintragen,
in einfachen Anführungszeichen, weil er `$` enthält: `CURSEFORGE_API_KEY='$2a$10$…'`. Danach `docker compose up -d`.

Installiert wird die Datei, die zur Serverversion passt. Mods, die schon im Ordner `Server/mods` liegen, erkennt „Nach
Updates suchen“ wieder. Verhindert eine Mod den Serverstart, nennt die Übersicht sie samt Grund (aus dem Serverlog).

**Server-Updates** lädt Hytales offizieller Downloader. Bei einem übernommenen Server führt die Seite „Updates“ beim ersten
Mal durch die Anmeldung. Liegt im Serverordner schon ein `hytale-downloader-linux-amd64` mit Anmeldung, wird er übernommen.

Nichts davon läuft von selbst: Das Dashboard sucht nach neuen Versionen, installiert wird nur per Klick (oder beim
nächsten Start, wenn schon ein Update bereitliegt).

**Automatisch starten und stoppen** (Einstellungen, beides anfangs aus):

- **Bei einem Beitrittsversuch starten:** Gilt immer, wenn der Server aus ist, außer nach einem Absturz. Der erste Versuch
  schlägt fehl, etwa 15 Sekunden später klappt es. Solange der Server aus ist, horcht das Dashboard dafür auf seinem Port.
  Portscanner starten ihn in der Regel nicht, die Whitelist lässt sich vor dem Start aber nicht prüfen. Liegt ein Update
  bereit, wird es dabei installiert, ohne vorheriges Backup.
- **Energiesparmodus:** stoppt den Server, wenn eine einstellbare Zeit lang niemand online war.

**Verlauf:** kommt aus den Logs des Servers und reicht damit auch in die Zeit vor dem Dashboard. „Leeren“ blendet die
bisherigen Einträge aus, die Serverlogs bleiben erhalten.

<details>
<summary><h2>Aus dem Quellcode</h2></summary>

Wer das Image selbst bauen oder ohne Docker arbeiten will, klont das Repository:

```sh
git clone https://github.com/bli-blu-bla/hytale-manager.git
cd hytale-manager
./setup.sh /pfad/zum/hytale-server
```

Ein leerer oder neuer Ordner ist auch in Ordnung. `setup.sh` schreibt die `.env` (Ordner, Besitzer und, falls der
Server noch läuft, Port und Startparameter), baut das Image, startet den Container und fragt nach einem Passwort. Nach Änderungen neu bauen: `docker compose up -d --build`.

### Ohne Docker

Gebraucht werden `java` 25, `php` 8.5 (mit `zip`), `composer`, `npm`, `frankenphp` und
[`procd`](https://github.com/bli-blu-bla/process-deamon) ab v0.1.0 im `PATH`. Nach
`./setup.sh --native /pfad/zum/hytale-server` startet `procd -c process.toml` das Dashboard auf `http://<rechner>:5050`.

### Beim Hochfahren starten

`/etc/systemd/system/hytale-manager.service`, Pfade und Benutzer anpassen:

```ini
[Unit]
Description=Hytale Manager
After=network-online.target
Wants=network-online.target

[Service]
User=hytale
WorkingDirectory=/opt/hytale-manager
ExecStart=/usr/local/bin/procd -c process.toml
# procd soll den Server selbst speichern und beenden lassen.
KillMode=mixed
TimeoutStopSec=90
Restart=on-failure

[Install]
WantedBy=multi-user.target
```

Damit läuft nach dem Hochfahren nur das Dashboard. Der Hytale-Server startet erst per Klick oder, wenn so
eingestellt, beim ersten Beitrittsversuch, weil `start.sh` bei jedem Start ein heruntergeladenes Update installiert.

</details>

## Unter der Haube

Ein Container für alles: PHP 8.5 mit FrankenPHP und Blade, Alpine.js und Tailwind im Browser, Java 25 für den Server.
[procd](https://github.com/bli-blu-bla/process-deamon) startet Dashboard und Server.

```sh
npm run dev      # baut JS und CSS bei Änderungen neu
composer test
npm run icons    # nach neuen Icons in scripts/icons.mjs
```

- `pages/`: eine Klasse pro erstem URL-Segment, Routen als Attribute
- `src/Hytale/`: Serverordner, Erstinstallation, Logauswertung (Spieler, „fertig gestartet“), Aktionen
- `src/Mods/`: CurseForge und die Dateien in `Server/mods`
- `src/Jobs/`: lange Vorgänge im procd-Prozess `job`, damit sie Stopps und geschlossene Tabs überstehen
- `src/Wake/`: erkennt Beitrittsversuche, während der Server schläft
- `src/Procd/`: Client für die procd-API
- `var/` ist jederzeit löschbar (meldet alle ab), `storage/` enthält das Passwort als Hash

### Release

```sh
git tag v1.0.0 && git push origin v1.0.0
```

[`release.yaml`](.github/workflows/release.yaml) lässt die Tests laufen, baut das Image (amd64), schiebt es als
`ghcr.io/bli-blu-bla/hytale-manager` mit den Tags `1.0.0`, `1.0` und `latest` in die GitHub-Registry und legt das
GitHub-Release an.

---

<sub>Inoffizielles Projekt, nicht mit Hypixel Studios verbunden.</sub>
