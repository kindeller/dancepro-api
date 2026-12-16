# EC2 production runtime

> **Historical Ubuntu reference.** Use the [Amazon Linux 2023 runbook](Amazon-Linux-2023.md) for V3.
> The shared templates now target Amazon Linux. Do not apply these earlier installation commands to the V3 instance.

Repository preparation, updated 31 October 2026; live host verification pending.
These are installation and operation instructions for a **new Ubuntu 24.04 LTS x86_64 host**, with systemd,
Nginx, PHP 8.5 FPM, runtime user `dancepro`, deployment user `dancepro-deploy`, and checkout
`/var/www/dancepro-api`. RDS MySQL 8.4 is the database target matching the local
MySQL 8.4 service. AWS resources, network rules, TLS certificates, object-storage
cutover and provider connections are separate deployment work. None were
provisioned by this review. Amazon Linux needs a separate package translation;
do not run these apt commands there.

## Requirements verified from source

| Dependency | Required version / capability | Repository evidence |
| --- | --- | --- |
| PHP | **>= 8.4.1**, use patched **8.5.x** for CLI and FPM | `composer.lock`: 17 production Symfony 8.1 packages require `>=8.4.1`, including console, http-kernel and process. Root `composer.json` still says `^8.3`; it is insufficient for this lock. Sail is PHP 8.5.11. |
| Composer | **2.2+ runtime API**, use current stable Composer 2 | Locked `laravel/framework` and `laravel/prompts` require `composer-runtime-api ^2.2`; lock `plugin-api-version: 2.9.0` describes the generating Composer API, not a Composer 2.9 minimum. Local verified version is 2.10.3. |
| Node / npm | `^20.19.0 || >=22.12.0`; npm >=10; baseline **Node 24 LTS** | `package.json`, locked Vite 8.1.3 and laravel-vite-plugin 3.1.0. Local Node 24.21.0/npm 12.2.0. Node is needed to build assets during deployment, with no persistent Node service. |
| Python | Python 3; Ubuntu 24.04 Python 3.12 is suitable | `app/Features/Programmes/Extraction/extract.py` imports standard-library modules only; no pip packages or virtual environment required. |
| Poppler | `pdfinfo`, `pdftotext`, `pdftoppm` | Programme extraction checks pages, reads bounding boxes, renders scanned pages. |
| Tesseract | `tesseract`, English `eng` trained data | Extraction uses `-l eng --psm 3`, TSV output and `OMP_THREAD_LIMIT=1`. |
| FFmpeg (optional) | `ffmpeg` and `ffprobe`, H.264 decoder | `AdvertisingVideo` probes/decodes MP4, limited to 100 MiB/120 seconds/1080p60. Checks run only when both tools are found; otherwise upload request type/size validation remains and the configured slide duration is used. No server video transcode daemon is present. |
| ClamAV | daemon with TCP INSTREAM and current signatures | `UploadMalwareScanner` connects to port 3310. Installing only `clamscan` is insufficient. |
| MySQL client | Oracle MySQL 8.4 client and `mysqldump` for the 8.4 target | PDO MySQL handles requests; `DatabaseBackup` separately calls a dump binary against configured host/port. Verify the actual RDS engine before choosing another client series. |
| Image/PDF processing | GD JPEG/PNG/WebP/FreeType, EXIF, ZIP, dompdf | GD thumbnails/watermarks/QR, EXIF orientation, `ZipArchive` exports; invoice PDFs use locked dompdf plus bundled DejaVu fonts. Imagick, Ghostscript and ImageMagick are not required by application code. |

PHP extension union from **production** lock requirements:
`ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`,
`mbstring`, `openssl`, `pcre`, `session`, `simplexml`, `tokenizer`, `xmlwriter`.
Application requirements add `PDO`, `pdo_mysql`, `gd`, `exif`, `zip`, `zlib`,
`pcntl` and `posix` for CLI worker signals/timeouts. FPM uses OPcache. Many are
built into PHP/common or bundled by XML/MySQL packages. `intl` is included for
Unicode support. `bcmath`, `soap`, PostgreSQL, MongoDB, LDAP, IMAP, Swoole,
Memcached, Xdebug and PCOV from the Sail image are not required for this baseline.
Redis and its PHP extension are needed only if switching cache/session/queue to
Redis; the baseline uses database stores on RDS.

