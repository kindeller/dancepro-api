#!/usr/bin/env bash
# Real ownership/mode checks in a temporary fixture; never changes host accounts.
set -Eeuo pipefail
[[ "$(id -u)" == 0 && -n "${LARAVEL_SAIL:-}" ]] || {
    printf 'Run through Sail as root: sail exec -T -u root laravel.test bash tests/Deployment/permissions.sh\n' >&2
    exit 1
}
PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TEST_ROOT="$(mktemp -d /tmp/dancepro-permissions.XXXXXX)"
trap 'rm -rf -- "$TEST_ROOT"' EXIT
chmod 0755 "$TEST_ROOT"
DEPLOY_ID="$(id -u sail)"
DEPLOY_GID="$(id -g sail)"
RUNTIME_ID="$(id -u www-data)"
SHARED_GROUP="$(id -g www-data)"
APP_DIR="$TEST_ROOT/app"
mkdir -p "$APP_DIR/"{app,public,bootstrap/cache,vendor/composer,storage/framework/views,storage/private,scripts,.git} "$TEST_ROOT/bin" "$TEST_ROOT/run"
for path in app/code.php bootstrap/app.php public/index.php vendor/composer/fixture.php scripts/tool.sh; do
    printf '<?php // fixture\n' > "$APP_DIR/$path"
done
printf 'private fixture\n' > "$APP_DIR/.env"
printf 'private fixture\n' > "$APP_DIR/storage/private/key"
printf 'git fixture\n' > "$APP_DIR/.git/config"
printf '<?php // deploy generated\n' > "$APP_DIR/bootstrap/cache/deploy.php"
printf '<?php // runtime generated\n' > "$APP_DIR/bootstrap/cache/runtime.php"
chown -R "$DEPLOY_ID:$DEPLOY_GID" "$APP_DIR" "$TEST_ROOT/run"
chown "$RUNTIME_ID:$SHARED_GROUP" "$APP_DIR/.env" "$APP_DIR/storage/private/key" "$APP_DIR/bootstrap/cache/runtime.php"
chgrp "$SHARED_GROUP" "$APP_DIR"
chmod 2751 "$APP_DIR"
chmod 0600 "$APP_DIR/.env" "$APP_DIR/storage/private/key" "$APP_DIR/.git/config" "$APP_DIR/bootstrap/cache/"*.php
chmod 0600 "$APP_DIR/app/code.php" "$APP_DIR/vendor/composer/fixture.php" "$APP_DIR/public/index.php"
chmod 0700 "$APP_DIR/scripts/tool.sh"
printf '%s\0' app/code.php bootstrap/app.php public/index.php scripts/tool.sh .env storage/private/key .git/config > "$TEST_ROOT/tracked"
cat > "$TEST_ROOT/bin/git" <<'GIT'
#!/bin/bash
[[ "$*" == 'ls-files -z' ]] || exit 1
cat "$FIXTURE_TRACKED"
GIT
chmod 0755 "$TEST_ROOT/bin/git"
# Run the updater's actual functions, rather than duplicating permission rules.
python3 - "$PROJECT_ROOT/scripts/dancepro-deploy.sh" "$TEST_ROOT/functions" <<'PY'
from pathlib import Path
import sys
source = Path(sys.argv[1]).read_text()
permissions = source[source.index('permissions() {'):source.index('\npublish_assets() {')]
artisan = next(line for line in source.splitlines() if line.startswith('artisan() {'))
Path(sys.argv[2]).write_text(artisan + '\n' + permissions)
PY
run_permissions() {
    setpriv --reuid="$DEPLOY_ID" --regid="$DEPLOY_GID" --groups="$SHARED_GROUP" env \
        APP_DIR="$APP_DIR" APP_GROUP=www-data PHP_BIN=/usr/bin/php RUN_DIR="$TEST_ROOT/run" \
        FIXTURE_TRACKED="$TEST_ROOT/tracked" PATH="$TEST_ROOT/bin:$PATH" \
        /bin/bash -c 'set -e; cd "$APP_DIR"; source "$1"; permissions "$2"' -- "$TEST_ROOT/functions" "$1"
}
runtime() { setpriv --reuid="$RUNTIME_ID" --regid="$SHARED_GROUP" --clear-groups "$@"; }
nginx_identity() { setpriv --reuid="$(id -u nobody)" --regid="$(id -g nobody)" --clear-groups "$@"; }

printf 'Checking scoped code/vendor repair as a nonroot deployment owner...\n'
run_permissions code
[[ "$(stat -c %a "$APP_DIR/app/code.php")" == 640 ]]
[[ "$(stat -c %a "$APP_DIR/vendor/composer/fixture.php")" == 640 ]]
[[ "$(stat -c %a "$APP_DIR/scripts/tool.sh")" == 750 ]]
[[ "$(stat -c %a "$APP_DIR/app")" == 2750 ]]
[[ "$(stat -c %a "$APP_DIR/public/index.php")" == 644 ]]
[[ "$(stat -c %G "$APP_DIR/app/code.php")" == www-data ]]
runtime test -r "$APP_DIR/app/code.php"
runtime test ! -w "$APP_DIR/app/code.php"
runtime test ! -w "$APP_DIR/app"
nginx_identity test -r "$APP_DIR/public/index.php"
nginx_identity test ! -r "$APP_DIR/app/code.php"
for path in .env storage/private/key .git/config; do [[ "$(stat -c %a "$APP_DIR/$path")" == 600 ]]; done
setpriv --reuid="$DEPLOY_ID" --regid="$DEPLOY_GID" --groups="$SHARED_GROUP" test ! -r "$APP_DIR/.env"

