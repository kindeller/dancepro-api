#!/usr/bin/env bash

# DancePro production deployment script
#
# Normal deployment:
#   dancepro-deploy
#
# Dry run:
#   dancepro-deploy --dry-run
#
# This script:
#   - validates the repository, branch, origin remote and production environment
#   - validates its own tracked state and the complete Git working tree
#   - verifies database connectivity before deployment
#   - fetches and previews origin/master
#   - supports a non-destructive --dry-run mode
#   - creates a timestamped rollback tag
#   - logs the complete deployment
#   - enters Laravel maintenance mode using a pre-rendered maintenance page
#   - excludes the scheduler and drains workers before any code/schema changes
#   - backs up using the old code, then activates the reviewed fast-forward commit
#   - reconciles locked production PHP dependencies on every deployment
#   - installs locked frontend dependencies, creates a verified Vite build and
#     removes build-only Node.js packages
#   - reviews and optionally runs pending migrations
#   - moves tracked operational documents out of public storage
#   - rebuilds Laravel caches
#   - verifies the public storage symlink
#   - reloads PHP 8.5 FPM and starts fresh workers only after HTTP health passes
#   - returns the application to service
#   - performs an HTTP health check
#   - prints rollback commands, timing and a deployment summary
#
set -Eeuo pipefail
umask 027

APP_DIR="/var/www/dancepro-api"
BRANCH="master"
REMOTE="origin"
EXPECTED_REMOTE_URL="https://github.com/kindeller/dancepro-api.git"
SCRIPT_RELATIVE_PATH="scripts/dancepro-deploy.sh"
PHP_BIN="/usr/bin/php8.5"
PHP_FPM_SERVICE="php8.5-fpm.service"
WORKER_SERVICES=(dancepro-queue.service dancepro-programmes.service)
HEALTHCHECK_URL=""
DEPLOY_LOG_DIR="$APP_DIR/storage/logs/deployments"

DRY_RUN=false
DEPLOY_STARTED=false
DEPLOY_SUCCEEDED=false
ROLLBACK_TAG=""
CURRENT_COMMIT=""
REMOTE_COMMIT=""
MIGRATION_CHANGES=""
COMPOSER_CHANGED=false

START_EPOCH="$(date +%s)"
DEPLOY_TIMESTAMP_UTC="$(date -u +'%Y-%m-%d_%H-%M-%S')"
DEPLOY_LOG_FILE="$DEPLOY_LOG_DIR/deploy-$DEPLOY_TIMESTAMP_UTC.log"

usage() {
    cat <<EOF
Usage:
  $(basename "$0")
  $(basename "$0") --dry-run
  $(basename "$0") --help

Options:
  --dry-run   Fetch and show exactly what would be deployed without changing
              the working tree, application state, database, caches or services.
  --help      Show this help text.

EOF
}

for arg in "$@"; do
    case "$arg" in
        --dry-run)
            DRY_RUN=true
            ;;
        --help|-h)
            usage
            exit 0
            ;;
        *)
            printf 'Unknown option: %s\n\n' "$arg" >&2
            usage >&2
            exit 1
            ;;
    esac
done

mkdir -p "$DEPLOY_LOG_DIR"
exec > >(tee -a "$DEPLOY_LOG_FILE") 2>&1

log() {
    printf '\n\033[1;34m=== %s ===\033[0m\n' "$1"
}

warn() {
    printf '\n\033[1;33mWARNING:\033[0m %s\n' "$1"
}

fail() {
    printf '\n\033[1;31mERROR:\033[0m %s\n' "$1" >&2
    exit 1
}

confirm() {
    local prompt="${1:-Continue?}"
    local answer
    read -r -p "$prompt [y/N]: " answer
    [[ "$answer" =~ ^[Yy]$ ]]
}