Docker/Sail's development image and supervisor are useful dependency evidence,
but run `artisan serve` and only the programmes worker. They do not supply the
production web server, general worker or minute scheduler. Client reference
projects under `apps/` have no role in this server runtime.

Composer API semantics are described in [Composer platform dependencies](https://getcomposer.org/doc/articles/composer-platform-dependencies.md).
Node 24 is an LTS release on the [official Node release table](https://nodejs.org/en/about/previous-releases).

## Install host packages

Run this section as a host administrator **on the new host**, not in the local
Sail container. Production PHP commands below run directly on the production
host; local PHP/Composer/testing commands continue through Sail.

```bash
sudo apt-get update
sudo apt-get install -y software-properties-common ca-certificates curl gnupg \
    git unzip zip nginx cron logrotate util-linux python3 poppler-utils \
    tesseract-ocr tesseract-ocr-eng clamav clamav-daemon clamav-freshclam
sudo add-apt-repository -y ppa:ondrej/php
sudo apt-get update
sudo apt-get install -y php8.5-cli php8.5-fpm php8.5-common php8.5-mysql \
    php8.5-gd php8.5-curl php8.5-mbstring php8.5-xml php8.5-zip php8.5-intl
sudo update-alternatives --set php /usr/bin/php8.5
```

The PHP PPA is the same source used in `docker/programmes/Dockerfile`. Review
package provenance and retain the installed versions in the deployment record.
PHP 8.5 includes OPcache; do not assume a separate `php8.5-opcache` package is
necessary. GD packages pull their runtime libgd, JPEG, PNG, WebP and FreeType
libraries. Compilers, `php-dev` and image `-dev` libraries are unnecessary when
using these binary packages. CA certificates support HTTPS/S3/mail connections.

FFmpeg is optional for detailed advertising-upload checks. Install it with
`sudo apt-get install -y ffmpeg` if those checks are wanted; the runtime preflight
does not require FFmpeg/FFprobe. If installed tools fail or reject a clip, the
upload still fails validation rather than bypassing the checks.

Install Composer with its verified installer (commands following the
[official installation procedure](https://getcomposer.org/download/)):

```bash
cd /tmp
curl -fsSLo composer-setup.php https://getcomposer.org/installer
composer_installer_expected="$(curl -fsSL https://composer.github.io/installer.sig)"
composer_installer_actual="$(php8.5 -r "echo hash_file('sha384', 'composer-setup.php');")"
[ "$composer_installer_actual" = "$composer_installer_expected" ] || exit 1
sudo php8.5 composer-setup.php --2 --install-dir=/usr/local/bin --filename=composer
rm composer-setup.php
composer --version
```

Install Node 24 using the signed NodeSource repository, as in the Sail image
and [NodeSource instructions](https://github.com/nodesource/distributions):

```bash
sudo install -d -m 0755 /etc/apt/keyrings
curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key \
    | sudo gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg
printf '%s\n' 'deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_24.x nodistro main' \
    | sudo tee /etc/apt/sources.list.d/nodesource.list
sudo apt-get update
sudo apt-get install -y nodejs
node --version
npm --version
```

Use the bundled npm >=10; no global yarn, pnpm, bun or Playwright/browser install
is needed. Build uses `npm ci --include=dev`, `npm run build`, then
full build validation in private staging. The updater publishes only complete
assets; Node dependencies remain in staging for operator cleanup.
If builds later move off-host, deploy the matching `public/build` artifact and
change/test the deploy script before removing Node/npm from the host.

The MySQL CLI/dump client is **optional with RDS-managed backups**; PDO MySQL
and the RDS CA remain required. For optional logical backup/restore tooling on
MySQL 8.4, download the current Ubuntu-compatible `mysql-apt-config` package
from [Oracle's repository page](https://dev.mysql.com/downloads/repo/apt/), verify
its published checksum, and install the exact downloaded filename. Select the
**8.4 LTS** series in its configuration dialogue, then install only the client:

```bash
sudo dpkg -i /tmp/mysql-apt-config_VERSION_all.deb
sudo apt-get update
sudo apt-get install -y mysql-community-client
mysql --version
mysqldump --version
```

Replace `VERSION` with the verified package version; it is intentionally not a
stale pinned download URL. This follows the [Oracle APT guide](https://dev.mysql.com/doc/mysql-apt-repo-quick-guide/en/).
No MySQL server is required on EC2. Ubuntu's default client may be 8.0; check the
actual installed version instead of assuming `mysql-client` is 8.4. Do not use
a MariaDB dump binary with the provided MySQL-specific RDS wrapper.

Download the public RDS trust bundle and install the dump wrapper:

```bash
curl -fsSLo /tmp/rds-global-bundle.pem https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem
sudo install -m 0644 /tmp/rds-global-bundle.pem /etc/ssl/certs/rds-global-bundle.pem
sudo install -m 0755 /var/www/dancepro-api/deploy/production/mysqldump-rds /usr/local/bin/dancepro-mysqldump-rds
```

Set `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/rds-global-bundle.pem` for PDO and
`DATABASE_BACKUP_DUMP_BINARY=/usr/local/bin/dancepro-mysqldump-rds` for backups.
The wrapper uses `--ssl-mode=VERIFY_IDENTITY` and `--set-gtid-purged=OFF`; it
retains the application's streaming/single-transaction/routines/triggers/events
flags. Use the actual RDS endpoint hostname, not an IP or unmatched alias.
[Amazon's MySQL TLS instructions](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_ConnectToInstanceSSL.CLI.html)
describe identity verification. Rehearse dump/restore with the actual engine and
backup account privileges, including routines/events; RDS automated recovery
remains a separate requirement. This wrapper does not configure RDS.

## Application user, permissions and scratch storage

The supplied newer live deployment script is the operational baseline. Its
separate deployment/runtime identities and scoped permission repair supersede
this guide's earlier same-user setup. See
[deployment permissions](Deployment-Permissions.md) for scope, ownership checks,
exact sudo privileges, private-file protections and configurable host values.

For a **new empty Ubuntu host**, an administrator creates the two accounts and
runtime group. Keep Nginx's `www-data` identity outside the `dancepro` group.
Run each provision step only for a fresh path/account; inspect existing ownership
before changing an installed server.

```bash
sudo adduser --disabled-password --gecos '' dancepro
sudo adduser --disabled-password --gecos '' dancepro-deploy
sudo usermod -aG dancepro dancepro-deploy
sudo install -d -o dancepro-deploy -g dancepro -m 2751 /var/www/dancepro-api
sudo install -d -o dancepro-deploy -g dancepro-deploy -m 0700 \
    /var/www/dancepro-staging /var/log/dancepro-deploy
# Populate the reviewed management-hub-mobile-api checkout as dancepro-deploy,
# with umask 027. Start a new deployment login so group membership takes effect.
cd /var/www/dancepro-api
sudo install -d -o dancepro -g dancepro -m 0751 storage storage/app
sudo install -d -o dancepro -g dancepro -m 2770 bootstrap/cache \
    storage/framework storage/framework/cache storage/framework/cache/data \
    storage/framework/views storage/framework/sessions storage/framework/media-processing \
    storage/framework/pdf-processing storage/framework/uploads storage/framework/tmp \
    storage/logs storage/fonts
sudo install -d -o dancepro -g dancepro -m 0700 storage/app/private \
    storage/app/private/keys storage/app/private/programme-extraction
sudo install -d -o dancepro -g dancepro -m 0755 storage/app/public
sudo touch /var/lock/dancepro-deploy.lock
sudo chown dancepro-deploy:dancepro /var/lock/dancepro-deploy.lock
sudo chmod 0660 /var/lock/dancepro-deploy.lock
# Provision .env separately as dancepro:dancepro, mode 0600.
```

Source is deployment-owned and runtime-readable; runtime must not write it.
`public` assets are readable by Nginx, while storage/private, `.env`, keys and
Git metadata retain separately provisioned access. No recursive normalization of
storage, keys, credentials or `.git` is part of deployment. The application root
is `2751`: runtime group can traverse/read; Nginx can traverse to public content.

| Local writable directory | Purpose / durability |
| --- | --- |
| `bootstrap/cache` | Regenerated config/routes/events/package manifests. |
| `storage/framework/cache/data`, `views` | Framework fallback cache and compiled Blade templates. Shared application cache is the database. |
| `storage/framework/down`, `maintenance.php`, `scheduler.lock`; `/var/lock/dancepro-deploy.lock` | Maintenance state and deploy/scheduler coordination. Never unlink the lock files while a process is using them. |
| `storage/logs`; `/var/log/dancepro-deploy` (deployment user only) | Laravel, PHP, scheduler and deployment logs; ship externally for retained history. |
| `storage/framework/sessions` | Required only for file sessions. Production validation requires a shared session store; baseline `SESSION_DRIVER=database`. |
| `storage/framework/media-processing` | UUID GD/ZIP/remote-backup workspaces. Finished derivatives, ZIPs and backups publish to configured S3 disks. |
| `storage/app/private/programme-extraction` | Temporary downloaded programme PDF; removed in `finally`. Retained original lives on the configured operations disk. |
| `storage/framework/uploads`, `storage/framework/tmp`, system `/tmp` | FPM upload buffers, PHP `tmpfile`, Python/Poppler OCR page files. CLI/Python use system `/tmp` unless explicitly overridden. |
| `storage/framework/pdf-processing`, `storage/fonts` | dompdf temporary files and generated font cache. Both invoice services use shared `PdfOptions`; bundled fonts under vendor are read-only. |
| A chosen private contact import/export path | Operator ZIP staging; export copies must be transferred off-host if retained for recovery. |

Normal processing removes its temporary copies. A hard kill/reboot can leave
scratch files; inspect abandoned workspaces with workers stopped before any
local cleanup. Size and monitor free space/inodes for the largest simultaneous
ZIP and staged release builds. Optional logical backups additionally need raw SQL/gzip space. Memory must cover FPM concurrency,
GD-decoded images, ClamAV's signature database and programme Python's 768 MiB
address-space cap, in addition to its PHP worker. Tune FPM's initial four children
against measured peak RSS; worker `--memory` is a recycle threshold, not an OS
limit on child processes.

**Durable user/application data must live outside this filesystem.** Use RDS
for records, queues, sessions and shared locks; configured S3 disks for originals,
derivatives, artwork, publicity, attachments, retained PDFs, logos and archives,
and optional S3 logical-backup gzip/manifests; RDS owns the selected database recovery. Database rows recording old local disks/files
need a verified cutover before instance replacement; changing environment values
does not migrate them. Follow [Durable storage](Durable-Storage.md). Provision
runtime configuration and signing files through the separate recovery process;
do not rely on an old instance to recover them.

## Configure FPM, web server and malware scanning

From the populated checkout, as an administrator:

```bash
sudo install -m 0644 deploy/production/99-dancepro.ini /etc/php/8.5/cli/conf.d/99-dancepro.ini
sudo install -m 0644 deploy/production/99-dancepro.ini /etc/php/8.5/fpm/conf.d/99-dancepro.ini
sudo install -m 0644 deploy/production/dancepro-fpm.conf /etc/php/8.5/fpm/pool.d/dancepro.conf
# Disable the unused default www pool on a dedicated host after reviewing it.
sudo /usr/sbin/php-fpm8.5 --test
sudo install -m 0644 deploy/production/nginx.conf /etc/nginx/sites-available/dancepro
# Edit server_name/certificate paths to the real approved HTTPS configuration.
sudo ln -s /etc/nginx/sites-available/dancepro /etc/nginx/sites-enabled/dancepro
sudo nginx -t
sudo systemctl enable --now php8.5-fpm nginx cron
```

Nginx serves only `public`, sends only `/index.php` to the dedicated pool, and
blocks other PHP and hidden files. Certificate paths are placeholders until
provisioned. If HTTPS terminates at a proxy instead, adapt listener/proxy trust
and rehearse secure cookies/redirects; the example assumes host-terminated TLS.
The 200 MiB PHP upload/220 MiB request allowance supports the title-card ZIP
request's 200 MiB limit and 100 MiB operational/advertising uploads. Larger
media transfer paths use presigned S3 requests. Review aggregate multipart limits
when changing batch sizes; the much larger Sail upload limits are development
settings. FPM still limits each request to 180 seconds; large archives are queued.

Edit `/etc/clamav/clamd.conf`, retaining Ubuntu's other package defaults:

```text
TCPAddr 127.0.0.1
TCPSocket 3310
StreamMaxLength 110M
MaxFileSize 110M
MaxScanSize 220M
AlertExceedsMax true
```

The block above is a 100 MiB scanner profile. Studio direct uploads now accept
2 GiB independently of PHP limits; use the [direct-upload guide](V3-S3-Uploads.md)
and [larger scanner profile](../../deploy/production/clamd-upload.conf.example)
if enabling them. Set `UPLOAD_MALWARE_SCAN_MAX_BYTES` to the actual daemon ceiling
and enable `AlertExceedsMax yes`. Limit-exceeded files remain blocked; raising
limits requires capacity/load testing, including scanner scratch. The exact
2 GiB upload boundary cannot be fully scanned by this ClamAV path. Keep the port private; the application streams bytes via
INSTREAM and does not need filesystem access as the `clamav` user. Initialise
signatures and enable both services:

```bash
sudo systemctl stop clamav-freshclam
sudo freshclam
sudo systemctl enable --now clamav-freshclam clamav-daemon
sudo systemctl restart clamav-daemon
sudo install -m 0644 deploy/production/dancepro.logrotate /etc/logrotate.d/dancepro
```

Configure `UPLOAD_MALWARE_SCAN_ENABLED=true`, host `127.0.0.1`, port `3310` and a
measured timeout (start with 60 seconds for 100 MiB streams). Verify clean and
EICAR upload behavior plus oversize rejection through the actual application.
The dependency command checks daemon availability, not scan coverage/signature
freshness. See [ClamAV configuration](https://docs.clamav.net/manual/Usage/Configuration.html).

## Queues and scheduler

Laravel's persistent **database queue is appropriate** for the implemented mail,
push, receipt, archive and programme jobs. RDS stores `jobs`/`failed_jobs`; no
Horizon or SQS service is required. Queue delivery is at least once: monitor
failures and review a job before retrying side effects. The programmes connection
is explicitly selected by `QueueProgrammeExtraction`, regardless of the default
connection. It shares the database/jobs table but consumes a separate queue.

Exact commands in the supplied units:

```bash
/usr/bin/php8.5 artisan queue:work --queue=default --sleep=3 --tries=3 --timeout=900 --memory=512 --max-time=3600
/usr/bin/php8.5 artisan queue:work programmes --queue=programmes --sleep=2 --tries=1 --timeout=180 --memory=256 --max-time=3600
```

The general command uses `QUEUE_CONNECTION=database`; `DB_QUEUE=default` is
required. `DB_QUEUE_RETRY_AFTER=960` exceeds the archive job's 900-second timeout.
Its job-specific one attempt overrides worker `--tries=3`. Programme extraction
has one attempt/180-second timeout and connection `retry_after=210`. The wrapper
Python process times out at 150 seconds. `pcntl` must be active in CLI PHP.
Retries/reservations must exceed job timeouts before adding workers or changing
connections. Redis needs `REDIS_QUEUE_RETRY_AFTER=960`; SQS visibility would need
separate configuration/review, which is outside this baseline.

```bash
sudo install -m 0644 deploy/production/systemd/dancepro-queue.service /etc/systemd/system/
sudo install -m 0644 deploy/production/systemd/dancepro-programmes.service /etc/systemd/system/
sudo visudo -cf deploy/production/dancepro.sudoers
sudo install -m 0440 deploy/production/dancepro.sudoers /etc/sudoers.d/dancepro
sudo systemctl daemon-reload
sudo install -d -m 0755 /etc/systemd/journald.conf.d
sudo install -m 0644 deploy/production/dancepro-journald.conf /etc/systemd/journald.conf.d/dancepro.conf
sudo systemctl restart systemd-journald
# Enable now; start only after the first deployment passes validation/health.
sudo systemctl enable dancepro-queue.service dancepro-programmes.service
sudo install -m 0644 deploy/production/dancepro-scheduler.cron /etc/cron.d/dancepro-scheduler
```

The journal drop-in persists service logs across reboot with a 256 MiB/14-day
limit. Export logs elsewhere for retained history. Both services start at boot, restart after failure and hourly recycling, run as
`dancepro:dancepro`, and log to the journal. `KillMode=mixed` sends SIGTERM to
PHP first, allowing the current job/subprocess to finish. When PHP exits,
systemd kills any remaining orphan processes; it also kills the full group if
the 960/210-second stop deadline expires. Deployment refuses activation when
stop reports timeout/failure. Units refuse to start while the file maintenance
marker exists, including after reboot of an interrupted deployment. Use
`APP_MAINTENANCE_DRIVER=file`. See [systemd's kill semantics](https://github.com/systemd/systemd/blob/main/man/systemd.kill.xml).

Cron runs `schedule:run` **every minute**, holding a shared deployment lock and a
separate nonblocking scheduler lock until children finish. A deploy takes the
exclusive lock noninteractively and refuses an in-flight scheduler/deployment;
retry after it finishes. It then excludes new runs. Do not
install another unguarded cron or `schedule:work` process. `routes/console.php`
schedules minute reminders/release notices, five-minute tracker automation,
15-minute reconciliation, archive/idempotency pruning, daily digests and the
02:00 logical backup only when the application backup provider is enabled.
`CACHE_STORE=database` supplies the existing
`withoutOverlapping`/`onOneServer` atomic locks. None opt into maintenance-mode
execution. A failed deployment keeps these tasks suppressed. Use
`php8.5 artisan schedule:list` to see actual due times in `APP_TIMEZONE`.

## Required runtime environment

Provision the complete approved `.env` using
[`.env.production.example`](../../.env.production.example) and the
[production environment inventory](Production-Environment.md), including its
external-value checklist and current feature limitations. `.env.example` is for
local development. The real environment stays outside Git. The following is a
runtime subset, not a replacement for the complete production template:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_REAL_HOST
APP_TIMEZONE=Australia/Perth
APP_MAINTENANCE_DRIVER=file
DEPLOY_HEALTHCHECK_URL=https://YOUR_REAL_HOST/up
DB_CONNECTION=mysql
DB_HOST=YOUR_RDS_ENDPOINT
DB_PORT=3306
DB_DATABASE=YOUR_DATABASE
MYSQL_ATTR_SSL_CA=/etc/ssl/certs/rds-global-bundle.pem
QUEUE_CONNECTION=database
DB_QUEUE=default
DB_QUEUE_RETRY_AFTER=960
QUEUE_FAILED_DRIVER=database-uuids
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
LOG_CHANNEL=daily
LOG_LEVEL=info
LOG_DAILY_DAYS=14
UPLOAD_MALWARE_SCAN_ENABLED=true
UPLOAD_MALWARE_SCAN_HOST=127.0.0.1
UPLOAD_MALWARE_SCAN_PORT=3310
UPLOAD_MALWARE_SCAN_TIMEOUT_SECONDS=60
DURABLE_STORAGE_DISK=s3
OPERATIONS_FILESYSTEM_DISK=s3
PUBLIC_UPLOAD_DISK=s3_public_uploads
DATABASE_BACKUP_PROVIDER=rds
DATABASE_BACKUP_ENABLED=false
TWO_FACTOR_ENABLED=true
TWO_FACTOR_ENFORCED=true
SANCTUM_EXPIRATION=10080
MOBILE_TOKEN_EXPIRATION=10080
```

Also required: the provisioned application key and database account; real
`MAIL_MAILER`/transport/sender settings; Google Maps server configuration;
`MOBILE_PUSH_GATEWAY_URL`, its configured authentication, `MOBILE_SUPPORT_URL`
and `MOBILE_PRIVACY_URL`; all S3 regions/buckets/CDN URLs and CloudFront
signer/cookie settings listed in [Deployment](Deployment.md). Follow the existing
controlled key/provider provisioning process. Instance-role access can supply
S3 authentication without embedded static AWS keys. None of these providers is
created by these files. Per-duty disk overrides, backup prefixes and old recorded
local disks must be reviewed under [Durable storage](Durable-Storage.md).

Do not set `DB_QUEUE_CONNECTION` unless a deliberate separate Laravel database
connection exists; otherwise the programmes/default workers use the main RDS
connection. Use a unique `CACHE_PREFIX` if sharing cache tables with another app.
Changing `.env` requires the same coordinated cache/FPM/worker lifecycle as code.

## First deployment and subsequent updates

The updater expects an already bootstrapped clean `management-hub-mobile-api`
checkout; it does not install an empty machine. As `dancepro-deploy`, initialise a new installation while
workers remain stopped and Nginx is not serving public traffic:

```bash
cd /var/www/dancepro-api
set -Eeuo pipefail
umask 027
exec 9>/var/lock/dancepro-deploy.lock
flock --exclusive 9
php8.5 scripts/check-production-runtime.php
composer check-platform-reqs --lock --no-dev
composer install --no-dev --no-scripts --prefer-dist --optimize-autoloader --no-interaction
# Load ONLY the reviewed permission function for this first-install boundary.
# This does not execute the updater or require an already migrated database.
APP_DIR="$PWD" APP_GROUP=dancepro PHP_BIN=/usr/bin/php8.5
RUN_DIR="$(mktemp -d /tmp/dancepro-install-permissions.XXXXXX)"
source <(python3 - <<'PYCODE'
from pathlib import Path
source = Path('scripts/dancepro-deploy.sh').read_text()
print(source[source.index('permissions() {'):source.index('\nhttp_once() {')])
PYCODE
)
permissions code
permissions generated
rm -f "$RUN_DIR/tracked"
rmdir "$RUN_DIR"
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan package:discover
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan down
rm -f public/hot
npm ci --include=dev --no-audit --no-fund
npm run build
node scripts/validate-vite-build.mjs public/build
find public/build -type d -exec chmod 0755 {} +
find public/build -type f -exec chmod 0644 {} +
chgrp -R dancepro public/build
npm prune --omit=dev --no-audit --no-fund
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan config:clear
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan production:validate
# On an empty database, review and run schema creation. On an existing database,
# first take and verify its recovery backup using the approved working release.
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan migrate --force
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan optimize:clear
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan config:cache
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan event:cache
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan route:cache
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan view:cache
ln -s /var/www/dancepro-api/storage/app/public public/storage
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan production:check-dependencies
sudo -n /usr/bin/systemctl reload php8.5-fpm.service
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan up
curl --fail --silent --show-error --noproxy '*' \
    --resolve YOUR_REAL_HOST:443:127.0.0.1 --header 'Accept: application/json' \
    https://YOUR_REAL_HOST/up
# Require HTTP 200 and exactly {"status":"up"} before starting processing.
sudo -n /usr/bin/systemctl start dancepro-queue.service dancepro-programmes.service
systemctl is-active --quiet dancepro-queue.service dancepro-programmes.service
exec 9>&-
```

The first-install sequence clears only config before migration because database
cache tables do not yet exist; full `optimize:clear` follows schema creation.
On any failure, keep/re-enter maintenance mode and leave workers stopped. An
empty database cannot pass the normal updater's `migrate:status` preflight; do
not bypass that protection for an established production database. Verify RDS
automated recovery and rehearse an isolated restore before opening traffic.

Install an invocation symlink once, pointing at the **tracked** script:

```bash
sudo ln -s /var/www/dancepro-api/scripts/dancepro-deploy.sh /usr/local/bin/dancepro-deploy
```

For updates, use the exact branch SHA with `dancepro-deploy --dry-run SHA`,
then `dancepro-deploy SHA`. Automated SSM calls use `--non-interactive SHA`,
which is accepted for compatibility. As in the supplied updater, the explicit
commit argument authorises migration execution without terminal prompts in both forms. See
[branch deployment](Branch-Deployment.md) for the complete sequence and setup.
No database backup, S3 pruning or operational-document cutover is run by deployment.

Maintenance suppresses new Laravel work; already-running jobs finish **before**
activation. `queue:restart` alone is insufficient for an in-place update: old
jobs could continue through migrations and supervisors could immediately spawn
workers on changing code. Controlled stop/start supplies the safe boundary.
The lock is local to this single-host deployment. Multiple app hosts require a
coordinated release protocol. For long-lived HTTP requests, drain ingress and
wait for active FPM requests before activation; maintenance does not terminate
requests already admitted. This configuration does not establish load-balancer
draining or atomic release directories.

For an ordinary worker recycle with stable code/schema, use
`php8.5 artisan queue:restart`; the database cache carries that signal and
systemd restarts exited workers. **Do not use that as the deployment procedure.**
For manual code/config changes, follow the full exclusive-lock/maintenance/stop
sequence above. Failed deployments remain in maintenance with workers stopped,
including failures after `up`/partial worker startup. The EXIT trap requests both
again, with a bootstrap-independent maintenance fallback if Artisan fails, and
reports if either operation itself fails.

## Recovery

Read the deployment log and decide whether to fix forward or restore compatible
code. Do not automatically roll back migrations or overwrite production records.
A rollback tag covers code only. While running as `dancepro-deploy`, hold an exclusive
lock in the recovery shell:

```bash
cd /var/www/dancepro-api
exec 9>/var/lock/dancepro-deploy.lock
flock --exclusive 9
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan down
sudo -n /usr/bin/systemctl stop dancepro-queue.service dancepro-programmes.service
```

Inspect both service states/results and schema compatibility before activating
any recovery release. Use the approved Git process to activate the chosen commit,
reconcile Composer **and frontend build** (previous assets are retained in the
logged private staging directory), review any required schema work,
clear/rebuild caches, validate, reload FPM and run dependency checks. Then `up`,
require HTTPS health, start/check both workers, and close descriptor 9
(`exec 9>&-`) to restore scheduling. Never delete the lock file to unlock it.
If broken code cannot execute `artisan down`, an administrator must keep ingress
closed and processing stopped until runtime/maintenance can be recovered.

## Health checks and logs

```bash
php8.5 scripts/check-production-runtime.php
composer check-platform-reqs --no-dev
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan production:validate
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan production:check-dependencies
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan migrate:status
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan schedule:list
sudo -n -u dancepro -- /usr/bin/php8.5 /var/www/dancepro-api/artisan queue:failed
systemctl is-active php8.5-fpm nginx cron clamav-daemon clamav-freshclam \
    dancepro-queue dancepro-programmes
journalctl -u dancepro-queue -u dancepro-programmes --since '15 minutes ago'
```

Use an administrator for journal access if the application account has no journal
reading rights. Workers print to their service journals; job exceptions also
use Laravel's `storage/logs/laravel-YYYY-MM-DD.log` with daily rotation. Scheduler
output is `storage/logs/scheduler.log`, PHP pool errors `storage/logs/php-fpm.log`,
deployments `/var/log/dancepro-deploy/deploy-*.log`, web logs
`/var/log/nginx/dancepro-{access,error}.log`. ClamAV writes its package logs under
`/var/log/clamav`; PHP master/service and cron errors appear in the journal.
The included logrotate policy rotates scheduler/PHP logs; Laravel handles daily
logs. Retain/export deploy logs under the operational log-retention policy.

`production:check-dependencies` checks DB/cache, storage access, signing, mail
transport construction, queue table access and scanner availability. S3 checks
are read-only and do not prove write permissions; constructing mail transport
does not prove delivery. HTTPS `/up` proves the configured HTTP dependency path,
not worker/scheduler execution. Monitor queue age/depth and failed jobs, actual
minute task completion, disk/memory pressure, signatures and outbound delivery.
Rehearse a real programme (text and scanned PDF), advertising video, queued ZIP,
email/push, backup/restore and reboot before launch. Local doubles do not prove
systemd signal handling or EC2/RDS integration.

## Repository verification record

For the 31 October branch/RDS preparation, use the current
[deployment milestone](../milestones/Branch-Deployment-Preparation.md). The
following is the earlier 1 October runtime verification record.

The local Sail full suite passed **1,135 tests / 12,164 assertions**. Deployment
lifecycle doubles passed success, dry run, an in-flight scheduler lock and nine
failure cases (backup, Composer, build, migration, dependency, HTTP health,
worker start, stop timeout and remaining pending migrations). PHP formatting,
standalone runtime checks, locked production platform checks, bash syntax and
sudoers parsing passed. Systemd structural verification passed with an executable
placeholder, since WSL has no `/usr/bin/php8.5` (the real CLI is inside Sail).

The exact unit verification command
`systemd-analyze verify deploy/production/systemd/dancepro-queue.service deploy/production/systemd/dancepro-programmes.service`
reports only that the host PHP executable is missing in this workspace.
`sudo /usr/sbin/php-fpm8.5 --test` and `sudo nginx -t` could not run locally:
neither FPM nor Nginx is installed on WSL or in this Sail development container.
Run all three against the installed clean host; certificate/domain paths must
also be provisioned first. No real production deploy/reboot/RDS integration or
AWS infrastructure change was performed. No route definitions changed.
