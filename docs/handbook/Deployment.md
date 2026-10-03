# Deployment

For clean EC2 installation and the exact runtime, systemd workers, scheduler,
permissions, update and recovery commands, use
[EC2 production runtime](EC2-Production-Runtime.md). The baseline is Ubuntu 24.04,
PHP 8.5 FPM and Nginx, application user `dancepro`, database queues on RDS MySQL
8.4 and S3 for durable files. **composer.lock requires PHP >=8.4.1** despite the
root's older `^8.3` constraint. Sail remains the local development environment.

Production environment values remain outside Git. Follow the controlled key
recovery process in [Sensitive Data Retention and Key Recovery](Sensitive-Data-Retention-and-Key-Recovery.md).
Use [`.env.production.example`](../../.env.production.example) and the
[production environment inventory](Production-Environment.md) for classified
settings, source references and values to obtain externally. `.env.example`
remains the local development starting point.

After approved merge into `master`, run the tracked
[deployment script](../../scripts/dancepro-deploy.sh) as `dancepro` from a clean
production checkout: first `dancepro-deploy --dry-run`, then `dancepro-deploy`.
The script expects the existing origin URL and a bootstrapped application. It
locks out the scheduler, enters maintenance, drains both queues, backs up the
old working release, activates the reviewed commit, installs/builds, prompts for
migrations, checks health and starts new workers. Failure leaves maintenance and
workers stopped. It creates a local rollback tag, not a database rollback.

Initial setup, database restoration and object-storage cutover are separate
reviewed operations. No CI/CD or AWS infrastructure is configured by these files.

---

# Environment Changes

Whenever the production `.env` file changes, use the coordinated exclusive-lock,
maintenance, worker stop, cache rebuild, FPM reload, health and worker start
sequence in [EC2 production runtime](EC2-Production-Runtime.md). Cached config
and persistent workers must both receive the new configuration.

Do not rely on `env()` values during runtime.

Laravel should access configuration using the `config()` helper.

---

# AWS Configuration

The production S3 and SES API configuration uses the EC2 instance role and AWS
default credential provider chain. Do not provision static AWS credential
assignments from the development example. Existing optional credential lookups
remain documented in the production inventory for compatibility.

Competition storage uses the `s3_competitions` filesystem disk. Concert media
uses `s3_concerts`, while unmigrated V1 concert media may use
`s3_concerts_legacy`. Production credentials should be scoped to the required
bucket and operations for each domain.

The selected baseline supplies these values; classification and optional
per-disk overrides are detailed in the production inventory:

```text
AWS_DEFAULT_REGION
AWS_BUCKET
AWS_COMPETITIONS_BUCKET
AWS_CONCERT_BUCKET
AWS_CONCERT_LEGACY_BUCKET

CONCERT_PLAYBACK_SIGNED_URL_TTL_MINUTES
CLOUDFRONT_CONCERT_DOMAIN
CLOUDFRONT_CONCERT_KEY_PAIR_ID
CLOUDFRONT_CONCERT_PRIVATE_KEY_PATH
CLOUDFRONT_CONCERT_COOKIE_DOMAIN

DOWNLOAD_ALLOWED_DISKS
DOWNLOAD_DEFAULT_DISK
DOWNLOAD_SIGNED_URL_TTL_MINUTES
DOWNLOAD_CLOUDFRONT_DOMAIN
DOWNLOAD_CLOUDFRONT_KEY_PAIR_ID
DOWNLOAD_CLOUDFRONT_PRIVATE_KEY or DOWNLOAD_CLOUDFRONT_PRIVATE_KEY_PATH
OPERATIONS_FILESYSTEM_DISK
PUBLIC_UPLOAD_DISK
AWS_PUBLIC_UPLOADS_BUCKET
AWS_PUBLIC_UPLOADS_URL
```

In production, `OPERATIONS_FILESYSTEM_DISK` must use durable private shared
storage and `PUBLIC_UPLOAD_DISK` must provide durable browser-accessible URLs. The
included `s3` and `s3_public_uploads` disks satisfy those application checks;
local development continues to use `local` and `public`.
`AWS_PUBLIC_UPLOADS_URL` should be the public CDN/CloudFront base URL. The S3
bucket itself can remain private behind CloudFront origin access; uploads do
not request public object ACLs.

Before changing `PUBLIC_UPLOAD_DISK`, copy existing tracked logos and venue
reference images without deleting their source copies:

```bash
php artisan uploads:migrate-public --from=public
php artisan uploads:migrate-public --from=public --apply
```

Private crew profile photos also use `OPERATIONS_FILESYSTEM_DISK`. The
deployment command first inventories existing operational files,
then moves verified copies of venue maps, run sheets, crew resources and event
attachments out of `storage/app/public`. Event logos, venue reference images
and concert media are not changed by this command.

Database backups do not contain uploaded objects. Enable bucket versioning and
a separately managed backup or replication policy for both the public-upload
and private-operations buckets. Test restoring database and object storage to
the same point in time. Do not expire object versions until the documented
retention period has elapsed.