printf 'Checking setgid handles newly replaced code, including restrictive modes...\n'
setpriv --reuid="$DEPLOY_ID" --regid="$DEPLOY_GID" --groups="$SHARED_GROUP" \
    /bin/bash -c 'umask 077; printf "<?php // replacement\n" > "$1/app/replaced.php"' -- "$APP_DIR"
printf '%s\0' app/replaced.php >> "$TEST_ROOT/tracked"
[[ "$(stat -c %G "$APP_DIR/app/replaced.php")" == www-data ]]
run_permissions code
runtime test -r "$APP_DIR/app/replaced.php"

printf 'Checking generated repair preserves runtime-owned private files...\n'
run_permissions generated
[[ "$(stat -c %a "$APP_DIR/bootstrap/cache/deploy.php")" == 660 ]]
[[ "$(stat -c %a "$APP_DIR/bootstrap/cache/runtime.php")" == 600 ]]
[[ "$(stat -c %u "$APP_DIR/bootstrap/cache/runtime.php")" == "$RUNTIME_ID" ]]
[[ "$(stat -c %a "$APP_DIR/bootstrap/cache")" == 2770 ]]
# The sudo double really drops identity, without granting/changing any host sudo rule.
cat > "$TEST_ROOT/bin/sudo" <<SUDO
#!/bin/bash
set -eu
[[ "\$1" == -n && "\$2" == -u && "\$3" == www-data && "\$4" == -- ]]
shift 4
exec setpriv --reuid=$RUNTIME_ID --regid=$SHARED_GROUP --clear-groups "\$@"
SUDO
chmod 0755 "$TEST_ROOT/bin/sudo"
cat > "$APP_DIR/artisan" <<'PHP'
<?php
if (posix_geteuid() !== (int) getenv('EXPECTED_RUNTIME_ID')) { exit(1); }
file_put_contents(__DIR__.'/bootstrap/cache/fresh.php', '<?php // runtime cache');
PHP
chmod 0644 "$APP_DIR/artisan"
APP_DIR="$APP_DIR" RUNTIME_USER=www-data PHP_BIN=/usr/bin/php EXPECTED_RUNTIME_ID="$RUNTIME_ID" \
    PATH="$TEST_ROOT/bin:$PATH" /bin/bash -c 'source "$1"; artisan config:cache' -- "$TEST_ROOT/functions"
[[ "$(stat -c %u "$APP_DIR/bootstrap/cache/fresh.php")" == "$RUNTIME_ID" ]]
runtime test -r "$APP_DIR/bootstrap/cache/fresh.php"
nginx_identity test ! -r "$APP_DIR/bootstrap/cache/fresh.php"

printf 'Checking symlinks, hard links and unexpected owners fail before changes...\n'
chmod 0600 "$APP_DIR/app/code.php"
ln -s ../storage/private/key "$APP_DIR/app/unsafe.php"
printf '%s\0' app/unsafe.php >> "$TEST_ROOT/tracked"
if run_permissions code > "$TEST_ROOT/failure" 2>&1; then exit 1; fi
grep -q 'Refusing symlink' "$TEST_ROOT/failure"
[[ "$(stat -c %a "$APP_DIR/app/code.php")" == 600 ]]
rm "$APP_DIR/app/unsafe.php"
ln "$APP_DIR/storage/private/key" "$APP_DIR/app/unsafe.php"
if run_permissions code > "$TEST_ROOT/failure" 2>&1; then exit 1; fi
grep -q 'Unsafe file' "$TEST_ROOT/failure"
[[ "$(stat -c %a "$APP_DIR/storage/private/key")" == 600 ]]
rm "$APP_DIR/app/unsafe.php"
printf 'foreign owner\n' > "$APP_DIR/app/unsafe.php"
chown "$RUNTIME_ID:$SHARED_GROUP" "$APP_DIR/app/unsafe.php"
if run_permissions code > "$TEST_ROOT/failure" 2>&1; then exit 1; fi
grep -q 'Operator must review ownership' "$TEST_ROOT/failure"
[[ "$(stat -c %a "$APP_DIR/app/code.php")" == 600 ]]
printf 'Permission integration passed with real separate Unix identities; private files unchanged.\n'

printf 'Checking first-install layout and refusal of an existing environment...\n'
fresh="$TEST_ROOT/fresh"
mkdir -p "$fresh"/{bootstrap/cache,storage/app/private,storage/framework/cache/data,public}
touch "$fresh/artisan"
chown -R sail:www-data "$fresh"
sed -e 's/dancepro-deploy/sail/g' -e 's/dancepro/www-data/g' -e "s@^app=.*@app=$fresh@" \
    "$PROJECT_ROOT/scripts/dancepro-layout.sh" > "$TEST_ROOT/layout"
bash "$TEST_ROOT/layout"
bash "$TEST_ROOT/layout"
[[ "$(stat -c %U:%a "$fresh/storage/framework")" == www-data:2770 ]]
[[ "$(stat -c %U:%a "$fresh/storage/app/private/keys")" == www-data:700 ]]
[[ "$(stat -c %U:%a "$fresh/storage/app/public")" == www-data:755 ]]
touch "$fresh/.env"
if bash "$TEST_ROOT/layout"; then exit 1; fi
printf 'First-install layout passed.\n'