format_duration() {
    local total_seconds="$1"
    local minutes=$((total_seconds / 60))
    local seconds=$((total_seconds % 60))

    if (( minutes > 0 )); then
        printf '%dm %ds' "$minutes" "$seconds"
    else
        printf '%ds' "$seconds"
    fi
}

print_rollback_instructions() {
    [[ -n "$ROLLBACK_TAG" ]] || return 0

    cat <<EOF

Recovery:
  Keep maintenance mode active and both worker services stopped.
  Follow docs/handbook/EC2-Production-Runtime.md (Recovery) while holding
  storage/framework/deployment.lock exclusively. Recovery requires compatible
  code, dependencies, assets and schema, then caches, FPM reload, dependency
  checks and HTTPS /up health before workers start.
  Previous code reference: $ROLLBACK_TAG
  A code rollback does not reverse migrations. Review schema compatibility
  and the verified database backup before choosing a recovery release.
EOF
}

on_exit() {
    local exit_code=$?
    local end_epoch
    local duration

    end_epoch="$(date +%s)"
    duration="$(format_duration $((end_epoch - START_EPOCH)))"

    if [[ "$DEPLOY_STARTED" == true && "$DEPLOY_SUCCEEDED" != true ]]; then
        printf '\n\033[1;31mDeployment did not complete.\033[0m\n'
        # Also fail closed if health or worker startup failed after artisan up.
        "$PHP_BIN" artisan down >/dev/null 2>&1 || warn "Could not re-enter maintenance mode; intervene immediately."
        sudo -n /usr/bin/systemctl stop "${WORKER_SERVICES[@]}" || warn "Could not stop workers; intervene immediately."
        printf 'Maintenance mode requested and workers stopped; inspect any warnings above.\n'
        printf 'Elapsed time: %s\n' "$duration"
        printf 'Deployment log: %s\n' "$DEPLOY_LOG_FILE"
        print_rollback_instructions
    fi

    exit "$exit_code"
}
trap on_exit EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

log "DancePro deployment starting"
printf 'Mode:          %s\n' "$([[ "$DRY_RUN" == true ]] && echo "DRY RUN" || echo "LIVE DEPLOYMENT")"
printf 'Started:       %s UTC\n' "$(date -u +'%Y-%m-%d %H:%M:%S')"
printf 'Application:   %s\n' "$APP_DIR"
printf 'Branch:        %s/%s\n' "$REMOTE" "$BRANCH"
printf 'Health check:  %s\n' "${HEALTHCHECK_URL:-configured APP_URL/up}"
printf 'Log file:      %s\n' "$DEPLOY_LOG_FILE"

log "Preflight validation"

[[ -d "$APP_DIR" ]] || fail "Application directory does not exist: $APP_DIR"
cd "$APP_DIR"
[[ "$(id -un)" == dancepro ]] || fail "Run deployments as the dancepro application user."

# Cron holds a shared lock for the entire scheduler run. An exclusive lock
# waits for existing runs and excludes new runs and concurrent deployments.
if [[ "$DRY_RUN" != true ]]; then
    exec 9>storage/framework/deployment.lock
    flock --exclusive 9
fi

command -v git >/dev/null 2>&1 || fail "Git is not installed."
[[ -x "$PHP_BIN" ]] || fail "PHP 8.5 CLI is not installed at $PHP_BIN."
command -v flock >/dev/null 2>&1 || fail "flock (util-linux) is not installed."
command -v composer >/dev/null 2>&1 || fail "Composer is not installed."
command -v node >/dev/null 2>&1 || fail "Node.js is not installed. Node 20.19+ or 22.12+ is required."
command -v npm >/dev/null 2>&1 || fail "npm is not installed. npm 10+ is required."
command -v curl >/dev/null 2>&1 || fail "curl is not installed."
command -v systemctl >/dev/null 2>&1 || fail "systemctl is not available."

