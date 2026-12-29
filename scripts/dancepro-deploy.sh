#!/usr/bin/env bash
# One manual/SSM entry point. Execute a private snapshot before changing Git.
set -Eeuo pipefail
set +x

if [[ "${1:-}" == --help || "${1:-}" == -h ]]; then
    printf 'Usage: bash scripts/dancepro-deploy.sh [[--private-test] [--dry-run] | --prepare-first] <tested-full-branch-sha>\n'
    exit 0
fi
if [[ "${DANCEPRO_SNAPSHOT_FILE:-}" != "${BASH_SOURCE[0]}" || "${DANCEPRO_SNAPSHOT_FILE:-}" != /tmp/dancepro-deploy.* ]]; then
    snapshot="$(mktemp /tmp/dancepro-deploy.XXXXXX)"
    cp -- "${BASH_SOURCE[0]}" "$snapshot"
    export DANCEPRO_SNAPSHOT_FILE="$snapshot"
    exec /bin/bash "$snapshot" "$@"
fi

readonly APP_DIR="${DANCEPRO_APP_DIR:-/var/www/dancepro-api}"
readonly STAGING_PARENT="${DANCEPRO_STAGING_PARENT:-/var/www/dancepro-staging}"
readonly DEPLOY_USER="${DANCEPRO_DEPLOY_USER:-dancepro-deploy}"
readonly RUNTIME_USER="${DANCEPRO_RUNTIME_USER:-dancepro}"
readonly APP_GROUP="${DANCEPRO_APP_GROUP:-dancepro}"
readonly PHP_BIN="${DANCEPRO_PHP_BIN:-/usr/bin/php}"
readonly PHP_FPM_SERVICE="${DANCEPRO_PHP_FPM_SERVICE:-php-fpm.service}"
ORIGIN_HOST="${DANCEPRO_ORIGIN_HOST:-}"
readonly ORIGIN_SCHEME="${DANCEPRO_ORIGIN_SCHEME:-https}"
readonly ORIGIN_PORT="${DANCEPRO_ORIGIN_PORT:-443}"
readonly EXPECTED_REMOTE_URL="${DANCEPRO_EXPECTED_REMOTE_URL:-https://github.com/kindeller/dancepro-api.git}"
readonly LOCK_FILE="${DANCEPRO_DEPLOY_LOCK_FILE:-/var/lock/dancepro-deploy.lock}"
readonly LOG_DIR="${DANCEPRO_DEPLOY_LOG_DIR:-/var/log/dancepro-deploy}"
readonly BRANCH=management-hub-mobile-api
readonly WORKER_SERVICES=(dancepro-queue.service dancepro-programmes.service dancepro-guardduty-results.service)
VALIDATION_OPTIONS=()
DRY_RUN=false
FIRST=false
TARGET_COMMIT="" CURRENT_COMMIT="" ROLLBACK_TAG=""
MAINTENANCE_REQUESTED=false
RELEASE_STAGE="" ASSET_BACKUP=""
umask 077
RUN_DIR="$(mktemp -d /tmp/dancepro-checks.XXXXXX)"
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
export GIT_TERMINAL_PROMPT=0 COMPOSER_NO_INTERACTION=1

fail() { printf 'ERROR: %s\n' "$1" >&2; exit 1; }
log() { printf '\n=== %s ===\n' "$1"; }
artisan() { (umask 007; sudo -n -u "$RUNTIME_USER" -- "$PHP_BIN" "$APP_DIR/artisan" "$@"); }