When CloudFront signing is enabled, production also requires the configured
distribution domain, key-pair ID and private key or readable private-key path
described in [AWS](AWS.md). Private-key contents must remain outside source
control. The standard file-based configuration uses
`CLOUDFRONT_CONCERT_PRIVATE_KEY_PATH=app/private/keys/dancepro-concerts-private.pem`;
Laravel resolves this relative to `storage_path()`. The deployment process must
place the key at that runtime location without adding it to the deployment
artifact or Git repository.

The production example uses `ap-southeast-2`; confirm the actual bucket and SES
regions before deployment. Omitted per-disk region overrides inherit
`AWS_DEFAULT_REGION`. Do not assign them empty values, which suppress the
fallback. SES API uses the global region. A missing region prevents construction
of the AWS client.

---

# Deployment Validation

Before placing a production instance online, run:

```bash
php artisan production:validate
```

The command exits unsuccessfully when a critical production setting is unsafe
or missing. The deployment script runs it after installing the new code and
clearing stale caches, before migrations or reopening the site.

Validation also refuses to proceed while `public/hot` exists. That file tells
Laravel to load assets from a Vite development server and must be removed before
every production build. The standard deployment script already performs this
cleanup; manual deployments must do the same.

The production `.env` must provide all of the following:

- `APP_ENV=production`, `APP_DEBUG=false`, an application key and the public
  HTTPS `APP_URL`.
- Encrypted, HTTP-only, HTTPS-only sessions stored in a shared persistent
  backend such as the database or Redis.
- Enabled and enforced two-factor authentication for staff accounts.
- A production database, persistent cache and asynchronous queue connection.
- Automated database backups enabled with a positive retention period and a
  working `mysqldump`-compatible executable.
- `DEPLOY_HEALTHCHECK_URL` set to the production HTTPS `/up` URL on the same
  host as `APP_URL`.
- A real outbound mail transport and sender address.
- A non-debug production log channel.
- Valid configured disks for private operational files and directory logos.

Production validation requires S3 for durable file responsibilities, operational
files, public uploads, media and backups. Local directories are runtime/scratch
only; changing configuration does not migrate existing recorded local objects.
See [Durable storage](Durable-Storage.md).

Download CloudFront signer values are optional until that delivery path is
enabled. If any signer value is supplied, validation requires the distribution
domain, key-pair ID, and either the private key or its runtime path. The command
checks configuration only; it does not read, display or modify media or signing
keys.

## Database backups and restoration

Every live deployment runs `php artisan database:backup --prune` after entering
maintenance mode and draining both workers, **before changing code** or running
migrations. The scheduler is excluded throughout by the deployment lock. The command uses
the configured MySQL/MariaDB connection, passes its password to the dump process
through the child-process environment rather than command-line arguments, and
creates a private gzip archive plus SHA-256 manifest. With
`DATABASE_BACKUP_DISK` selecting S3, the command uploads both beneath
`DATABASE_BACKUP_PREFIX` and removes the local processing workspace. Local
development keeps the previous `storage/app/private/backups/database` output.
A failed dump, compression, integrity check or upload stops deployment. See
[Durable storage](Durable-Storage.md) for configuration and cutover requirements.

Set `DATABASE_BACKUP_ENABLED=true` in production. The server must provide the
configured `DATABASE_BACKUP_DUMP_BINARY` (normally `mysqldump`), and the backup
disk must be private S3 storage in production. Remote retention requires an
operator-reviewed S3 policy; `--prune` does not delete S3 objects. Local retention
only removes expired files matching the command's managed `dancepro-*.sql.gz`
name; the local default is 30 days. The application also schedules
`database:backup --prune` daily at `DATABASE_BACKUP_SCHEDULE_TIME` (02:00 by
default, in `APP_TIMEZONE`). It uses overlap and single-server locks, so the
production scheduler must run once per minute and the shared cache must support
atomic locks.

An operator can recheck a downloaded temporary copy of an archive without
exposing its contents:

```bash
php artisan database:backup-verify storage/app/private/backups/database/dancepro-YYYY-MM-DD_HH-MM-SS-ID.sql.gz
```

At least quarterly, restore the newest archive into an isolated non-production
MySQL instance, run migrations in status-only mode, and record the result and
duration. Never test restoration over the live database. A Git rollback does
not reverse migrations, so the verified pre-deployment archive is the database
recovery point.

Following deployment, also inspect:

```bash
php artisan about
```

Immediately before reopening the application, deployment runs
`production:check-dependencies`. This performs a database query, cache
write/read/delete cycle, private-storage write/read/delete probe, mail transport
construction, and queue backend query. It also verifies list/read access to the
competition, current concert and legacy concert media disks, then parses the
configured concert CloudFront private key. Download CloudFront signing is
checked when configured. Storage media is not changed, and no email or job is
sent. A failed check leaves the application in maintenance mode.

