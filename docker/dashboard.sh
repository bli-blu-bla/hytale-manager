#!/bin/sh
# `docker compose exec app dashboard password` = php cmd.php password, run as
# the owner of storage/, so the web server can read the file.
set -e
cd /app
if [ "$(id -u)" = "0" ]; then
    owner="$(stat -c %u:%g storage)"
    exec env HOME=/app/var setpriv --reuid="${owner%:*}" --regid="${owner#*:}" --clear-groups -- php cmd.php "$@"
fi
exec php cmd.php "$@"