# The runtime user creates Laravel files. Only deployment-owned generated leftovers need
# repair; never chmod arbitrary storage, credentials, uploads, or .git metadata.
permissions() {
    git ls-files -z > "$RUN_DIR/tracked"
    "$PHP_BIN" /dev/stdin "$APP_DIR" "$APP_GROUP" "$(id -u)" "$1" "$RUN_DIR/tracked" <<'PHP'
<?php
[$script, $root, $group, $owner, $scope, $manifest] = $argv;
chdir($root);
$device = stat('.')['dev'];
$nodes = [];
$add = function (string $path) use (&$nodes, $device, $owner, $scope): void {
    $parent = $path;
    while ($parent !== '.') {
        if (is_link($parent)) { throw new RuntimeException("Refusing symlink: $parent"); }
        $parent = dirname($parent);
    }
    $stat = lstat($path);
    if ($stat === false || $stat['dev'] !== $device || (!is_dir($path) && (!is_file($path) || $stat['nlink'] !== 1))) {
        throw new RuntimeException("Unsafe file or filesystem boundary: $path");
    }
    if ($stat['uid'] !== (int) $owner) {
        if ($scope === 'generated') { return; }
        throw new RuntimeException("Operator must review ownership: $path");
    }
    $public = $path === 'public' || str_starts_with($path, 'public/');
    $nodes[$path] = $scope === 'generated'
        ? (is_dir($path) ? 02770 : 0660)
        : (is_dir($path) ? ($public ? 02755 : 02750) : ($public ? 0644 : 0640) | (($stat['mode'] & 0111) ? ($public ? 0111 : 0110) : 0));
};
if ($scope === 'code') {
    foreach (explode("\0", file_get_contents($manifest)) as $path) {
        if ($path === '' || preg_match('~^(storage/|bootstrap/cache/|\.env(?:\.|$)|\.git/)~', $path)) { continue; }
        $add($path);
        for ($parent = dirname($path); $parent !== '.'; $parent = dirname($parent)) { $add($parent); }
    }
    $trees = ['vendor'];
} else {
    $trees = ['bootstrap/cache', 'storage/framework/views'];
    foreach (['storage/framework/down', 'storage/framework/maintenance.php'] as $path) {
        if (file_exists($path) || is_link($path)) { $add($path); }
    }
}
foreach ($trees as $tree) {
    $add($tree);
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $entry) { $add($entry->getPathname()); }
}
// Validate the full scope before changing modes. No symlinks are followed.
foreach ($nodes as $path => $mode) {
    if (!chgrp($path, $group) || !chmod($path, $mode)) { throw new RuntimeException("Cannot prepare permissions: $path"); }
}
PHP
}

publish_assets() {
    log 'Publish validated frontend assets'
    node "$RELEASE_STAGE/scripts/validate-vite-build.mjs" "$RELEASE_STAGE/public/build"
    find "$RELEASE_STAGE/public/build" -type d -exec chmod 0755 {} +
    find "$RELEASE_STAGE/public/build" -type f -exec chmod 0644 {} +
    chgrp -R "$APP_GROUP" "$RELEASE_STAGE/public/build"
    # Both paths are on the application filesystem. Only complete directories move.
    if [[ -d public/build ]]; then
        ASSET_BACKUP="$RELEASE_STAGE/previous-build"
        mv -T public/build "$ASSET_BACKUP"
        printf 'Previous assets: %s\n' "$ASSET_BACKUP"
    fi
    mv -T "$RELEASE_STAGE/public/build" public/build
}

