#!/usr/bin/env bash
# Run only from a reviewed, administrator-controlled copy on a dedicated V3 host.
set -Eeuo pipefail
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
umask 022
fail() { echo "ERROR: $*" >&2; exit 1; }
usage() { echo 'Usage: dancepro-bootstrap.sh prepare | check-host <host> | configure <host>'; }
case "${1:-}" in
    --help) usage; exit 0 ;;
    prepare) [[ $# == 1 ]] || fail 'prepare takes no arguments' ;;
    configure|check-host)
        [[ $# == 2 ]] || fail 'Supply the V3 DNS name or public IPv4 address.'
        python3 -I - "$2" <<'PYTHON' || fail 'Invalid V3 DNS name or public IPv4 address.'
import ipaddress
import re
import sys

host = sys.argv[1]
try:
    address = ipaddress.IPv4Address(host)
except ValueError:
    labels = host.split('.')
    valid = (len(host) <= 253 and len(labels) >= 2 and labels[-1] != 'invalid'
             and re.fullmatch('[a-z]{2,63}', labels[-1])
             and all(re.fullmatch('[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?', label) for label in labels))
else:
    valid = str(address) == host and address.is_global and not address.is_multicast
sys.exit(0 if valid else 1)
PYTHON
        if [[ "$1" == check-host ]]; then exit 0; fi
        ;;
    *) usage >&2; exit 1 ;;
esac
[[ $EUID == 0 ]] || fail 'Run as administrator.'
source /etc/os-release
[[ "$ID" == amzn && "$VERSION_ID" == 2023 && "$(uname -m)" == x86_64 ]] || fail 'Requires Amazon Linux 2023 x86_64.'
cd "$(dirname "$(realpath "$0")")/../deploy/production"
for unit in nginx php-fpm dancepro-queue dancepro-programmes dancepro-guardduty-results dancepro-scheduler.timer dancepro-scheduler.service; do
    if systemctl is-active --quiet "$unit"; then fail "First installation only. $unit is active."; fi
done

if [[ "$1" == prepare ]]; then
    dnf install -y git nginx unzip php8.5-{cli,common,fpm,mysqlnd,pdo,mbstring,xml,gd,intl,zip,bcmath,process,sodium} \
        composer nodejs24 nodejs24-npm python3 poppler-utils logrotate
    id dancepro >/dev/null 2>&1 || useradd -m -U -s /sbin/nologin dancepro
    id dancepro-deploy >/dev/null 2>&1 || useradd -m -U -s /bin/bash dancepro-deploy
    usermod -aG dancepro dancepro-deploy
fi
for user in dancepro dancepro-deploy nginx; do
    [[ "$(id -u "$user")" -gt 0 && "$(id -gn "$user")" == "$user" ]] || fail "Review account $user"
done
[[ " $(id -nG nginx) " != *' dancepro '* ]] || fail 'Nginx must stay outside the private group.'
directory() {
    if [[ ! -e "$1" && ! -L "$1" ]]; then install -d -o dancepro-deploy -g "$2" -m "$3" "$1"; fi
    [[ -d "$1" && "$(realpath "$1")" == "$1" && "$(stat -c %U:%G:%a "$1")" == "dancepro-deploy:$2:$3" ]] || fail "Review $1"
}
directory /var/www/dancepro-api dancepro 2751
directory /var/www/dancepro-staging dancepro-deploy 700
directory /var/log/dancepro-deploy dancepro-deploy 700
[[ "$(realpath /var/lock)" == /run/lock ]] || fail 'Unexpected lock directory.'
install -m 0644 dancepro-tmpfiles.conf /etc/tmpfiles.d/dancepro.conf
systemd-tmpfiles --create /etc/tmpfiles.d/dancepro.conf
if [[ "$1" == prepare ]]; then
    echo 'Base packages and identities prepared. OCR requires separate verification.'
    exit 0
fi

[[ -f /etc/ssl/dancepro/fullchain.pem && -f /etc/ssl/dancepro/privkey.pem ]] || fail 'Provision the V3 TLS certificate first.'
if [[ "$2" =~ ^[0-9.]+$ ]]; then
    openssl verify -verify_ip "$2" -untrusted /etc/ssl/dancepro/fullchain.pem /etc/ssl/dancepro/fullchain.pem \
        || fail 'Install a trusted certificate covering the V3 IPv4 address before configuration.'
fi
[[ ! -e /etc/cron.d/dancepro && ! -e /etc/cron.d/dancepro-scheduler ]] || fail 'Review existing scheduler before installing the timer.'
visudo -cf dancepro.sudoers
systemd-analyze verify systemd/dancepro-*
# Keep the package pool for recovery outside the FPM *.conf include.
if [[ -f /etc/php-fpm.d/www.conf ]]; then
    [[ ! -e /etc/php-fpm.d/www.conf.pre-dancepro ]] || fail 'Review the existing pool backup.'
    mv /etc/php-fpm.d/www.conf /etc/php-fpm.d/www.conf.pre-dancepro
fi
install -m 0644 dancepro-fpm.conf /etc/php-fpm.d/dancepro.conf
install -m 0644 99-dancepro.ini /etc/php.d/
sed "s/example\.invalid/$2/g" nginx.conf > /etc/nginx/conf.d/dancepro.conf
php-fpm -t
nginx -t
install -m 0644 dancepro.logrotate /etc/logrotate.d/dancepro
install -m 0644 systemd/dancepro-* /etc/systemd/system/
install -m 0440 dancepro.sudoers /etc/sudoers.d/dancepro
systemctl daemon-reload
echo 'Configuration installed. No services started or enabled.'