NODE_VERSION="$(node --version | sed 's/^v//')"
NODE_MAJOR="${NODE_VERSION%%.*}"
NODE_REMAINDER="${NODE_VERSION#*.}"
NODE_MINOR="${NODE_REMAINDER%%.*}"
if ! { [[ "$NODE_MAJOR" -eq 20 && "$NODE_MINOR" -ge 19 ]] || [[ "$NODE_MAJOR" -eq 22 && "$NODE_MINOR" -ge 12 ]] || [[ "$NODE_MAJOR" -gt 22 ]]; }; then
    fail "Unsupported Node.js version $NODE_VERSION. Install Node 20.19+ or 22.12+."
fi

NPM_MAJOR="$(npm --version | cut -d. -f1)"
[[ "$NPM_MAJOR" -ge 10 ]] || fail "Unsupported npm version $(npm --version). Install npm 10+."

[[ -f artisan ]] || fail "Laravel artisan file was not found."
[[ -f .env ]] || fail "The production .env file is missing."
[[ -f "$SCRIPT_RELATIVE_PATH" ]] || fail "Tracked deployment script is missing: $SCRIPT_RELATIVE_PATH"

git rev-parse --is-inside-work-tree >/dev/null 2>&1 || \
    fail "$APP_DIR is not a Git working tree."

CURRENT_BRANCH="$(git branch --show-current)"
[[ "$CURRENT_BRANCH" == "$BRANCH" ]] || \
    fail "Expected branch '$BRANCH', but '$CURRENT_BRANCH' is checked out."

ACTUAL_REMOTE_URL="$(git remote get-url "$REMOTE")"
[[ "$ACTUAL_REMOTE_URL" == "$EXPECTED_REMOTE_URL" ]] || \
    fail "Unexpected origin remote: $ACTUAL_REMOTE_URL"

# Explicit self-protection before the broader dirty-tree check.
if ! git diff --quiet -- "$SCRIPT_RELATIVE_PATH" || \
   ! git diff --cached --quiet -- "$SCRIPT_RELATIVE_PATH"; then
    git status --short -- "$SCRIPT_RELATIVE_PATH"
    fail "The deployment script has local changes. Commit or restore it before deploying."
fi

if [[ -n "$(git status --porcelain)" ]]; then
    git status --short
    fail "The working tree is not clean. Resolve the changes before deploying."
fi

# Laravel 13 reports the environment as:
# "INFO  The application environment is [production]."
APP_ENV_VALUE="$(
    "$PHP_BIN" artisan env --no-ansi 2>/dev/null |
    sed -n 's/.*application environment is \[\([^]]*\)\].*/\1/p'
)"

if [[ "$APP_ENV_VALUE" != "production" ]]; then
    "$PHP_BIN" artisan about --only=environment || true
    fail "This application is not reporting APP_ENV=production."
fi

printf 'Repository:    verified\n'
printf 'Origin remote: verified\n'
printf 'Branch:        verified\n'
printf 'Working tree:  clean\n'
printf 'Environment:   production\n'

log "Runtime and service checks"
"$PHP_BIN" scripts/check-production-runtime.php
composer check-platform-reqs --lock --no-dev
"$PHP_BIN" artisan production:validate
for service in "${WORKER_SERVICES[@]}" "$PHP_FPM_SERVICE"; do
    [[ "$(systemctl show "$service" --property=LoadState --value)" == loaded ]] || \
        fail "Required service is not installed: $service"
    systemctl is-enabled --quiet "$service" || fail "Required service is not enabled: $service"
done
# Check the exact privileged operations up front; sudo must not prompt after down.
if [[ "$DRY_RUN" != true ]]; then
    sudo -n -l /usr/bin/systemctl stop "${WORKER_SERVICES[@]}" >/dev/null
    sudo -n -l /usr/bin/systemctl start "${WORKER_SERVICES[@]}" >/dev/null
    sudo -n -l /usr/bin/systemctl reload "$PHP_FPM_SERVICE" >/dev/null
fi

log "Database connectivity check"
"$PHP_BIN" artisan migrate:status >/dev/null
printf 'Database connection: OK\n'