http_once() {
    local path="$1" expected="${2:-ready}" status type result accept=text/html
    [[ "$path" != /up && "$path" != /api/studios ]] || accept=application/json
    result="$(curl --silent --show-error --noproxy '*' \
        --resolve "$ORIGIN_HOST:$ORIGIN_PORT:127.0.0.1" --header "Accept: $accept" \
        --connect-timeout 3 --max-time 10 --output "$RUN_DIR/body" \
        --write-out '%{http_code}\n%{content_type}' "$ORIGIN_SCHEME://$ORIGIN_HOST:$ORIGIN_PORT$path")" || return 1
    status="${result%%$'\n'*}"; type="${result#*$'\n'}"
    if [[ "$expected" == closed ]]; then
        [[ "$status" == 503 ]] && grep -Eq 'temporarily unavailable|DancePro deployment maintenance' "$RUN_DIR/body"
        return
    fi
    [[ "$status" == 200 ]] || return 1
    case "$path" in
        /|/login)
            [[ "$type" == text/html* ]] || return 1
            if [[ "$path" == / ]]; then grep -Fq 'DancePro' "$RUN_DIR/body" && grep -Fq '<html' "$RUN_DIR/body"
            else grep -Fq 'name="email"' "$RUN_DIR/body" && grep -Fq 'name="password"' "$RUN_DIR/body"; fi ;;
        /up|/api/studios)
            [[ "$type" == application/json* ]] || return 1
            "$PHP_BIN" -r '
                $data = json_decode(file_get_contents($argv[2]), true);
                $ok = is_array($data) && ($argv[1] === "/up" ? ($data["status"] ?? null) === "up"
                    : ($data["success"] ?? null) === true && isset($data["data"]) && is_array($data["data"]) && array_is_list($data["data"]));
                exit($ok ? 0 : 1);
            ' "$path" "$RUN_DIR/body" ;;
        /build/*)
            [[ "$type" == *javascript* ]] && cmp -s "public$path" "$RUN_DIR/body" ;;
        *) return 1 ;;
    esac
}

http_check() {
    local attempt
    for attempt in 1 2 3; do
        if http_once "$@"; then return 0; fi
        ((attempt == 3)) || sleep 1
    done
    return 1
}

# If Laravel cannot boot after a failure, close the public entry point without
# loading dependencies. Only the two exact maintenance paths are replaced.
close_on_failure() (
    artisan down --render=errors.503 && http_check / closed && return 0
    [[ "$(readlink -f storage/framework)" == "$APP_DIR/storage/framework" ]] || return 1
    for path in storage/framework/down storage/framework/maintenance.php; do
        [[ ! -L "$path" && (! -e "$path" || (-f "$path" && "$(stat -c %h "$path")" == 1)) ]] || return 1
    done
    # Keep emergency files on the application filesystem so rename is atomic.
    local fallback_dir
    fallback_dir="$(mktemp -d storage/framework/.deployment-maintenance.XXXXXX)" || return 1
    trap 'rm -f -- "$fallback_dir/down" "$fallback_dir/maintenance.php"; rmdir "$fallback_dir"' EXIT
    printf '{"status":503,"template":"DancePro deployment maintenance."}\n' > "$fallback_dir/down"
    printf '<?php http_response_code(503); header("Content-Type: text/plain"); echo "DancePro deployment maintenance."; exit;\n' > "$fallback_dir/maintenance.php"
    chgrp "$APP_GROUP" "$fallback_dir/down" "$fallback_dir/maintenance.php" || return 1
    chmod 0640 "$fallback_dir/down" "$fallback_dir/maintenance.php" || return 1
    mv -T "$fallback_dir/down" storage/framework/down || return 1
    mv -T "$fallback_dir/maintenance.php" storage/framework/maintenance.php || return 1
    http_check / closed
)

on_exit() {
    local status=$?
    trap - EXIT
    if ((status != 0)); then
        if [[ "$MAINTENANCE_REQUESTED" == true ]]; then
            if close_on_failure; then printf 'Deployment failed; maintenance HTTP 503 verified.\n' >&2
            else printf 'CRITICAL: maintenance could not be verified. Block traffic at Nginx and inspect locally.\n' >&2; fi
            sudo -n /usr/bin/systemctl stop "${WORKER_SERVICES[@]}" || printf 'CRITICAL: could not stop queue workers.\n' >&2
        fi
        printf 'Review the deployment log and migration state. Rollback reference: %s. No database rollback/restore was attempted.\n' "${ROLLBACK_TAG:-not-created}" >&2
    fi
    if [[ -n "$RELEASE_STAGE" ]]; then
        printf 'Release staging retained for inspection/recovery: %s\nPrevious assets: %s\n' "$RELEASE_STAGE" "${ASSET_BACKUP:-none}"
    fi
    rm -f -- "$RUN_DIR/"{tracked,body,down,maintenance.php}
    rmdir "$RUN_DIR" 2>/dev/null || true
    rm -f -- "$DANCEPRO_SNAPSHOT_FILE"
    exit "$status"
}
trap on_exit EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Supplying the exact SHA authorises pending migrations, as in the supplied updater.
# Keep --non-interactive compatible with the existing SSM invocation.
while [[ "${1:-}" == --* ]]; do
    case "$1" in
        --prepare-first) FIRST=true ;;
        --dry-run) DRY_RUN=true ;;
        --private-test) VALIDATION_OPTIONS=(--private-test) ;;
        --non-interactive) ;;
        *) fail "Unknown option: $1" ;;
    esac
    shift
done
[[ $# == 1 && "$1" =~ ^[0-9a-f]{40}$ ]] || fail 'Supply one lowercase, 40-character approved commit SHA.'
[[ "$FIRST" != true || ( "$DRY_RUN" != true && ${#VALIDATION_OPTIONS[@]} == 0 ) ]] || fail 'Use a single deployment mode.'
TARGET_COMMIT="$1"
[[ "$(id -un)" == "$DEPLOY_USER" && "$DEPLOY_USER" != "$RUNTIME_USER" ]] || fail 'Run as the deployment user, not root or PHP-FPM.'
cd "$APP_DIR"
[[ -x "$PHP_BIN" ]] || fail "PHP CLI is missing: $PHP_BIN"
for command in git composer curl sudo flock stat mktemp node npm tar; do command -v "$command" >/dev/null || fail "Missing command: $command"; done
NODE_MAJOR="$(node --version | cut -d. -f1 | tr -d v)"
[[ "$NODE_MAJOR" =~ ^[0-9]+$ && "$NODE_MAJOR" -ge 24 ]] || fail 'Node.js 24+ is required for the V3 build.'
NPM_MAJOR="$(npm --version | cut -d. -f1)"
[[ "$NPM_MAJOR" =~ ^[0-9]+$ && "$NPM_MAJOR" -ge 10 ]] || fail 'npm 10+ is required.'
[[ -d "$STAGING_PARENT" && ! -L "$STAGING_PARENT" && "$(readlink -f "$STAGING_PARENT")" == "$STAGING_PARENT" ]] || fail 'Staging parent must be an existing directory without symlink components.'
[[ "$(stat -c %u "$STAGING_PARENT")" == "$(id -u)" && "$(stat -c %a "$STAGING_PARENT")" == 700 && -w "$STAGING_PARENT" && -x "$STAGING_PARENT" ]] || fail 'Staging parent must be deployment-owned, writable and mode 0700.'
[[ "$(stat -c %d "$STAGING_PARENT")" == "$(stat -c %d public)" ]] || fail 'Staging parent and public must share a filesystem.'
[[ ! -e public/hot && ! -L public/hot ]] || fail 'Remove the reviewed stale public/hot marker before deployment.'
[[ ! -L public/build && (! -e public/build || -d public/build) ]] || fail 'public/build must be a regular directory.'
id -nG | tr ' ' '\n' | grep -Fxq "$APP_GROUP" || fail "Deployment user needs membership of $APP_GROUP."
[[ "$(readlink -f .)" == "$APP_DIR" && "$(stat -c %u .)" == "$(id -u)" && "$(stat -c %G .)" == "$APP_GROUP" && "$(stat -c %a .)" == 2751 && -w . ]] || fail 'Provision the application root with the shared group and deployment ownership.'
for directory in storage/framework storage/framework/views bootstrap/cache; do
    [[ -d "$directory" && -w "$directory" && "$(readlink -f "$directory")" == "$APP_DIR/$directory" ]] || fail "Review runtime directory: $directory"
done
mkdir -p "$LOG_DIR"
readonly LOG_FILE="$LOG_DIR/deploy-$(date -u +%Y%m%d-%H%M%S)-${TARGET_COMMIT:0:12}.log"
exec > >(tee -a "$LOG_FILE") 2>&1
exec 9>>"$LOCK_FILE"
flock --exclusive --nonblock 9 || fail 'A deployment or scheduler run holds the lock; retry after it finishes.'
[[ "$(git branch --show-current)" == "$BRANCH" ]] || fail 'Unexpected branch.'
remote="$(git remote get-url origin)"
if [[ "$remote" != "$EXPECTED_REMOTE_URL" ]]; then
    [[ -z "${DANCEPRO_EXPECTED_REMOTE_URL:-}" && "$remote" == git@github.com:kindeller/dancepro-api.git ]] || fail 'Unexpected origin.'
fi
status="$(git status --porcelain)"
[[ -z "$status" ]] || fail 'Production working tree is not clean.'
CURRENT_COMMIT="$(git rev-parse HEAD)"
(umask 027; git fetch --no-tags origin "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH")
git cat-file -e "$TARGET_COMMIT^{commit}"
git merge-base --is-ancestor "$TARGET_COMMIT" "origin/$BRANCH" || fail "Target is not on origin/$BRANCH."
git merge-base --is-ancestor "$CURRENT_COMMIT" "$TARGET_COMMIT" || fail 'Target is not a fast-forward.'
if [[ "$FIRST" == true ]]; then
    [[ "$CURRENT_COMMIT" == "$TARGET_COMMIT" ]] || fail 'First preparation requires the exact checked-out SHA.'
    for path in .env vendor public/build public/storage storage/framework/down; do
        [[ ! -e "$path" && ! -L "$path" ]] || fail "First preparation requires a fresh checkout. Found $path."
    done
    "$PHP_BIN" scripts/check-production-runtime.php
    composer check-platform-reqs --lock --no-dev
    # Build in private staging so npm never writes into the live checkout.
    RELEASE_STAGE="$(mktemp -d "$STAGING_PARENT/dancepro-release.XXXXXX")"
    git archive "$TARGET_COMMIT" | tar -x -C "$RELEASE_STAGE"
    (
        cd "$RELEASE_STAGE"
        umask 027
        composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-scripts
        npm ci --include=dev --no-audit --no-fund
        npm run build
        node scripts/validate-vite-build.mjs public/build
    )
    mv -T "$RELEASE_STAGE/vendor" vendor
    permissions code
    publish_assets
    ln -s ../storage/app/public public/storage
    echo 'First build prepared. Configure the runtime environment before migration or startup.'
    exit 0
fi
[[ -L public/storage && "$(readlink -f public/storage)" == "$APP_DIR/storage/app/public" ]] || fail 'Review the public/storage link before deploying.'
[[ -f .env && -f vendor/autoload.php ]] || fail 'Production configuration or dependencies are missing.'
artisan list --raw > /dev/null
# Inspect runtime-owned configuration through Artisan; do not read .env as deploy user.
HEALTHCHECK_URL="$(artisan production:healthcheck-url --no-ansi)"
if [[ -z "$ORIGIN_HOST" ]]; then
    ORIGIN_HOST="$("$PHP_BIN" -r 'echo parse_url($argv[1], PHP_URL_HOST);' "$HEALTHCHECK_URL")"
fi
[[ "$ORIGIN_HOST" =~ ^[a-zA-Z0-9.-]+$ && "$ORIGIN_HOST" != example.invalid && "$ORIGIN_PORT" =~ ^[0-9]+$ && ("$ORIGIN_SCHEME" == http || "$ORIGIN_SCHEME" == https) ]] || fail 'Invalid origin settings.'
for service in "${WORKER_SERVICES[@]}" "$PHP_FPM_SERVICE"; do
    [[ "$(/usr/bin/systemctl show "$service" --property=LoadState --value)" == loaded ]] || fail "Required service missing: $service"
    /usr/bin/systemctl is-enabled --quiet "$service" || fail "Service must be enabled: $service"
done
sudo -n -l -u "$RUNTIME_USER" -- "$PHP_BIN" "$APP_DIR/artisan" list --raw >/dev/null || fail 'Review the runtime-user Artisan sudo grant.'
"$PHP_BIN" scripts/check-production-runtime.php
composer check-platform-reqs --lock --no-dev
# Reject a mismatched validation mode before stopping a healthy release.
log "Check installed configuration (${VALIDATION_OPTIONS[0]:-production})"
artisan production:validate "${VALIDATION_OPTIONS[@]}"
artisan migrate:status >/dev/null
bash scripts/dancepro-migrate.sh check
sudo -n -l -- /usr/bin/systemctl reload "$PHP_FPM_SERVICE" >/dev/null || fail 'The exact PHP-FPM reload command needs noninteractive permission.'
/usr/bin/systemctl is-active --quiet "$PHP_FPM_SERVICE" || fail 'PHP-FPM is not active.'
sudo -n -l -- /usr/bin/systemctl stop "${WORKER_SERVICES[@]}" >/dev/null
sudo -n -l -- /usr/bin/systemctl start "${WORKER_SERVICES[@]}" >/dev/null
http_check /up || fail 'Current origin health failed; investigate before deployment.'
if [[ "$DRY_RUN" == true ]]; then
    git diff --stat "$CURRENT_COMMIT..$TARGET_COMMIT"
    printf 'Dry run: no checkout, backup, permission, migration, or maintenance changes.\n'
    exit 0
fi
log 'Build approved frontend before changing the live release'
RELEASE_STAGE="$(mktemp -d "$STAGING_PARENT/dancepro-release.XXXXXX")"
[[ "$(stat -c %d "$RELEASE_STAGE")" == "$(stat -c %d public)" ]] || fail 'Build staging and public must share a filesystem.'
# Only tracked release inputs enter staging: never production .env, keys or uploads.
git archive "$TARGET_COMMIT" | tar -x -C "$RELEASE_STAGE"
# Tailwind scans Laravel pagination templates. Supply them without Composer hooks.
mkdir -p "$RELEASE_STAGE/vendor/laravel/framework/src/Illuminate/Pagination/resources"
cp -R vendor/laravel/framework/src/Illuminate/Pagination/resources/views "$RELEASE_STAGE/vendor/laravel/framework/src/Illuminate/Pagination/resources/"
(
    cd "$RELEASE_STAGE"
    "$PHP_BIN" scripts/check-production-runtime.php
    composer check-platform-reqs --lock --no-dev
    npm ci --include=dev --no-audit --no-fund
    npm run build
    node scripts/validate-vite-build.mjs public/build
)

# RDS owns recovery. No logical dump, snapshot, backup upload or S3 pruning here.
log 'Enable maintenance before updating code'
MAINTENANCE_REQUESTED=true
permissions code
permissions generated
artisan down --render=errors.503
http_check / closed || fail 'Maintenance response not verified; checkout was not changed.'
log 'Stop queue workers and GuardDuty consumer before activation'
sudo -n /usr/bin/systemctl stop "${WORKER_SERVICES[@]}"
for service in "${WORKER_SERVICES[@]}"; do
    [[ "$(/usr/bin/systemctl show "$service" --property=ActiveState --value)" == inactive ]] || fail "Worker did not stop: $service"
    [[ "$(/usr/bin/systemctl show "$service" --property=Result --value)" == success ]] || fail "Worker stop failed or timed out: $service"
done
ROLLBACK_TAG="pre-deploy-$(date -u +%Y%m%d-%H%M%S)-${CURRENT_COMMIT:0:12}"
git tag "$ROLLBACK_TAG" "$CURRENT_COMMIT"
log 'Update approved release'
(umask 027; git merge --ff-only "$TARGET_COMMIT")
permissions code
log 'Install locked dependencies'
(umask 027; composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-progress --no-scripts)
permissions code
artisan package:discover --no-ansi
permissions generated
publish_assets
log 'Validate, migrate with deployment access and rebuild runtime caches'
for command in config:clear event:clear route:clear view:clear; do artisan "$command"; done
artisan production:validate "${VALIDATION_OPTIONS[@]}"
bash scripts/dancepro-migrate.sh apply || fail 'Migration failed and may be partially applied; review before recovery.'
artisan migrate:status --pending=1 --no-ansi || fail 'Pending migrations remain.'
for command in config:cache event:cache route:cache view:cache; do artisan "$command"; done
artisan list --raw > /dev/null
[[ -L public/storage && "$(readlink -f public/storage)" == "$APP_DIR/storage/app/public" ]] || fail 'Review public/storage; it must point to storage/app/public.'
sudo -n /usr/bin/systemctl reload "$PHP_FPM_SERVICE"
http_check /up || fail 'PHP-FPM health failed while maintenance remained active.'
[[ ! -e public/hot && ! -L public/hot ]] || fail 'Production must not contain public/hot.'
PLAYER_ASSET="$(node "$RELEASE_STAGE/scripts/validate-vite-build.mjs" public/build --player)"
http_check "/build/$PLAYER_ASSET" || fail 'Vite concert player HTTP check failed.'
artisan production:check-dependencies "${VALIDATION_OPTIONS[@]}"
(umask 007; sudo -n -u "$RUNTIME_USER" -- "$PHP_BIN" "$APP_DIR/scripts/check-deployment.php" "$APP_DIR")
http_check / closed || fail 'Maintenance must remain active during application checks.'
status="$(git status --porcelain)"
[[ "$(git rev-parse HEAD)" == "$TARGET_COMMIT" && -z "$status" ]] || fail 'Checkout changed during deployment.'
log 'Reopen and check application responses'
artisan up
# Cache compilation/bootstrap and FPM /up passed before reopening. Full route
# responses are checked immediately afterward; any failure re-enters maintenance.
for path in /up / /login /api/studios; do http_check "$path" || fail "Application response check failed: $path"; done
log 'Start workers on the verified release'
sudo -n /usr/bin/systemctl start "${WORKER_SERVICES[@]}"
sleep 2
for service in "${WORKER_SERVICES[@]}"; do
    /usr/bin/systemctl is-active --quiet "$service" || fail "Worker failed to start: $service"
done
printf '{"commit":"%s","rollback_tag":"%s"}\n' \
    "$TARGET_COMMIT" "$ROLLBACK_TAG" > "$LOG_DIR/current-deployment.json"
MAINTENANCE_REQUESTED=false
printf 'Deployment successful: %s\nRollback reference: %s\nLog: %s\n' "$TARGET_COMMIT" "$ROLLBACK_TAG" "$LOG_FILE"
