#!/bin/sh
# Container start: as root hand storage/ and var/ to PUID:PGID, then go on as
# that user. An existing server's folder is never changed here, only checked.
set -e
cd /app

if [ "$(id -u)" = "0" ]; then
    uid="${PUID:-1000}"
    gid="${PGID:-1000}"
    mkdir -p storage var
    chown -R "$uid:$gid" storage var
    # Docker creates a missing folder as root. Still empty, it is ours to hand over.
    if [ -d "$HYTALE_DIR" ] && [ -z "$(ls -A "$HYTALE_DIR")" ]; then
        chown "$uid:$gid" "$HYTALE_DIR"
    fi
    exec env HOME=/app/var setpriv --reuid="$uid" --regid="$gid" --clear-groups -- "$0" "$@"
fi

if [ "$1" = "procd" ]; then
    mkdir -p var/view_cache
    if [ ! -w "$HYTALE_DIR" ] || { [ -d "$HYTALE_DIR/Server" ] && [ ! -w "$HYTALE_DIR/Server" ]; }; then
        echo "hytale-manager: Der Hytale-Ordner ist für UID $(id -u) nicht beschreibbar (PUID/PGID in der .env anpassen)." >&2
    fi
    # The server encrypts its Hytale login with this ID.
    if [ ! -s /etc/machine-id ]; then
        echo "hytale-manager: /etc/machine-id fehlt, die Hytale-Anmeldung des Servers geht so mit jedem neuen Container verloren." >&2
    fi
    [ -s storage/password.hash ] || echo "hytale-manager: Noch kein Passwort. Setzen mit: docker compose exec app dashboard password" >&2
fi

exec "$@"
