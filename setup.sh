#!/bin/bash
# Richtet das Dashboard für einen Hytale-Server ein: findet Besitzer, Port und
# Startparameter heraus und schreibt die .env. An einem vorhandenen Server wird
# nichts verändert oder kopiert. Ist der Ordner leer oder neu, installiert das
# Dashboard den Server.
#
#   ./setup.sh /pfad/zum/hytale-server            mit Docker
#   ./setup.sh --native /pfad/zum/hytale-server   ohne Docker
set -euo pipefail
cd "$(dirname "$0")"

die() { printf 'Fehler: %s\n' "$*" >&2; exit 1; }

native=false
if [ "${1:-}" = "--native" ]; then native=true; shift; fi
dir="${1:-}"
[ -n "$dir" ] || read -r -p "Ordner des Hytale-Servers (mit start.sh und Server/): " dir
[ -e "$dir" ] || mkdir -p -- "$dir"
dir="$(realpath -e -- "$dir" 2>/dev/null)" || die "Den Ordner gibt es nicht."
# Den Ordner Server/ selbst anzugeben ist auch in Ordnung.
if [ ! -f "$dir/start.sh" ] && [ -f "$dir/../start.sh" ]; then dir="$(dirname "$dir")"; fi
new=false
if [ -z "$(ls -A -- "$dir")" ]; then
    new=true
else
    for file in start.sh Assets.zip Server/HytaleServer.jar; do
        [ -f "$dir/$file" ] || die "$dir/$file fehlt. Das ist kein vollständiger Hytale-Server."
    done
fi
[[ "$dir" != *[\'\"\$\\:\#]* ]] || die "Der Pfad enthält eines der Zeichen ' \" \$ \\ : # - damit kann Docker nicht umgehen."

# Läuft er noch? Dann stehen Port und eigene Parameter in seiner Befehlszeile.
port=""
args=()
running=""
for proc in /proc/[0-9]*; do
    cwd="$(readlink "$proc/cwd" 2>/dev/null)" || continue
    [ "$cwd" = "$dir/Server" ] || continue
    cmd=()
    mapfile -d '' -t cmd < "$proc/cmdline" 2>/dev/null || continue
    [[ " ${cmd[*]:-} " == *"HytaleServer.jar"* ]] && running="${proc#/proc/}"
    # Alles hinter start.sh hat jemand selbst angegeben.
    for i in "${!cmd[@]}"; do
        if [[ "${cmd[$i]}" == *start.sh ]]; then
            own=("${cmd[@]:$((i + 1))}")
            for ((k = 0; k < ${#own[@]}; k++)); do
                case "${own[$k]}" in
                    --bind | -b) k=$((k + 1)); port="${own[$k]##*:}" ;;
                    --bind=*) port="${own[$k]##*:}" ;;
                    *) args+=("${own[$k]}") ;;
                esac
            done
        fi
    done
done

[ -f .env ] || cp .env.example .env
set_env() { # Schlüssel Wert: ersetzt die Zeile oder hängt sie an
    local line="$1=$2" text
    [[ "$2" != *" "* ]] || line="$1=\"$2\""
    text="$(LINE="$line" awk -v key="$1=" 'index($0, key) == 1 { if (!done++) print ENVIRON["LINE"]; next } { print } END { if (!done) print ENVIRON["LINE"] }' .env)"
    printf '%s\n' "$text" > .env
}
set_env HYTALE_DIR "$dir"
owned="$dir/Server"
if $new; then owned="$dir"; fi
set_env PUID "$(stat -c %u "$owned")"
set_env PGID "$(stat -c %g "$owned")"
if [ -n "$running" ]; then
    set_env HYTALE_PORT "${port:-5520}"
    set_env HYTALE_ARGS "${args[*]:-}"
fi

echo "Übernommen in .env:"
grep -E '^(HYTALE_DIR|PUID|PGID|HYTALE_PORT|HYTALE_ARGS|DASHBOARD_PORT)=' .env | sed 's/^/  /'
echo
if [ -n "$running" ]; then
    echo "Der Server läuft noch (PID $running). Beende ihn mit \"stop\" in seiner Konsole und schalte"
    echo "seinen bisherigen Autostart ab (systemd, cron, screen …). Danach dieses Skript noch einmal ausführen."
    exit 2
fi

if ! $native; then
    # Der Container sieht nur diesen Ordner.
    while IFS= read -r link; do
        target="$(realpath -m -- "$link")"
        [[ "$target" == "$dir"/* ]] || echo "Achtung: $link zeigt auf $target. Im Container fehlt das, bitte in compose.yaml zusätzlich einbinden." >&2
    done < <(find "$dir" -maxdepth 5 -type l 2>/dev/null)
fi

if $native; then
    composer install --no-dev --no-interaction --quiet
    npm install --no-audit --no-fund --silent && npm run build --silent
    [ -s storage/password.hash ] || php cmd.php password
    echo "Fertig. Starten mit: procd -c process.toml"
else
    image="$(grep -E '^HYTALE_MANAGER_IMAGE=.' .env || true)"
    if [ -n "$image" ]; then docker compose up -d; else docker compose up -d --build; fi
    [ -s storage/password.hash ] || docker compose exec app dashboard password
    if $new; then echo "Fertig. Im Dashboard auf \"Server installieren\" klicken."
    else echo "Fertig. Der Server startet per Klick im Dashboard."; fi
fi
port="$(sed -n 's/^DASHBOARD_PORT=//p' .env)"
echo "Dashboard: http://$(hostname):${port:-5050}"