log "Fetch latest code"
git fetch "$REMOTE" "$BRANCH"

CURRENT_COMMIT="$(git rev-parse HEAD)"
REMOTE_COMMIT="$(git rev-parse "$REMOTE/$BRANCH")"

printf 'Current live commit:  %s\n' "$(git log -1 --oneline "$CURRENT_COMMIT")"
printf 'Remote master commit: %s\n' "$(git log -1 --oneline "$REMOTE_COMMIT")"

if [[ "$CURRENT_COMMIT" == "$REMOTE_COMMIT" ]]; then
    printf '\nThe live server is already up to date.\n'
    printf 'No deployment is required.\n'
    exit 0
fi

git merge-base --is-ancestor "$CURRENT_COMMIT" "$REMOTE_COMMIT" || \
    fail "origin/$BRANCH cannot fast-forward the current live commit."

log "Commits to deploy"
git log --oneline --decorate "$CURRENT_COMMIT..$REMOTE_COMMIT"

log "Changed files"
git diff --stat "$CURRENT_COMMIT..$REMOTE_COMMIT"

log "Change classification"

if git diff --quiet "$CURRENT_COMMIT" "$REMOTE_COMMIT" -- composer.json composer.lock; then
    printf 'Composer files: unchanged\n'
else
    COMPOSER_CHANGED=true
    printf 'Composer files: changed\n'
fi

if git diff --quiet "$CURRENT_COMMIT" "$REMOTE_COMMIT" -- routes config; then
    printf 'Routes/config: unchanged\n'
else
    printf 'Routes/config: changed\n'
fi

if git diff --quiet "$CURRENT_COMMIT" "$REMOTE_COMMIT" -- resources/views; then
    printf 'Blade views:   unchanged\n'
else
    printf 'Blade views:   changed\n'
fi

MIGRATION_CHANGES="$(git diff --name-status "$CURRENT_COMMIT" "$REMOTE_COMMIT" -- database/migrations || true)"

if [[ -n "$MIGRATION_CHANGES" ]]; then
    printf 'Migrations:    changed\n'
else
    printf 'Migrations:    unchanged\n'
fi

log "Migration review"

if [[ -n "$MIGRATION_CHANGES" ]]; then
    printf '%s\n' "$MIGRATION_CHANGES"
    printf '\nMigration diff:\n'
    git diff "$CURRENT_COMMIT" "$REMOTE_COMMIT" -- database/migrations || true
else
    printf 'No migration files changed.\n'
fi

if [[ "$DRY_RUN" == true ]]; then
    END_EPOCH="$(date +%s)"
    DURATION="$(format_duration $((END_EPOCH - START_EPOCH)))"

    log "Dry run complete"

    cat <<EOF

────────────────────────────────────────────────────────
DancePro Deployment Dry Run
────────────────────────────────────────────────────────
Current commit:  $(git log -1 --oneline "$CURRENT_COMMIT")
Target commit:   $(git log -1 --oneline "$REMOTE_COMMIT")
Composer files:  $([[ "$COMPOSER_CHANGED" == true ]] && echo "changed" || echo "unchanged")
Migration files: $([[ -n "$MIGRATION_CHANGES" ]] && echo "changed" || echo "unchanged")
Elapsed time:    $DURATION
Log file:        $DEPLOY_LOG_FILE
Changes made:    none
────────────────────────────────────────────────────────
EOF

    exit 0
fi

printf '\nA verified database backup should exist before continuing.\n'
confirm "Deploy these changes to production?" || fail "Deployment cancelled."

log "Create rollback tag"
ROLLBACK_TAG="pre-deploy-$(date -u +'%Y%m%d-%H%M%S')"
git tag "$ROLLBACK_TAG" "$CURRENT_COMMIT"
printf 'Created local rollback tag: %s -> %s\n' "$ROLLBACK_TAG" "$CURRENT_COMMIT"

