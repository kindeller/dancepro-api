#!/usr/bin/env bash
# Called under the deployment lock, outside the web/worker identity.
set -euo pipefail
umask 077
cd /var/www/dancepro-api
[[ "$(id -un)" == dancepro-deploy && $# == 1 && ( "$1" == check || "$1" == apply ) ]] || {
    echo 'Run as dancepro-deploy with check or apply.' >&2
    exit 1
}
profile=/etc/dancepro-migrations
[[ "$(stat -c %U:%G:%a "$profile")" == root:dancepro-deploy:750 &&
   "$(stat -c %U:%G:%a "$profile/.env")" == root:dancepro-deploy:640 &&
   -f "$profile/.env" && -r "$profile/.env" ]] || {
    echo 'Check the protected migration profile and permissions.' >&2
    exit 1
}
target=$(sudo -n -u dancepro -- /usr/bin/php "$PWD/artisan" production:migration-target --no-ansi)
[[ "$target" =~ ^[a-f0-9]{64}$ ]] || exit 1

cache=$(mktemp -d /tmp/dancepro-migration.XXXXXXXX)
trap 'rm -rf -- "$cache"' EXIT
env -i PATH=/usr/bin:/bin APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr \
    APP_CONFIG_CACHE="$cache/config.php" APP_PACKAGES_CACHE="$cache/packages.php" \
    APP_SERVICES_CACHE="$cache/services.php" APP_ROUTES_CACHE="$cache/routes.php" \
    APP_EVENTS_CACHE="$cache/events.php" \
    /usr/bin/php scripts/migrate-production.php "$1" "$target"
