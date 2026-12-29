# DancePro V3 on Amazon Linux 2023

Use this procedure for the dedicated x86_64 host. The earlier Ubuntu installation
commands do not apply. Keep public ingress and GitHub delivery closed throughout
commissioning. Run each block separately and stop on any failure. The V3 host has
913 MiB RAM, 4 GiB swap and a 40 GiB root disk. Allow for three PHP workers, FPM,
the Vite build and retained staging directories. Check available memory and disk
before each build and load-test OCR and ZIP jobs before launch. Resize or move
builds off-host if necessary. These scripts do not resize storage, create swap,
change SELinux, configure AWS or issue certificates.

## Administrator preparation

Use an administrator-controlled copy of the approved release's
`scripts/dancepro-bootstrap.sh`, `scripts/dancepro-layout.sh` and
`deploy/production/` with their relative paths intact. Verify the revision and
ownership before sudo. Never run a script from the service user's writable
checkout as root. From the administrator copy run

```bash
sudo bash scripts/dancepro-bootstrap.sh prepare
```

This checks AL2023, installs the base RPMs, prepares the two accounts, checks
existing directories and arranges the shared lock at boot. It leaves services
stopped. Confirm the PHP CLI is 8.5, Node is 24 and verify the OCR dependency
before proceeding. The V3 host uses [SPAL](https://docs.aws.amazon.com/linux/al2023/ug/configure-spal-repository.html)
for Tesseract and English data. On a fresh compatible host review the SPAL
support notice and include these packages in security update reviews.

```bash
sudo dnf install spal-release
sudo dnf install tesseract tesseract-langpack-eng
sudo -u dancepro -H tesseract --list-langs
```

Confirm `eng` is listed and rehearse extraction from a scanned programme.
Keep the production readiness check enabled. Provision the selected [upload scanner](V3-S3-Uploads.md) under the
[production environment requirements](Production-Environment.md).

## First checkout

Only proceed once the approved commit is published. Use a dedicated read-only
GitHub deploy key for this repository under the deployment account, with the
host key independently verified in its known_hosts. Keep private material
outside the checkout. The updater enforces noninteractive SSH and strict host
checking. A custom DANCEPRO_EXPECTED_REMOTE_URL replaces both default URLs.
In a fresh dancepro-deploy shell, substitute the approved full hash.

```bash
set -e
umask 027
cd /var/www/dancepro-api
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
git clone --single-branch --branch management-hub-mobile-api git@github.com:kindeller/dancepro-api.git .
chmod 0700 .git
test "$(git rev-parse HEAD)" = APPROVED_FULL_SHA
```

Stop if the branch advanced. Use the administrator copy again for the initial
layout. Run before creating .env or installing dependencies. The layout script
only sets named directories in a fresh checkout. It does not change file modes
or walk existing data. Use a fresh deployment account session after group changes.

```bash
sudo bash scripts/dancepro-layout.sh
```

As dancepro-deploy in the checkout, run these in order. Preparation requires
the exact checked-out SHA and a clean tree. It performs no migrations or startup.

```bash
bash scripts/dancepro-doctor.sh
bash scripts/dancepro-deploy.sh --prepare-first APPROVED_FULL_SHA
```

On failure inspect the private staging path and deployment log. A partial
publication requires operator review. Never erase an existing checkout to retry.

## Host configuration

Provision local HTTPS at /etc/ssl/dancepro/fullchain.pem and privkey.pem with
root-only private key access. Inspect packaged Nginx includes for competing
vhosts and PHP handlers. Check for any existing schedule:run jobs, including
user crontabs. Install exactly one timer. From the administrator copy, run

```bash
sudo bash scripts/dancepro-bootstrap.sh configure YOUR_V3_HOSTNAME
```

Use the lowercase DNS name or a verified public Elastic IPv4 address without a scheme or port. This installs reviewed
templates on a dedicated stopped host, saves the stock www pool as
www.conf.pre-dancepro, validates FPM, Nginx, sudoers and units, then reloads
systemd. On failure keep services stopped and review installed files and the
pool backup. Recheck the stock pool after RPM updates. Verify SELinux policy,
socket access, TLS renewal and log rotation before opening traffic.

### Direct HTTPS by Elastic IPv4

DNS for the proposed test subdomain is deferred. Confirm the Elastic IP is
associated with the dedicated Sydney V3 instance in EC2 before using it.
Run `bash scripts/dancepro-bootstrap.sh check-host ADDRESS` for syntax only.
Use the address consistently in the bootstrap command, `APP_URL=https://ADDRESS`
and `DEPLOY_HEALTHCHECK_URL=https://ADDRESS/up`. Leave the session cookie domain
unset for a host-only cookie. Keep secure cookies enabled. Confirm the V3 server
presents the correct certificate to clients without SNI.

Use a trusted certificate with an IP subject alternative name. Configure
requires the certificate to validate against the system trust store. For
[Let’s Encrypt IP certificates](https://letsencrypt.org/2026/03/11/shorter-certs-certbot),
use Certbot 5.4+ with the shortlived profile. Obtain the first certificate
with the standalone HTTP-01 method while Nginx is stopped, or serve only the
challenge path during commissioning. For renewal use the webroot
`/var/lib/dancepro-acme` on port 80. Check that the packaged default virtual
host does not intercept the challenge. Automate renewal and Nginx reload
before relying on the six-day certificate. Test renewal, preserve the updated
certificate paths and restrict application HTTPS ingress to approved test
clients. Keep the application inaccessible until commissioning passes.

Provision .env separately as dancepro:dancepro 0600 using the
[production inventory](Production-Environment.md). Supply signing material
outside Git. Verify V3 RDS MySQL identity, TLS CA, permissions, PITR and restore
before migrations. An EC2 association does not prove connectivity. Keep V1/V2
databases, buckets and backups isolated.

Use the actual new private bucket name and confirmed region. Map the application,
competitions, concerts and public uploads disks to non-overlapping prefixes.
Verify direct uploads, signed URLs, origin paths and isolation before traffic.
Resolve legacy reads separately with read-only access where approved. Never
reuse a writable legacy prefix. Apply the owner's tags consistently.

| Key | Value |
| --- | --- |
| Project | DanceProAdmin |
| Version | 3 |
| Environment | Production |
| Client | DancePro |
| Purpose | ApplicationStorage on S3, ApplicationServer on EC2, ApplicationDatabase on RDS |

## Restricted V3 test before launch

Keep HTTPS ingress limited to approved testers and use synthetic accounts.
The command option below checks configuration only. It does not restrict
network access or change application behaviour. Keep production mode, TLS,
scanning and all other private trial checks in place.

Keep 2FA enabled by default. During restricted account testing only, set
`TWO_FACTOR_ENABLED=false` and `TWO_FACTOR_ENFORCED=false` together in the
test site's environment. This pauses challenges and setup for everyone,
including administrators, while retaining existing enrolments. Refresh the
configuration cache and restart long-running workers after changes. Private
validation warns when 2FA is off and rejects missing or mismatched settings.
Before admitting public traffic, restore both settings to `true`, refresh the
cache, restart workers and run full validation. Test a fresh login with an
enrolled account.

For the IP-based trial, replace the corresponding entries in the protected
environment with these values. Use the V3 HTTPS origin for the existing
support, privacy and terms routes (`/help`, `/privacy`, `/terms`).

```dotenv
MAIL_MAILER=array
MAIL_FROM_ADDRESS=testing@dancepro.invalid
GOOGLE_MAPS_BROWSER_KEY=
GOOGLE_MAPS_SERVER_KEY=
MOBILE_PUSH_GATEWAY_URL=
MOBILE_PUSH_GATEWAY_TOKEN=
CLOUDFRONT_CONCERT_COOKIE_DOMAIN=
```

During manual commissioning use `artisan production:validate --private-test`
before migrations and `artisan production:check-dependencies --private-test`
after migrations at the corresponding steps below. The checks require those
five blank settings and the in-memory mailer. Keep both signing keys configured.
Test signed URLs only. Cookie-based playback, address lookup, push, password
reset emails and email verification cannot be tested with this setup.
The mailer can report success without delivery. Before enabling real providers,
review queued, delayed and failed test notifications to prevent later delivery.
Restart workers after changing configuration and run both checks without flags
before launch. The [branch updater](Branch-Deployment.md#manual-adoption-and-normal-updates)
uses full checks by default. For this restricted trial use `--private-test`
on the dry run and release. The V3 branch workflow explicitly requests
private validation through the updated V3 SSM document.

## Migration access

Install the reviewed release containing both migration scripts before using
the new procedure. The live updater snapshots its current version at start.
For the stopped host at 9fa6ac4, review the complete release diff and perform
the approved fast-forward under the deployment lock before commissioning.
Do not use the previous updater for this transition.

An administrator provisions a separate Laravel environment at
`/etc/dancepro-migrations/.env`. The directory must be owned by
`root:dancepro-deploy` with mode 0750 and the regular file by the same owner
and group with mode 0640. Verify that `dancepro` cannot read it. Keep this
directory free of alternate environment files. Never copy the entire runtime
environment or place the migration login in the application configuration.

Use the verified private V3 endpoint, port, database `dancepro`, MySQL
driver, charset, collation and readable RDS CA path from the application
settings. Set `DB_USERNAME=dancepro_migrate`. The owner supplies its
`DB_PASSWORD` privately in the protected profile. Keep `DB_URL` unset.
Use `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
`DB_CHARSET`, `DB_COLLATION` and `MYSQL_ATTR_SSL_CA`. Keep TLS required on
both accounts. Limit the migration account to the EC2 source and V3 schema,
with SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX and REFERENCES.
Keep only the four data privileges on `dancepro_app`.

As `dancepro-deploy` in the checkout, run
`bash scripts/dancepro-migrate.sh check` under the deployment lock. This
checks authenticated users, TLS, schema and server identity without running
migrations. It does not test DDL grants. Verify recovery and test the full
release on an isolated host and database first. Keep both rehearsal profiles
pointed at the same isolated instance. Review failures before retrying as
MySQL can commit DDL even when a later step fails.

## Existing host GuardDuty consumer

The two Laravel queue workers cannot process the raw EventBridge messages
on the GuardDuty SQS queue. Use exactly one supervised results consumer on
the V3 host. Check for an existing supervisor or manually started instance
before adding the unit. Do not rerun the first-install bootstrap.

During a controlled upgrade, keep GitHub delivery disabled and hold the
deployment lock. Stop any existing consumer before changing the checkout.
After adopting the reviewed release, verify the plan, intake prefix, queue,
database schema and application configuration against the
[upload procedure](V3-S3-Uploads.md#guardduty-intake-and-release).

As administrator, compare the installed sudoers file with the reviewed
template. Preserve any unrelated local rules. Verify the unit using
`systemd-analyze verify deploy/production/systemd/dancepro-guardduty-results.service`
and validate the sudoers candidate with `visudo -cf`. Install the reviewed
unit in `/etc/systemd/system/` as root with mode 0644. Update the exact
start and stop grants in `/etc/sudoers.d/dancepro` using `visudo` and
verify the complete policy with `visudo -c`. Run `systemctl daemon-reload`
and enable the unit. Start it only after maintenance clears, alongside
the two application workers. Confirm the private test can process a real
scan result before enabling automated delivery. An active process alone
does not confirm the scan plan or EventBridge delivery.

## Commissioning

Keep services stopped. As dancepro-deploy in the checkout, after approval of
the migration plan for the verified V3 database only, run

```bash
set -e
exec 9>>/var/lock/dancepro-deploy.lock
flock --exclusive --nonblock 9
artisan() { sudo -n -u dancepro -- /usr/bin/php /var/www/dancepro-api/artisan "$@"; }
artisan package:discover
artisan production:validate
bash scripts/dancepro-migrate.sh check
bash scripts/dancepro-migrate.sh apply
artisan migrate:status --pending=1
for cache in config event route view; do artisan "$cache:cache"; done
artisan production:check-dependencies
sudo -n -u dancepro -- /usr/bin/php /var/www/dancepro-api/scripts/check-deployment.php /var/www/dancepro-api
exec 9>&-
```

Start FPM and Nginx as administrator while external ingress remains closed.
Use the actual hostname and require HTTP 200 with JSON status up. Verify the
homepage, login, studio API and player asset before starting background work.

```bash
sudo systemctl enable --now php-fpm nginx
curl --fail --noproxy '*' --resolve YOUR_V3_HOSTNAME:443:127.0.0.1 \
    -H 'Accept: application/json' https://YOUR_V3_HOSTNAME/up
```

After successful checks, as administrator run

```bash
sudo systemctl enable --now dancepro-queue dancepro-programmes dancepro-guardduty-results dancepro-scheduler.timer
sudo -Hu dancepro-deploy bash /var/www/dancepro-api/scripts/dancepro-doctor.sh --live
sudo journalctl -u dancepro-scheduler.service --since '5 minutes ago'
```

Confirm the scheduler fires once per minute, reboot recovery and one real job
on each queue. Test an updater dry run and a manual release and recovery using
[branch deployment](Branch-Deployment.md). Keep V3_DEPLOY_ENABLED off until
those checks and the [launch checklist](Production-Launch-Checklist.md) pass.

## Recovery

Keep traffic closed after a failed first install. For a failed live update,
verify maintenance returns 503, stop the timer and all three workers, and ensure no
scheduler invocation or deployment is running. Inspect the private deploy log,
recorded previous commit, retained assets and migration status. Take the
exclusive deploy lock during manual repair. The local tag references code only.
Do not assume a schema change can be reversed. If database recovery is required,
rehearse RDS point-in-time recovery to an isolated instance and verify data
before any approved cutover. Reconcile external media and job side effects.
Restore compatible code, dependencies, assets and caches together. Repeat
configuration, dependency, HTTP and worker checks before reopening. For a
healthy install prefer a reviewed forward fix through the normal updater.
