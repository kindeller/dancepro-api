#!/usr/bin/env bash
# Run from the administrator's reviewed bootstrap bundle, never from the checkout.
set -Eeuo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
app=/var/www/dancepro-api
[[ $EUID == 0 && "$(realpath "$app")" == "$app" && -f "$app/artisan" ]] || exit 1
for path in .env vendor public/build public/storage storage/framework/down; do
    if [[ -e "$app/$path" || -L "$app/$path" ]]; then
        echo "First checkout only. Found $path." >&2
        exit 1
    fi
done
# Create children without privileges. Pin each directory with cd before changing
# its own metadata, rejecting links and unrelated owners. Never walk file contents.
prepare() (
    local mode="$1" path="$app/$2"
    if [[ ! -d "$path" ]]; then
        runuser -u dancepro-deploy -- mkdir -p -m 0750 -- "$path"
    fi
    cd -P -- "$path"
    [[ "$(pwd -P)" == "$path" ]] || exit 1
    if [[ "$(stat -c %U .)" == dancepro ]]; then
        [[ "$(stat -c %G:%a .)" == "dancepro:${mode#0}" ]]
        exit $?
    fi
    [[ "$(stat -c %U .)" == dancepro-deploy ]] || exit 1
    chown dancepro:dancepro .
    chmod "$mode" .
    if [[ "$mode" == 0* ]]; then chmod g-s .; fi
)
# Children first so their parents remain writable by the deployment user.
prepare 2770 storage/framework/cache/data
prepare 0700 storage/app/private/keys
prepare 0700 storage/app/private/programme-extraction
prepare 2770 storage/framework/cache
prepare 2770 storage/framework/views
prepare 2770 storage/framework/sessions
prepare 2770 storage/framework/media-processing
prepare 2770 storage/framework/pdf-processing
prepare 2770 storage/framework/uploads
prepare 2770 storage/framework/tmp
prepare 0710 storage/app/private
prepare 0755 storage/app/public
prepare 0751 storage/app
prepare 2770 bootstrap/cache
prepare 2770 storage/framework
prepare 2770 storage/logs
prepare 2770 storage/fonts
prepare 0751 storage