DEPLOY_STARTED=true
log "Enable maintenance mode"
if [[ -f resources/views/errors/503.blade.php ]]; then
    "$PHP_BIN" artisan down --render="errors.503"
else
    printf 'Custom 503 view not present; using Laravel default maintenance response.\n'
    "$PHP_BIN" artisan down
fi
log "Drain and stop queue workers"
sudo -n /usr/bin/systemctl stop "${WORKER_SERVICES[@]}"
for service in "${WORKER_SERVICES[@]}"; do
    [[ "$(systemctl show "$service" --property=ActiveState --value)" == inactive ]] || \
        fail "Worker did not stop cleanly: $service"
    [[ "$(systemctl show "$service" --property=Result --value)" == success ]] || \
        fail "Worker stop failed or exceeded its graceful timeout: $service"
done

# Take the recovery point using the still-installed, working code and schema.
log "Create verified database backup"
"$PHP_BIN" artisan database:backup --prune

log "Update production branch"
# Deploy the reviewed, pinned commit even if the remote advances during approval.
git merge --ff-only "$REMOTE_COMMIT"
"$PHP_BIN" scripts/check-production-runtime.php
composer check-platform-reqs --lock --no-dev

log "Production dependencies"

composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --prefer-dist

log "Build frontend assets"
rm -f "$APP_DIR/public/hot"
npm ci --include=dev --no-audit --no-fund
npm run build
[[ -s public/build/manifest.json ]] || fail "Vite did not create public/build/manifest.json."
grep -q 'resources/js/concert-player.js' public/build/manifest.json || \
    fail "The Vite manifest does not contain the concert player entry point."
printf 'Frontend build manifest: verified\n'

log "Remove build-only Node.js dependencies"
npm prune --omit=dev --no-audit --no-fund
npm ls --omit=dev --depth=0

log "Clear old Laravel caches"
"$PHP_BIN" artisan optimize:clear

log "Validate production environment"
"$PHP_BIN" artisan production:validate

HEALTHCHECK_URL="$("$PHP_BIN" artisan production:healthcheck-url --no-ansi)"

