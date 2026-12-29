#!/usr/bin/env bash
# Local checks only. No service changes, credential output or remediation.
set -uo pipefail
errors=0
check() {
    local label="$1"
    shift
    if "$@" >/dev/null 2>&1; then printf 'OK    %s\n' "$label"
    else printf 'FAIL  %s\n' "$label"; errors=$((errors + 1)); fi
}
case "${1:-}" in
    --help) echo 'Usage: dancepro-doctor.sh [--live]'; exit 0 ;;
    ''|--live) ;;
    *) echo 'Expected --live or no arguments' >&2; exit 2 ;;
esac
cd /var/www/dancepro-api || exit 1
[[ "$(id -un)" == dancepro-deploy ]] || { echo "Run as dancepro-deploy." >&2; exit 1; }
check 'Source ownership' test "$(stat -c %U:%G:%a .)" = dancepro-deploy:dancepro:2751
for dir in /var/www/dancepro-staging /var/log/dancepro-deploy; do
    check "$dir" test "$(stat -c %U:%G:%a "$dir")" = dancepro-deploy:dancepro-deploy:700
done
check 'Staging filesystem' test "$(stat -c %d public)" = "$(stat -c %d /var/www/dancepro-staging)"
check 'Deployment lock' test -w /var/lock/dancepro-deploy.lock
check 'Scheduler lock group' test "$(stat -c %G:%a /var/lock/dancepro-deploy.lock)" = dancepro:660
for dir in bootstrap/cache storage/framework storage/framework/views; do
    check "$dir writable" test -w "$dir"
done
check 'Production branch' test "$(git branch --show-current)" = management-hub-mobile-api
check "Composer 2" bash -c 'composer --version | grep -q "Composer version 2\."'
check 'Node >=24' node -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 24 ? 0 : 1)'
check 'npm >=10' test "$(npm --version | cut -d. -f1)" -ge 10
/usr/bin/php scripts/check-production-runtime.php || errors=$((errors + 1))
if [[ "${1:-}" == --live ]]; then
    for unit in nginx php-fpm dancepro-queue dancepro-programmes dancepro-guardduty-results dancepro-scheduler.timer; do
        check "$unit enabled" systemctl is-enabled --quiet "$unit"
        check "$unit active" systemctl is-active --quiet "$unit"
    done
    check 'PHP-FPM socket' test -S /run/php-fpm/dancepro.sock
    check 'Public storage' test "$(readlink -f public/storage)" = "$PWD/storage/app/public"
    check 'Maintenance cleared' test ! -e storage/framework/down
    check 'Frontend build' node scripts/validate-vite-build.mjs public/build
    check 'Runtime Artisan grant' sudo -n -l -u dancepro -- /usr/bin/php "$PWD/artisan" list --raw
fi
printf '%d failed check(s)\n' "$errors"
exit "$((errors != 0))"