After reopening, `curl` is restricted to HTTPS, does not follow redirects, and
must receive status 200 with the exact JSON body `{"status":"up"}` from `/up`.
A login page, redirect, wrong virtual host, or generic successful page cannot
pass this check.

Before DNS cutover, complete every activation and test step in
[Production Monitoring](Production-Monitoring.md). Monitoring remains an
external deployment responsibility until the hosting and alerting providers are
selected; a successful application deployment does not by itself prove alerts
will reach the owner.

The final production go/no-go decision must also complete the provider-neutral
[Production Launch Checklist](Production-Launch-Checklist.md). Keep provider
names, account references, alert destinations and test evidence in the private
deployment record rather than committing them to this repository.

Also confirm `public/build/manifest.json` exists and that the public concert
player loads without a missing-manifest or missing-asset error.

The concert player lazy-loads the HLS.js light build only when the browser does
not provide native HLS playback. Keep the generated HLS chunk below Vite's
500 kB warning threshold and retain the progressive MP4 fallback when changing
player dependencies.

Verify:

- Production environment
- Debug disabled
- Correct database connection
- Correct filesystem configuration

Check both storage disks:

```bash
php artisan tinker
```

```php
config('filesystems.disks.s3_competitions.region');
config('filesystems.disks.s3_concerts.region');
config('filesystems.disks.s3_concerts_legacy.region');

Storage::disk('s3_competitions')->directories('');
Storage::disk('s3_concerts')->directories('');
Storage::disk('s3_concerts_legacy')->directories('');
```

The regions should resolve correctly and both configured buckets should be
accessible with their production credentials.

When CloudFront concert delivery is configured, also verify that Laravel can
generate short-lived playback cookies and a short-lived attachment URL without
logging or displaying private signing material.
Before publishing concert video, verify the CloudFront behavior requires signed
requests and that the S3 origin cannot be read directly. Test an unsigned MP4
CloudFront URL and its direct S3 URL; both must be denied. Test a signed MP4 URL
and byte-range seeking from an authorised concert session. Assets on the legacy
disk are not routed through the new concert distribution.

When the Flutter media API is deployed, use a synthetic asset to verify that an
active staff media token can reserve an asset and obtain prefix-constrained
upload requests, while customer and unrelated tokens receive `403`. Confirm
that uploaded checksums are validated, incomplete multipart upload can resume,
finalisation is idempotent and no bearer token or presigned query string appears
in logs.
For the staff web uploader, verify that a session-authenticated staff member
can reserve a test asset, upload both MP4 versions directly to S3, finalise it,
make it visible and publish its collection. Confirm a customer cannot access
the admin page or media actions. S3 CORS must permit the admin origin's `PUT`
requests and expose `ETag`; the browser should not send video bytes to PHP.

---

# Smoke Tests

Following deployment, verify:

- Application loads.
- Authentication succeeds.
- Competition objects are listed.
- Download links are generated.
- Downloads complete successfully.
- Public studios and available concerts are listed.
- Password-protected concert access succeeds and failed attempts are handled.
- A concert playlist loads and advances to the next video.
- Desktop and mobile playback can seek when using the production media path.
- The player handles an unavailable or expired media URL safely.
- Concert originals use tracking links and download as attachments.
- A synthetic fallback-only MP4 can be uploaded, assigned and played without an
  HLS manifest.
- A synthetic 720p/480p HLS package uploads its master manifest last and plays
  through CloudFront.
- The packaged macOS Flutter client stores its bearer token in Keychain and
  contains no embedded AWS access key.
- Disabled, unavailable or unapproved concerts remain inaccessible.
- A studio cover, concert cover and PDF program can be uploaded, viewed,
  replaced and cleared against the configured concert bucket. Check the
  production PHP and web-server upload limits before testing a 10 MB file.

---

# Restore and Future Database Hosting

An object in S3 is only a usable recovery point after a successful restore
rehearsal. Periodically download a backup into an isolated, nonproduction
environment, run `gzip -t`, restore it into a fresh database, and check expected
tables, row counts and application behaviour. Never rehearse against production.

Before a production restore, identify the backup key and UTC timestamp, the Git
commit deployed when it was made, all migrations applied since then, and any
customer data written afterward. Restoring an older dump replaces that later
database activity. Reverting Git alone does not revert migrations or S3 objects.

For the RDS target, use the compatible MySQL client/TLS dump wrapper in the
runtime guide and rehearse restores. RDS automated backups and point-in-time
recovery are separate from the application's verified pre-deployment logical dump.

---

# Deployment automation

The tracked operator-run deployment script is the current workflow. No CI/CD,
GitHub Actions or AWS deployment automation is configured here. Infrastructure
and automation require a separate request and review.

---

## Related Documentation

- [Development Environment](Development-Environment.md)
- [Git Workflow](Git-Workflow.md)
- [Security](Security.md)
- [Testing](Testing.md)
- [AWS](AWS.md)