[[ "$HEALTHCHECK_URL" == https://*/up ]] || \
    fail "Health check must use the production HTTPS /up endpoint: $HEALTHCHECK_URL"

log "Review database migration status"
"$PHP_BIN" artisan migrate:status

if [[ -n "$MIGRATION_CHANGES" ]]; then
    printf '\nThis deployment contains migration-file changes.\n'
    if confirm "Have you reviewed them and want to run pending migrations now?"; then
        "$PHP_BIN" artisan migrate --force
    else
        fail "Migration changes were not approved. Deployment stopped safely."
    fi
else
    printf '\nNo migration files changed in this deployment.\n'
    if confirm "Run pending migrations anyway?"; then
        "$PHP_BIN" artisan migrate --force
    else
        printf 'Skipping migrations.\n'
    fi
fi

# Laravel 13 supports a nonzero status when pending migrations remain. Do not
# reopen a release whose required schema was skipped or only partially applied.
"$PHP_BIN" artisan migrate:status --pending=1 --no-ansi || \
    fail "Pending migrations remain. Deployment cannot reopen the application."

log "Secure internal operational documents"
"$PHP_BIN" artisan operations:secure-documents
"$PHP_BIN" artisan operations:secure-documents --apply --force

log "Rebuild production caches"
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan event:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

log "Verify public storage link"
EXPECTED_STORAGE_TARGET="$APP_DIR/storage/app/public"

if [[ -L public/storage ]]; then
    ACTUAL_STORAGE_TARGET="$(readlink -f public/storage || true)"
    [[ "$ACTUAL_STORAGE_TARGET" == "$EXPECTED_STORAGE_TARGET" ]] || \
        fail "public/storage points to '$ACTUAL_STORAGE_TARGET', expected '$EXPECTED_STORAGE_TARGET'."
    printf 'Storage link already correct: public/storage -> %s\n' "$ACTUAL_STORAGE_TARGET"
elif [[ -e public/storage ]]; then
    fail "public/storage exists but is not a symbolic link. Inspect it manually."
else
    "$PHP_BIN" artisan storage:link
    printf 'Storage link created.\n'
fi

log "Reload PHP-FPM"
sudo -n /usr/bin/systemctl reload "$PHP_FPM_SERVICE"

log "Final checks before reopening"

if [[ -n "$(git status --porcelain)" ]]; then
    git status --short
    fail "Deployment changed tracked or untracked repository files."
fi

"$PHP_BIN" artisan about --only=environment
"$PHP_BIN" artisan production:check-dependencies

log "Return application to service"
"$PHP_BIN" artisan up

log "HTTP health check"
HEALTHCHECK_ATTEMPTS=5
HEALTHCHECK_DELAY_SECONDS=2
HEALTHCHECK_OK=false

for ((attempt=1; attempt<=HEALTHCHECK_ATTEMPTS; attempt++)); do
    HEALTHCHECK_RESPONSE="$(curl \
        --silent \
        --show-error \
        --proto '=https' \
        --max-redirs 0 \
        --header 'Accept: application/json' \
        --write-out $'\n%{http_code}' \
        --max-time 10 \
        "$HEALTHCHECK_URL" || true)"

    HTTP_STATUS="${HEALTHCHECK_RESPONSE##*$'\n'}"
    HTTP_BODY="${HEALTHCHECK_RESPONSE%$'\n'*}"

    printf 'Attempt %d/%d: HTTP %s\n' \
        "$attempt" "$HEALTHCHECK_ATTEMPTS" "${HTTP_STATUS:-000}"

    if [[ "$HTTP_STATUS" == "200" && "$HTTP_BODY" == '{"status":"up"}' ]]; then
        HEALTHCHECK_OK=true
        break
    fi

    sleep "$HEALTHCHECK_DELAY_SECONDS"
done

if [[ "$HEALTHCHECK_OK" != true ]]; then
    "$PHP_BIN" artisan down --render="errors.503"
    fail "Health check failed. The application was returned to maintenance mode."
fi

log "Start workers on the verified release"
sudo -n /usr/bin/systemctl start "${WORKER_SERVICES[@]}"
sleep 2
for service in "${WORKER_SERVICES[@]}"; do
    systemctl is-active --quiet "$service" || fail "Worker failed to start: $service"
done
DEPLOY_SUCCEEDED=true

END_EPOCH="$(date +%s)"
DURATION="$(format_duration $((END_EPOCH - START_EPOCH)))"
DEPLOYED_COMMIT="$(git rev-parse HEAD)"
LARAVEL_VERSION="$("$PHP_BIN" artisan --version | sed 's/^Laravel Framework //')"
PHP_VERSION="$("$PHP_BIN" -r 'echo PHP_VERSION;')"

log "Deployment successful"

cat <<EOF

────────────────────────────────────────────────────────
DancePro Deployment Successful
────────────────────────────────────────────────────────
Application:    DancePro
Laravel:        $LARAVEL_VERSION
PHP:            $PHP_VERSION
Branch:         $BRANCH
Commit:         $(git log -1 --oneline "$DEPLOYED_COMMIT")
Completed:      $(date -u +'%Y-%m-%d %H:%M:%S') UTC
Duration:       $DURATION
Rollback tag:   $ROLLBACK_TAG
Deployment log: $DEPLOY_LOG_FILE
Health check:   $HEALTHCHECK_URL
Working tree:   clean
────────────────────────────────────────────────────────
EOF

print_rollback_instructions

printf '\nRecommended manual smoke tests:\n'
printf '  - Sign in with an authorised account\n'
printf '  - Open the competition media page\n'
printf '  - Confirm the logo loads\n'
printf '  - Create and open a download link\n'
printf '  - Check recent logs: tail -50 storage/logs/laravel.log\n'
