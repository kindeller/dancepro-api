# Production environment inventory

The production starting point is [`.env.production.example`](../../.env.production.example):
Laravel on EC2, private RDS MySQL, private S3 origins, CloudFront delivery, SES API
mail, and database sessions, cache and queues. This is a source audit, not a
configured or verified AWS deployment. Real `.env` values were not used to build
this inventory. Standalone `apps/` clients are outside the server deployment and
were excluded; their configuration was not changed.

The template deliberately contains blank secrets and non-live placeholders. It
must be completed before deployment. Commented assignments retain alternatives
without enabling them; do not uncomment them all. An omitted variable preserves
an `env()` fallback, whereas an empty active assignment can suppress it. In
particular, omit per-disk region/endpoint overrides unless they are intentional.
Use `null` for nullable Laravel settings, not the literal quoted string `"null"`.
Quote provisioned dotenv values containing spaces, `#`, quotes or `$` correctly;
never interpolate secret values into shell commands or commit them.

Use [EC2 production runtime](EC2-Production-Runtime.md) for host installation,
permissions, protected runtime files and the coordinated deployment sequence.
Provision the real `.env` only on the target through the approved custody process,
owned by runtime user `dancepro` with mode `0600`; deployment user
`dancepro-deploy` reads configuration through runtime-user Artisan, not dotenv. Review and replace **every**
`example.invalid`, `replace-*`, required blank, and feature blank before its use.
Never copy this example over the working local environment or an established
production environment. Preserve the matching existing `APP_KEY` when restoring
an existing database; key changes require the documented
[key recovery and rotation process](Sensitive-Data-Retention-and-Key-Recovery.md).
Keep CloudFront PEM files outside Git with the runtime permissions in the EC2 guide.

## Classification and coverage

- **REQUIRED FOR LAUNCH**: needed by the selected deployment, security baseline,
  current production validator or deployment dependency checks. Some have usable
  code defaults, but are explicit in this production example for review.
- **REQUIRED FOR SPECIFIC FEATURE**: needed when the named feature or alternate
  backend is selected. It does not imply that a feature is implemented or enabled.
- **OPTIONAL**: a policy/default override or compatibility setting that can remain
  absent; review its source before changing it.
- **DEVELOPMENT ONLY**: local Sail, fixtures, browser review or build-tool settings;
  these are commented and are not EC2 application runtime requirements.

The PHP token audit found **318 distinct literal `env()` names**, including local
configuration and locked Laravel framework defaults. It found no dynamic `env()`
lookups. Application code uses `config()` rather than direct runtime `env()` calls.
Manual inspection additionally covered shell scripts, Compose, the Dockerfile,
JavaScript/Vite, test tooling, SDK credential behavior and commented examples.
The inventory includes inactive framework alternatives and development settings.
Use the launch classifications to identify which values the host needs.

Reproduce the source coverage check locally without loading `.env` or printing values:

```bash
./vendor/bin/sail php scripts/audit-production-environment.php --check
```

Without `--check`, it emits only names and source references as JSON. Composer
installation is needed for the locked Laravel configuration files. This checks
source coverage/classification and credential omission; it does not certify
provider access or business readiness. The scanner intentionally excludes
comments, standalone `apps/`, generated caches, dependency internals other than
Laravel default config, and test/browser fixture code; those non-runtime settings
were reviewed separately and are recorded in the table.

## Findings that affect deployment

**Missing production/feature settings.** The existing development example omits
`MYSQL_ATTR_SSL_CA`, `STUDIO_PAYMENT_DRIVER` and all five `BRAINTREE_*` settings,
`PROGRAMME_PHOTO_UPLOADS_ENABLED`, `CUSTOMER_TERMS_URL`, `CUSTOMER_PRIVACY_URL`,
`CUSTOMER_POLICY_VERSION`, `APP_PREVIOUS_KEYS`,
`SESSION_PARTITIONED_COOKIE`, `DB_CACHE_LOCK_TABLE`, `MEDIA_TEMPORARY_DIRECTORY`,
`CLOUDFRONT_CONCERT_PATH_PREFIX`, the per-disk `DOWNLOAD_CLOUDFRONT_*_PATH`
overrides and several disk-specific S3 root/endpoint settings. Their exact
classification and source locations appear below; an absent optional override
usually means the fallback works, not that the feature is broken.

**AWS role access works for the selected S3/SES baseline.**
[filesystems.php](../../config/filesystems.php) and
[services.php](../../config/services.php) retain optional key/secret lookups, but
the installed Laravel S3 manager and SES mail transport supply explicit
credentials only when both key and secret are present. Otherwise the AWS SDK
uses its default provider chain, which includes EC2 instance role credentials.
The template therefore contains no AWS access-key, secret-key or session-token
assignments, even commented ones. Avoid exported static credentials or instance
profiles in shared credential files that take precedence over the intended role;
keep EC2 metadata credential access available. Role permissions, private network
access to RDS, and HTTPS access to AWS APIs are external provisioning work.
See the [AWS PHP SDK credential chain](https://docs.aws.amazon.com/sdk-for-php/v3/developer-guide/guide_credentials_default_chain.html).

**RDS TLS and logical backups.** Use discrete `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
`DB_USERNAME`, `DB_PASSWORD` with `DB_CONNECTION=mysql`. `MYSQL_ATTR_SSL_CA` is
consumed by the PDO MySQL connection in
[database.php](../../config/database.php); install the public RDS CA bundle at
the configured path. `DB_SSLMODE` is PostgreSQL-only. Leave `DB_URL` absent:
Laravel can resolve a DSN for normal requests, but the current
[backup service](../../app/Features/Deployment/Services/DatabaseBackup.php) reads
the named connection fields directly. The deployed dump wrapper separately uses
`/etc/ssl/certs/rds-global-bundle.pem`, TLS identity verification and disabled GTID
purging. Its `MYSQL_PWD` is injected internally from `DB_PASSWORD`, not another
production `.env` input. Do not use the Sail host `mysql` or a Unix socket for RDS.

**Private storage and existing keys.** `FILESYSTEM_DISK=s3` and
`DURABLE_STORAGE_DISK=s3` cover generic and durable duties; operations, public
assets and three media disks have explicit configurations. All origins stay
private. `AWS_PUBLIC_UPLOADS_URL` is the publicly viewable CDN base URL for logos
and reference images, not an S3 public ACL. Signed customer/concert delivery uses
the CloudFront settings separately. Empty S3 roots preserve existing relative
object keys; changing roots or disk names does not migrate stored records or
objects. Review the [durable storage cutover](Durable-Storage.md) before enabling
uploads. Scratch paths in `storage/framework/media-processing`, PDF processing,
fonts, archive/backup workspaces, logs and `bootstrap/cache` remain local and
writable; durable application data must already be in S3/RDS.

**The legacy media disk is still a launch dependency.**
[ProductionDependencyCheck](../../app/Features/Deployment/Services/ProductionDependencyCheck.php)
unconditionally probes `s3_competitions`, `s3_concerts` and `s3_concerts_legacy`
and validates the concert signer and cookie domain. Configure the legacy disk
even if its feature rollout is deferred. V3 uses [one private bucket with
independent disk roots](V3-S3-Uploads.md#v3-media-disk-mapping). Set
`AWS_BUCKET` before its dotenv references. Keep distinct, non-overlapping
roots for disks sharing a bucket and preserve the application's intake path. These probes list/read S3 only and do
not establish that uploads, CDN behavior or end-user authorization work.

**CloudFront has two key-path conventions.**
[concerts.php](../../config/concerts.php) resolves
`CLOUDFRONT_CONCERT_PRIVATE_KEY_PATH` relative to `storage_path()`;
[downloads.php](../../config/downloads.php) uses
`DOWNLOAD_CLOUDFRONT_PRIVATE_KEY_PATH` directly, so the example uses an absolute
runtime path. Both domains are hostnames without `https://`. Public-key IDs must
match trusted key groups and privately provisioned signing keys. Viewer prefixes
must include the disk root only once, accounting for each CloudFront origin path.
The application can set a media cookie only for its own host or an approved
parent domain. For `app.example.invalid` and `media.example.invalid`, the example
uses `.example.invalid`; setting the sibling `media.example.invalid` from the
application host would fail. Use actual same-site HTTPS aliases and a carefully
reviewed parent scope. Session cookies remain host-only independently. Tracked
downloads have an S3 temporary-URL fallback if **all** download signer settings
are absent; this target selects CloudFront and includes the complete signer trio.

**SES API needs no SMTP password.** `MAIL_MAILER=ses` uses
`AWS_DEFAULT_REGION`, the role and `MAIL_FROM_*`. Provision a verified sender
and regional sending permissions/production access; SES sandbox restrictions are
regional. See [SES production access](https://docs.aws.amazon.com/ses/latest/dg/request-production-access.html).
SMTP settings are commented alternatives and would need separate provider
credentials. Do not select the existing `failover` mailer for reliable delivery:
its `log` fallback can report success without delivering mail. The dependency
check constructs the mail transport; it does not send an email or prove actual
SES delivery. Postmark/Resend alternatives retain their configuration names,
but their provider packages must be installed and rehearsed before switching.

**Queues, sessions and cache use the same RDS initially.**
[queue.php](../../config/queue.php) has a default `database` connection and a
separate hard-coded `programmes` database connection/queue using `jobs`,
`retry_after=210` and `after_commit=true`. No `PROGRAMMES_QUEUE_*` environment
variables exist. Keep the default queue named `default` with retry after 960
seconds, greater than the archive timeout of 900. Keep `DB_QUEUE_CONNECTION`,
`DB_CACHE_CONNECTION`, `DB_CACHE_LOCK_CONNECTION` and `SESSION_CONNECTION`
unset unless selecting an existing Laravel connection name. Migrations must
create `jobs`, `failed_jobs`, `sessions`, `cache` and `cache_locks` before serving
traffic. The persistent worker commands in the supplied units are:

```bash
/usr/bin/php artisan queue:work --queue=default --sleep=3 --tries=3 --timeout=900 --memory=512 --max-time=3600
/usr/bin/php artisan queue:work programmes --queue=programmes --sleep=2 --tries=1 --timeout=180 --memory=256 --max-time=3600
```

Use the supplied systemd units and guarded minute scheduler, not duplicate manual
workers. Use `APP_MAINTENANCE_DRIVER=file` for their deployment guard. Environment
changes require the same lock, maintenance, queue drain/stop, config rebuild,
FPM reload, health and worker-start sequence as code changes, documented in the
EC2 guide. A bare config cache refresh leaves running workers with old values.

**Current launch validation also requires external mobile services.**
[ProductionEnvironmentValidator](../../app/Features/Deployment/Services/ProductionEnvironmentValidator.php)
requires a Maps server key, HTTPS push gateway and token, mobile support/privacy
URLs, staff two-factor enforcement, bounded token expiry and operational malware
scanning even if mobile features are deferred. They are classified as launch
requirements to reflect that behavior; no checks were weakened in this audit.
The push gateway owns APNs/FCM credentials; no APNs/FCM environment variables are
consumed by this Laravel application. Browser Maps has its separate feature key.

**Customer checkout has no production payment gateway.**
[AppServiceProvider](../../app/Providers/AppServiceProvider.php) binds the fake
customer gateway only in local/testing and otherwise binds
`DisabledPaymentGateway`. Setting `PAYMENT_DRIVER` or Braintree credentials
cannot enable live customer media checkout. This requires implementation before
launching paid customer sales. Separately,
[StudioInvoiceGateway](../../app/Features/StudioBilling/Services/StudioInvoiceGateway.php)
implements Braintree: enable `STUDIO_PAYMENT_DRIVER=braintree` only with all four
Braintree configuration values and an AUD merchant account, followed by a live
invoice rehearsal. Both payment drivers remain explicitly disabled in the
example to avoid suggesting that credentials alone complete customer payments.

**Photo uploads and customer policy are explicit decisions.**
[programme-media.php](../../config/programme-media.php) defaults uploads off in
production; set `PROGRAMME_PHOTO_UPLOADS_ENABLED=true` after storage cutover and
authorized upload rehearsal if that feature must launch. Confirm the actual
published terms/privacy URLs. Preserve `CUSTOMER_POLICY_VERSION=faq-2026-09-22`
for existing consent records unless an approved reacceptance rollout changes it.

**Upload scanning.** Provision [GuardDuty intake and its dedicated result consumer](V3-S3-Uploads.md#guardduty-intake-and-release) before deployment.
Python, Poppler, Tesseract and GD are runtime packages; FFmpeg/FFprobe are optional
and detailed advertising checks are skipped when either is absent. These tools
have no additional application dotenv dependency/path variables. Daily Laravel
logs, journal worker logs and host log rotation are already documented in the
EC2 guide. No Sentry/CloudWatch application integration was found; monitoring,
alarms, agent credentials/config and destinations must be provisioned separately.
No invented monitoring, AWS infrastructure, payment-webhook or admin-password
variables were added. Avoid putting secrets in `VITE_*`: they become public
browser build input. This frontend currently has no custom Vite env consumers.

## Retained alternatives and inactive configuration

Laravel merges locked framework config defaults with repository config.
Whole named backend definitions are replaced by the repository definitions;
missing top-level options may survive. The audit includes both cases so obsolete
assumptions are explained rather than silently removed.

| Names | Actual status in this repository |
| --- | --- |
| `ASSET_URL`, `FRONTEND_URL`, `MAIL_MARKDOWN_THEME`, `SESSION_CACHE_KEY` | Inherited options. Asset/theme overrides are supported; no custom frontend URL consumer found. The session cache key affects a cache store, not RDS sessions. |
| `HASH_DRIVER`, `BCRYPT_ROUNDS`, `BCRYPT_LIMIT`, `HASH_VERIFY`, `ARGON_*`, `VIEW_COMPILED_PATH`, `CONCURRENCY_DRIVER` | Inherited hashing/view/concurrency defaults. Preserve fallbacks unless intentionally changing behavior. |
| `BROADCAST_CONNECTION`, `REVERB_*`, `PUSHER_*`, `ABLY_KEY` | Inherited alternative broadcasting config; no application broadcasting consumer/server setup found. Environment values alone do not add that feature. |
| `DB_POOLED`, `DB_DIRECT_*` | Framework PostgreSQL pooling/direct options replaced by this repository's PostgreSQL connection definition; not effective here. |
| `SQS_OVERFLOW_*` | Framework SQS overflow options replaced by this repository's SQS definition; not effective here. |
| `POSTMARK_TOKEN`, `RESEND_KEY` | Framework `services` names replaced by local `POSTMARK_API_KEY` and `RESEND_API_KEY`. Postmark's mail manager supports the local `key` fallback. |
| `DB_ENCRYPT`, `DB_TRUST_SERVER_CERTIFICATE`, `POSTMARK_MESSAGE_STREAM_ID` | Commented-out repository lookups; not effective environment controls. |
| `AWS_*ACCESS_KEY_ID`, `AWS_*SECRET_ACCESS_KEY`, `AWS_SESSION_TOKEN` | Retained compatibility/SDK names, documentation-only. EC2 uses the role/provider chain; never add credential assignments to this example. |
| Redis, Memcached, DynamoDB, SQS, Beanstalkd, SMTP, Postmark, Resend, Slack and Papertrail settings | Retained alternatives, commented in the template; review implementation/packages and operational requirements before choosing one. |
| `CONTACT_DIRECTORY_LOGO_DISK` | Active compatibility fallback if `PUBLIC_UPLOAD_DISK` is absent; intentionally retained. |
| `SANCTUM_STATEFUL_DOMAINS` | Config exists, but current bootstrap does not call `statefulApi()`; setting it alone does not enable SPA cookie authentication. |
| `AWS_TEST_BUCKET`, `AWS_TEST_URL`, `VITE_APP_NAME` | Existing example-only settings without a current application consumer. Kept documented as development-only. |
| Compose/container-injected `MYSQL_*`, Sail variables, Docker build args, framework bootstrap overrides | Local tooling or advanced overrides, not additional EC2 application service requirements. Container injection is distinct from dotenv configuration. |

Configuration was not deleted for lack of current use. The selected template
replaces the old production assumption that each S3 disk requires static keys,
that all mail needs SMTP credentials, or that local public storage is durable.

## Values and resources to obtain before deployment

- **Application and recovery:** approved HTTPS app origin, health URL, timezone,
  matching production `APP_KEY` (a new key only for a genuinely new database),
  custody/recovery location and approved previous keys if rotating. Arrange initial
  admin account provisioning separately; this repository defines no admin password
  environment variable.
- **RDS:** private endpoint, port, schema, application account/password and public
  CA bundle. Arrange appropriate app/migration/backup privileges, network access,
  automated backups/PITR and a tested restore plan.
- **S3 and role:** actual bucket names, regions and existing prefixes for generic
  operations/backups, public assets, competitions, concerts and legacy concerts;
  approved EC2 role access to their required operations and SES. Arrange private
  origins, browser upload CORS, versioning/recovery and reviewed object retention.
  These are resource/permission decisions, not AWS access keys to paste into `.env`.
- **CloudFront and DNS:** viewer hostnames/HTTPS aliases, origin/behavior prefix
  mapping, public-assets CDN base URL, trusted public-key IDs, privately supplied
  signing PEM files, application-readable paths and approved shared cookie domain.
- **SES:** actual region, verified sender/from name, identity/DNS records, required
  regional production access and sending permissions; rehearse a real message,
  bounce/complaint handling and delivery monitoring outside this source audit.
- **Mobile and Maps:** restricted server/browser Maps/Places keys, external HTTPS
  push gateway endpoint/token, published support/privacy URLs and approved app
  versions. Configure APNs/FCM in that gateway, not in Laravel's environment.
- **Feature decisions:** approved terms/privacy pages and consent version, whether
  photo uploads launch, whether studio card payments launch. For studio cards,
  obtain Braintree live merchant ID/public key/private key/AUD account and select
  `production`. Paid customer checkout additionally needs a live implementation.
- **Operations:** GuardDuty and its result worker; public TLS certificates,
  logging/alert destinations if selected; database/object/key retention and recovery
  custody. Install the backup wrapper and host processing packages from the EC2
  guide. None of these resources were provisioned or modified in this task.

On the prepared target, run `/usr/bin/php artisan production:validate`, then
`/usr/bin/php artisan production:check-dependencies` in the coordinated deployment
sequence after tables/runtime files are ready. The latter reads real providers
and tests cache/database/scanner availability, so it is not run against AWS as
part of this source-only audit. Placeholder domains can pass syntax checks;
provider checks and real browser/upload/mail/payment rehearsals still matter.

## Complete variable inventory

`In .env.example` includes commented assignments. **No** flags the missing names
requested in this audit. Sources are literal lookups unless marked as SDK,
bootstrap, tooling or inactive comments. Repeated framework references are kept
to show merge behavior; those paths refer to the installed locked dependencies.
A variable's note describes its own override, not every prerequisite for choosing
that integration. Secrets stay blank; documentation-only entries have no
assignment in the production example.


### Application

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `APP_BASE_PATH` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:256` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_CONFIG_CACHE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:1319` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_DEBUG` | REQUIRED FOR LAUNCH | `config/app.php:42`<br>`vendor/laravel/framework/config/app.php:45` | Yes | Never expose debug details in production. |
| `DIRECT_UPLOADS_ENABLED` | REQUIRED FOR SPECIFIC FEATURE | `config/uploads.php` | Yes | Enable direct S3 multipart web uploads and preferred Mac photo PUTs after private S3/CORS/workers/scanner setup. |
| `AWS_BACKUPS_BUCKET` | REQUIRED FOR SPECIFIC FEATURE | `config/filesystems.php` | Yes | Optional private logical-backup bucket when selecting s3_backups; unused with RDS-managed backups. |
| `AWS_BACKUPS_ROOT` | OPTIONAL | `config/filesystems.php` | Yes | Intentional backup object prefix; initially empty. |
| `APP_ENV` | REQUIRED FOR LAUNCH | `config/payments.php:4`<br>`config/app.php:29`<br>`config/filesystems.php:5`<br>`config/programme-media.php:6`<br>`config/studio-billing.php:4`<br>`vendor/laravel/framework/config/app.php:32` | Yes | Selects real remote disks and disables local safety/test behavior. |
| `APP_EVENTS_CACHE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:1369` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_FAKER_LOCALE` | DEVELOPMENT ONLY | `config/app.php:85`<br>`vendor/laravel/framework/config/app.php:114` | Yes | Fictional-data/local email debugging only; production uses real outbound mail. |
| `APP_FALLBACK_LOCALE` | OPTIONAL | `config/app.php:83`<br>`vendor/laravel/framework/config/app.php:101` | Yes | Fallback translation locale. |
| `APP_KEY` | REQUIRED FOR LAUNCH | `config/app.php:100`<br>`vendor/laravel/framework/config/app.php:129` | Yes | Provision the matching production encryption key through the controlled recovery process; no example secret. |
| `APP_LOCALE` | OPTIONAL | `config/app.php:81`<br>`vendor/laravel/framework/config/app.php:88` | Yes | Application locale. |
| `APP_MAINTENANCE_DRIVER` | REQUIRED FOR LAUNCH | `config/app.php:122`<br>`vendor/laravel/framework/config/app.php:151` | Yes | Required by systemd maintenance-file guards and coordinated deployment. |
| `APP_MAINTENANCE_STORE` | OPTIONAL | `config/app.php:123`<br>`vendor/laravel/framework/config/app.php:152` | Yes | Only used with cache maintenance; keep omitted for file-guard deployment. |
| `APP_NAME` | REQUIRED FOR LAUNCH | `config/session.php:132`<br>`config/app.php:16`<br>`config/cache.php:121`<br>`config/database.php:152`<br>`config/logging.php:79`<br>`vendor/laravel/framework/config/app.php:19`<br>`vendor/laravel/framework/config/cache.php:126`<br>`vendor/laravel/framework/config/database.php:162`<br>`vendor/laravel/framework/config/session.php:132` | Yes | Production application identity and default sender/session/cache names. |
| `APP_PACKAGES_CACHE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:1295` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_PORT` | DEVELOPMENT ONLY | `compose.yaml:12` | Yes | Local Sail HTTP port mapping, not the production Nginx listener. |
| `APP_PREVIOUS_KEYS` | OPTIONAL | `config/app.php:104`<br>`vendor/laravel/framework/config/app.php:133` | No | Only for approved key rotation/recovery; no example values. |
| `APP_ROUTES_CACHE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:1343` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_RUNNING_IN_CONSOLE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:803` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_SERVICES_CACHE` | OPTIONAL | `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:1285` | No | Framework bootstrap override; leave unset so web/CLI and default bootstrap/cache paths remain consistent. Not a required launch setting. |
| `APP_TIMEZONE` | OPTIONAL | `config/app.php:68` | No | Scheduler/application timezone; confirm business timezone. |
| `APP_URL` | REQUIRED FOR LAUNCH | `config/app.php:55`<br>`config/filesystems.php:49`<br>`config/filesystems.php:65`<br>`config/filesystems.php:81`<br>`config/filesystems.php:98`<br>`config/filesystems.php:114`<br>`config/filesystems.php:130`<br>`config/mail.php:49`<br>`config/deployment.php:3`<br>`vendor/laravel/framework/config/app.php:58`<br>`vendor/laravel/framework/config/filesystems.php:44`<br>`vendor/laravel/framework/config/mail.php:49` | Yes | Replace with the actual public HTTPS origin; no trailing slash. |
| `ARGON_MEMORY` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:49` | No | Only meaningful when choosing an Argon hashing driver. |
| `ARGON_THREADS` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:50` | No | Only meaningful for Argon hashing. |
| `ARGON_TIME` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:51` | No | Only meaningful for Argon hashing. |
| `ASSET_URL` | OPTIONAL | `vendor/laravel/framework/config/app.php:62` | No | Inherited framework override for ordinary asset() URLs; not a private-media signer. |
| `AUTH_GUARD` | OPTIONAL | `config/auth.php:19`<br>`vendor/laravel/framework/config/auth.php:17` | No | Keep built-in guard unless an intentional authentication change is implemented. |
| `AUTH_MODEL` | OPTIONAL | `config/auth.php:72`<br>`vendor/laravel/framework/config/auth.php:65` | No | Model override; do not change for AWS deployment. |
| `AUTH_PASSWORD_BROKER` | OPTIONAL | `config/auth.php:20`<br>`vendor/laravel/framework/config/auth.php:18` | No | Password reset broker override. |
| `AUTH_PASSWORD_RESET_TOKEN_TABLE` | OPTIONAL | `config/auth.php:103`<br>`vendor/laravel/framework/config/auth.php:96` | No | Existing migrated reset-token table. |
| `AUTH_PASSWORD_TIMEOUT` | OPTIONAL | `config/auth.php:120`<br>`vendor/laravel/framework/config/auth.php:113` | No | Password-confirmation timeout, seconds. |
| `BCRYPT_LIMIT` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:34` | No | Bcrypt length limit override; preserve framework fallback. |
| `BCRYPT_ROUNDS` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:32` | Yes | Locked framework hashing default; benchmark before changing. |
| `BOOKING_DUPLICATE_WINDOW_MINUTES` | OPTIONAL | `config/concerts.php:4` | Yes | Duplicate-booking protection window. |
| `CONCURRENCY_DRIVER` | OPTIONAL | `vendor/laravel/framework/config/concurrency.php:18` | No | Inherited framework concurrency driver; not the queue connection. |
| `CSP_ENABLED` | OPTIONAL | `config/security.php:19` | Yes | Enable included security-header policy. |
| `CSP_REPORT_ONLY` | OPTIONAL | `config/security.php:20` | Yes | Enforce included CSP after rehearsing Maps/payment/player flows; report-only is not enforcement. |
| `CUSTOMER_POLICY_VERSION` | REQUIRED FOR SPECIFIC FEATURE | `config/customer.php:6` | No | Existing consent identifier; preserve for migrated users. Change only with approved policy reacceptance rollout. |
| `CUSTOMER_PRIVACY_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/customer.php:5` | No | Published privacy URL for customer policy/onboarding. |
| `CUSTOMER_TERMS_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/customer.php:4` | No | Published terms URL for customer policy/onboarding; replace old default FAQ URL with the approved page. |
| `FRONTEND_URL` | OPTIONAL | `vendor/laravel/framework/config/app.php:60` | No | Inherited framework option; no custom application consumer found. |
| `HASH_DRIVER` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:18` | No | Framework default; keep configured hashes compatible. |
| `HASH_VERIFY` | OPTIONAL | `vendor/laravel/framework/config/hashing.php:33`<br>`vendor/laravel/framework/config/hashing.php:52` | No | Keep algorithm verification enabled. |
| `SANCTUM_EXPIRATION` | REQUIRED FOR LAUNCH | `config/sanctum.php:36` | Yes | Production validator requires 1..43200 minutes; seven-day baseline. |
| `SANCTUM_STATEFUL_DOMAINS` | OPTIONAL | `config/sanctum.php:16` | Yes | Hostname list only; current bootstrap does not call statefulApi(); not sufficient to enable SPA cookie auth. |
| `SANCTUM_TOKEN_PREFIX` | OPTIONAL | `config/sanctum.php:44` | No | Optional API token prefix. |
| `SUPPORT_ACCESS_REQUIRE_REASON` | OPTIONAL | `config/security.php:8` | No | Require a reason for audited support sessions. Defaults to false. |
| `TWO_FACTOR_ENABLED` | REQUIRED FOR LAUNCH | `config/security.php:13` | Yes | Required for public launch. Only private trial validation permits both 2FA settings explicitly false. |
| `TWO_FACTOR_ENFORCED` | REQUIRED FOR LAUNCH | `config/security.php:14` | Yes | Required for public launch. Set together with TWO_FACTOR_ENABLED for the restricted trial. |
| `TWO_FACTOR_ISSUER` | OPTIONAL | `config/security.php:15` | Yes | Authenticator issuer label. |
| `VIEW_COMPILED_PATH` | OPTIONAL | `vendor/laravel/framework/config/view.php:31` | No | Keep unset to preserve framework writable-path fallback. |

### Database/RDS

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `DB_CHARSET` | OPTIONAL | `config/database.php:56`<br>`config/database.php:76`<br>`config/database.php:95`<br>`config/database.php:110`<br>`vendor/laravel/framework/config/database.php:58`<br>`vendor/laravel/framework/config/database.php:78`<br>`vendor/laravel/framework/config/database.php:97`<br>`vendor/laravel/framework/config/database.php:120` | No | Database character set. |
| `DB_COLLATION` | OPTIONAL | `config/database.php:57`<br>`config/database.php:77`<br>`vendor/laravel/framework/config/database.php:59`<br>`vendor/laravel/framework/config/database.php:79` | No | Database collation compatible with current migrations. |
| `DB_CONNECTION` | REQUIRED FOR LAUNCH | `config/queue.php:122`<br>`config/queue.php:141`<br>`config/database.php:20`<br>`vendor/laravel/framework/config/database.php:20`<br>`vendor/laravel/framework/config/queue.php:109`<br>`vendor/laravel/framework/config/queue.php:128` | Yes | RDS MySQL target; no SQLite fallback in production. |
| `DB_DATABASE` | REQUIRED FOR LAUNCH | `config/database.php:38`<br>`config/database.php:52`<br>`config/database.php:72`<br>`config/database.php:92`<br>`config/database.php:107`<br>`vendor/laravel/framework/config/database.php:38`<br>`vendor/laravel/framework/config/database.php:54`<br>`vendor/laravel/framework/config/database.php:74`<br>`vendor/laravel/framework/config/database.php:94`<br>`vendor/laravel/framework/config/database.php:117` | Yes | Approved production schema name. |
| `DB_DIRECT_HOST` | OPTIONAL | `vendor/laravel/framework/config/database.php:104` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_DIRECT_PASSWORD` | OPTIONAL | `vendor/laravel/framework/config/database.php:107` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_DIRECT_PORT` | OPTIONAL | `vendor/laravel/framework/config/database.php:105` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_DIRECT_SSLMODE` | OPTIONAL | `vendor/laravel/framework/config/database.php:108` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_DIRECT_USERNAME` | OPTIONAL | `vendor/laravel/framework/config/database.php:106` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_ENCRYPT` | OPTIONAL | `config/database.php:113 (commented lookup)` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_FOREIGN_KEYS` | DEVELOPMENT ONLY | `config/database.php:40`<br>`vendor/laravel/framework/config/database.php:41` | No | SQLite-only foreign-key setting; not used by MySQL. |
| `DB_MASK_BINDINGS` | OPTIONAL | `vendor/laravel/framework/config/database.php:41`<br>`vendor/laravel/framework/config/database.php:63`<br>`vendor/laravel/framework/config/database.php:84`<br>`vendor/laravel/framework/config/database.php:103`<br>`vendor/laravel/framework/config/database.php:127` | No | Framework database exception binding mask. |
| `DB_HOST` | REQUIRED FOR LAUNCH | `config/database.php:50`<br>`config/database.php:70`<br>`config/database.php:90`<br>`config/database.php:105`<br>`vendor/laravel/framework/config/database.php:52`<br>`vendor/laravel/framework/config/database.php:72`<br>`vendor/laravel/framework/config/database.php:92`<br>`vendor/laravel/framework/config/database.php:115` | Yes | Replace with private RDS endpoint hostname matching its TLS certificate. |
| `DB_PASSWORD` | REQUIRED FOR LAUNCH | `config/database.php:54`<br>`config/database.php:74`<br>`config/database.php:94`<br>`config/database.php:109`<br>`vendor/laravel/framework/config/database.php:56`<br>`vendor/laravel/framework/config/database.php:76`<br>`vendor/laravel/framework/config/database.php:96`<br>`vendor/laravel/framework/config/database.php:119` | Yes | Provision privately; no sample password. Use dotenv quoting for special characters. |
| `DB_POOLED` | OPTIONAL | `vendor/laravel/framework/config/database.php:102` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_PORT` | REQUIRED FOR LAUNCH | `config/database.php:51`<br>`config/database.php:71`<br>`config/database.php:91`<br>`config/database.php:106`<br>`vendor/laravel/framework/config/database.php:53`<br>`vendor/laravel/framework/config/database.php:73`<br>`vendor/laravel/framework/config/database.php:93`<br>`vendor/laravel/framework/config/database.php:116` | Yes | RDS listener port. |
| `DB_SOCKET` | OPTIONAL | `config/database.php:55`<br>`config/database.php:75`<br>`vendor/laravel/framework/config/database.php:57`<br>`vendor/laravel/framework/config/database.php:77` | No | Unix socket is inappropriate for private RDS TCP connection; keep unset. |
| `DB_SSLMODE` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:99` | No | PostgreSQL-only SSL mode, not MySQL/RDS TLS. |
| `DB_TRUST_SERVER_CERTIFICATE` | OPTIONAL | `config/database.php:114 (commented lookup)` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `DB_URL` | OPTIONAL | `config/database.php:37`<br>`config/database.php:49`<br>`config/database.php:69`<br>`config/database.php:89`<br>`config/database.php:104`<br>`vendor/laravel/framework/config/database.php:37`<br>`vendor/laravel/framework/config/database.php:51`<br>`vendor/laravel/framework/config/database.php:71`<br>`vendor/laravel/framework/config/database.php:91`<br>`vendor/laravel/framework/config/database.php:114` | No | Alternative database DSN; overrides individual DB settings. Current backup reads named connection fields rather than resolving DB_URL; omit for this deployment. |
| `DB_USERNAME` | REQUIRED FOR LAUNCH | `config/database.php:53`<br>`config/database.php:73`<br>`config/database.php:93`<br>`config/database.php:108`<br>`vendor/laravel/framework/config/database.php:55`<br>`vendor/laravel/framework/config/database.php:75`<br>`vendor/laravel/framework/config/database.php:95`<br>`vendor/laravel/framework/config/database.php:118` | Yes | Provision the application database account; do not use root. |
| `MYSQL_ATTR_SSL_CA` | REQUIRED FOR LAUNCH | `config/database.php:63`<br>`config/database.php:83`<br>`vendor/laravel/framework/config/database.php:65`<br>`vendor/laravel/framework/config/database.php:85` | No | Install the current public RDS CA bundle; consumed by PDO MySQL. |

### Filesystem/S3

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `AWS_ACCESS_KEY_ID` | OPTIONAL | `config/queue.php:66`<br>`config/cache.php:89`<br>`config/filesystems.php:61`<br>`config/filesystems.php:77`<br>`config/filesystems.php:94`<br>`config/filesystems.php:110`<br>`config/filesystems.php:126`<br>`config/services.php:26`<br>`vendor/laravel/framework/config/cache.php:94`<br>`vendor/laravel/framework/config/filesystems.php:52`<br>`vendor/laravel/framework/config/queue.php:58`<br>`vendor/laravel/framework/config/services.php:26` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_BUCKET` | REQUIRED FOR LAUNCH | `config/filesystems.php:64`<br>`config/filesystems.php:97`<br>`config/filesystems.php:113`<br>`vendor/laravel/framework/config/filesystems.php:55` | Yes | Actual private application/operations/archive/backup bucket. |
| `AWS_COMPETITIONS_ACCESS_KEY_ID` | OPTIONAL | `config/filesystems.php:94` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_COMPETITIONS_BUCKET` | REQUIRED FOR LAUNCH | `config/filesystems.php:97` | Yes | Actual competition origin bucket; database keys must match its prefixes. |
| `AWS_COMPETITIONS_DEFAULT_REGION` | OPTIONAL | `config/filesystems.php:96` | Yes | Override only if this bucket is in another region; absent inherits AWS_DEFAULT_REGION. |
| `AWS_COMPETITIONS_ENDPOINT` | OPTIONAL | `config/filesystems.php:99` | Yes | Alternate S3-compatible endpoint only; omit for AWS. |
| `AWS_COMPETITIONS_ROOT` | OPTIONAL | `config/downloads.php:30`<br>`config/filesystems.php:92` | Yes | Object-key prefix, not server path; review cutover and CloudFront mapping before changing. |
| `AWS_COMPETITIONS_SECRET_ACCESS_KEY` | OPTIONAL | `config/filesystems.php:95` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_COMPETITIONS_URL` | OPTIONAL | `config/filesystems.php:98` | Yes | Optional disk base URL; signed private delivery uses CloudFront signer config rather than public ACLs. |
| `AWS_COMPETITIONS_USE_PATH_STYLE_ENDPOINT` | OPTIONAL | `config/filesystems.php:100` | Yes | Override of global AWS addressing mode; normal AWS false. |
| `AWS_CONCERT_ACCESS_KEY_ID` | OPTIONAL | `config/filesystems.php:110` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_CONCERT_BUCKET` | REQUIRED FOR LAUNCH | `config/filesystems.php:113` | Yes | Actual main concert origin bucket. |
| `AWS_CONCERT_DEFAULT_REGION` | OPTIONAL | `config/filesystems.php:112` | Yes | Override only if this bucket is in another region; absent inherits AWS_DEFAULT_REGION. |
| `AWS_CONCERT_ENDPOINT` | OPTIONAL | `config/filesystems.php:115` | Yes | Alternate S3-compatible endpoint only; omit for AWS. |
| `AWS_CONCERT_LEGACY_ACCESS_KEY_ID` | OPTIONAL | `config/filesystems.php:126` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_CONCERT_LEGACY_BUCKET` | REQUIRED FOR LAUNCH | `config/filesystems.php:129` | Yes | Current dependency check probes this disk unconditionally, even if legacy rollout is deferred. |
| `AWS_CONCERT_LEGACY_DEFAULT_REGION` | OPTIONAL | `config/filesystems.php:128` | Yes | Override only if this bucket is in another region; absent inherits AWS_DEFAULT_REGION. |
| `AWS_CONCERT_LEGACY_ENDPOINT` | OPTIONAL | `config/filesystems.php:131` | Yes | Alternate S3-compatible endpoint only; omit for AWS. |
| `AWS_CONCERT_LEGACY_ROOT` | OPTIONAL | `config/downloads.php:32`<br>`config/filesystems.php:124` | Yes | Object-key prefix, not server path; review cutover and CloudFront mapping before changing. |
| `AWS_CONCERT_LEGACY_SECRET_ACCESS_KEY` | OPTIONAL | `config/filesystems.php:127` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_CONCERT_LEGACY_URL` | OPTIONAL | `config/filesystems.php:130` | Yes | Optional disk base URL; signed private delivery uses CloudFront signer config rather than public ACLs. |
| `AWS_CONCERT_LEGACY_USE_PATH_STYLE_ENDPOINT` | OPTIONAL | `config/filesystems.php:132` | Yes | Override of global AWS addressing mode; normal AWS false. |
| `AWS_CONCERT_ROOT` | OPTIONAL | `config/downloads.php:31`<br>`config/concerts.php:23`<br>`config/filesystems.php:108` | Yes | Object-key prefix, not server path; review cutover and CloudFront mapping before changing. |
| `AWS_CONCERT_SECRET_ACCESS_KEY` | OPTIONAL | `config/filesystems.php:111` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_CONCERT_URL` | OPTIONAL | `config/filesystems.php:114` | Yes | Optional disk base URL; signed private delivery uses CloudFront signer config rather than public ACLs. |
| `AWS_CONCERT_USE_PATH_STYLE_ENDPOINT` | OPTIONAL | `config/filesystems.php:116` | Yes | Override of global AWS addressing mode; normal AWS false. |
| `AWS_DEFAULT_REGION` | REQUIRED FOR LAUNCH | `config/queue.php:71`<br>`config/cache.php:91`<br>`config/filesystems.php:63`<br>`config/filesystems.php:79`<br>`config/filesystems.php:96`<br>`config/filesystems.php:112`<br>`config/filesystems.php:128`<br>`config/services.php:28`<br>`vendor/laravel/framework/config/cache.php:96`<br>`vendor/laravel/framework/config/filesystems.php:54`<br>`vendor/laravel/framework/config/queue.php:63`<br>`vendor/laravel/framework/config/services.php:28` | Yes | Confirm actual bucket/SES region; this global value also controls SES. |
| `AWS_EC2_METADATA_DISABLED` | OPTIONAL | `vendor/aws/aws-sdk-php/src/Credentials/CredentialProvider.php (SDK default chain)` | No | SDK control; do not set true when using the EC2 role provider. |
| `AWS_ENDPOINT` | OPTIONAL | `config/filesystems.php:66`<br>`config/filesystems.php:82`<br>`config/filesystems.php:99`<br>`config/filesystems.php:115`<br>`config/filesystems.php:131`<br>`vendor/laravel/framework/config/filesystems.php:57` | Yes | Only for alternate S3-compatible endpoints; omit entirely for AWS. |
| `AWS_PROFILE` | OPTIONAL | `vendor/aws/aws-sdk-php/src/Credentials/CredentialProvider.php (SDK default chain)` | No | SDK profile selection can supersede intended role access; leave unset on EC2. |
| `AWS_PUBLIC_UPLOADS_ACCESS_KEY_ID` | OPTIONAL | `config/filesystems.php:77` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_PUBLIC_UPLOADS_BUCKET` | REQUIRED FOR LAUNCH | `config/filesystems.php:80` | Yes | Actual private origin for browser-visible assets. |
| `AWS_PUBLIC_UPLOADS_DEFAULT_REGION` | OPTIONAL | `config/filesystems.php:79` | Yes | Override only if this bucket is in another region; absent inherits AWS_DEFAULT_REGION. |
| `AWS_PUBLIC_UPLOADS_ENDPOINT` | OPTIONAL | `config/filesystems.php:82` | Yes | Alternate S3-compatible endpoint only; omit for AWS. |
| `AWS_PUBLIC_UPLOADS_ROOT` | OPTIONAL | `config/filesystems.php:75` | Yes | Object-key prefix, not server path; review cutover and CloudFront mapping before changing. |
| `AWS_PUBLIC_UPLOADS_SECRET_ACCESS_KEY` | OPTIONAL | `config/filesystems.php:78` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_PUBLIC_UPLOADS_URL` | REQUIRED FOR LAUNCH | `config/filesystems.php:81` | Yes | Replace with public CDN base URL for logos/reference images; not a public S3 bucket URL. |
| `AWS_PUBLIC_UPLOADS_USE_PATH_STYLE_ENDPOINT` | OPTIONAL | `config/filesystems.php:83` | Yes | Override of global AWS addressing mode; normal AWS false. |
| `AWS_ROOT` | OPTIONAL | `config/downloads.php:29`<br>`config/filesystems.php:59` | Yes | Intentional object prefix, never a filesystem path. Empty preserves existing stored keys. |
| `AWS_SECRET_ACCESS_KEY` | OPTIONAL | `config/queue.php:67`<br>`config/cache.php:90`<br>`config/filesystems.php:62`<br>`config/filesystems.php:78`<br>`config/filesystems.php:95`<br>`config/filesystems.php:111`<br>`config/filesystems.php:127`<br>`config/services.php:27`<br>`vendor/laravel/framework/config/cache.php:95`<br>`vendor/laravel/framework/config/filesystems.php:53`<br>`vendor/laravel/framework/config/queue.php:59`<br>`vendor/laravel/framework/config/services.php:27` | Yes | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_SESSION_TOKEN` | OPTIONAL | `vendor/aws/aws-sdk-php/src/Credentials/CredentialProvider.php (SDK default chain)` | No | Static/temporary AWS credential override retained in existing code/SDK. Omitted from template: use EC2 instance role/default provider chain. Documentation only; assignment omitted. |
| `AWS_TEST_BUCKET` | DEVELOPMENT ONLY | `.env.example:210 (comment only, no source consumer)` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `AWS_TEST_URL` | DEVELOPMENT ONLY | `.env.example:211 (comment only, no source consumer)` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `AWS_URL` | OPTIONAL | `config/filesystems.php:65`<br>`config/filesystems.php:114`<br>`vendor/laravel/framework/config/filesystems.php:56` | Yes | Base URL for generic disk url(); private outputs use authenticated delivery, not a public S3 URL. |
| `AWS_USE_PATH_STYLE_ENDPOINT` | OPTIONAL | `config/filesystems.php:67`<br>`config/filesystems.php:83`<br>`config/filesystems.php:100`<br>`config/filesystems.php:116`<br>`config/filesystems.php:132`<br>`vendor/laravel/framework/config/filesystems.php:58` | Yes | Normal AWS S3 addressing; no custom endpoint needed. |
| `CONTACT_DIRECTORY_LOGO_DISK` | OPTIONAL | `config/uploads.php:5`<br>`config/contact-directory.php:8` | Yes | Compatibility fallback only when PUBLIC_UPLOAD_DISK is absent; not obsolete/deleted. |
| `CONVERSATION_ATTACHMENT_DISK` | OPTIONAL | `config/durable-storage.php:11` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `CUSTOMER_ARCHIVE_DISK` | OPTIONAL | `config/durable-storage.php:12` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `DURABLE_STORAGE_DISK` | REQUIRED FOR LAUNCH | `config/durable-storage.php:7`<br>`config/durable-storage.php:8`<br>`config/durable-storage.php:9`<br>`config/durable-storage.php:10`<br>`config/durable-storage.php:11`<br>`config/durable-storage.php:12` | Yes | Default originals/derivatives/watermarks/publicity/attachments/archives are private S3. |
| `FILESYSTEM_DISK` | REQUIRED FOR LAUNCH | `config/filesystems.php:20`<br>`vendor/laravel/framework/config/filesystems.php:16` | Yes | Default durable private store; not local disk. |
| `MEDIA_DERIVATIVE_DISK` | OPTIONAL | `config/durable-storage.php:8` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `MEDIA_WATERMARK_DISK` | OPTIONAL | `config/durable-storage.php:9` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `OPERATIONS_FILESYSTEM_DISK` | REQUIRED FOR LAUNCH | `config/operations.php:4` | Yes | Private operational files, invoices, crew photos and retained PDFs. |
| `PHOTO_ORIGINAL_DISK` | OPTIONAL | `config/durable-storage.php:7` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `PUBLICITY_STORAGE_DISK` | OPTIONAL | `config/durable-storage.php:10` | No | Per-duty override only; omitted inherits DURABLE_STORAGE_DISK. Changing it does not migrate recorded local disk references. |
| `PUBLIC_UPLOAD_DISK` | REQUIRED FOR LAUNCH | `config/uploads.php:5`<br>`config/contact-directory.php:8` | Yes | Browser-visible logos/reference images; bucket stays private behind public CDN behavior. |

### CloudFront

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `CLOUDFRONT_CONCERT_COOKIE_DOMAIN` | REQUIRED FOR LAUNCH | `config/concerts.php:30` | Yes | Replace with the approved shared parent domain of app/media hosts. A sibling media hostname cannot be set as a cookie domain by the app origin. |
| `CLOUDFRONT_CONCERT_COOKIE_PATH` | OPTIONAL | `config/concerts.php:31` | Yes | Signed-cookie path scope. |
| `CLOUDFRONT_CONCERT_COOKIE_SAME_SITE` | OPTIONAL | `config/concerts.php:33` | Yes | Use same-site app/media domains; cross-site None requires HTTPS and browser support. |
| `CLOUDFRONT_CONCERT_COOKIE_SECURE` | REQUIRED FOR LAUNCH | `config/concerts.php:32` | Yes | Signed playback cookies must be HTTPS-only. |
| `CLOUDFRONT_CONCERT_DOMAIN` | REQUIRED FOR LAUNCH | `config/concerts.php:22` | Yes | Hostname only, no https:// or slash; currently required by dependency check. |
| `CLOUDFRONT_CONCERT_KEY_PAIR_ID` | REQUIRED FOR LAUNCH | `config/concerts.php:24` | Yes | Provision the trusted CloudFront public-key ID for signed delivery. |
| `CLOUDFRONT_CONCERT_PATH_PREFIX` | OPTIONAL | `config/concerts.php:23` | No | Viewer prefix; default inherits AWS_CONCERT_ROOT. Avoid duplicating CloudFront origin path. |
| `CLOUDFRONT_CONCERT_PRIVATE_KEY` | OPTIONAL | `config/concerts.php:25` | Yes | Inline PEM alternative; omit and provision file path instead. Never commit key material. |
| `CLOUDFRONT_CONCERT_PRIVATE_KEY_PATH` | REQUIRED FOR LAUNCH | `config/concerts.php:26` | Yes | Relative to Laravel storage_path, not an absolute path. Provision file privately outside Git. |
| `DOWNLOAD_CLOUDFRONT_COMPETITIONS_PATH` | OPTIONAL | `config/downloads.php:30` | No | Default inherits the corresponding S3 root; set intentionally only after matching distribution behaviors/origin paths. |
| `DOWNLOAD_CLOUDFRONT_CONCERTS_PATH` | OPTIONAL | `config/downloads.php:31` | No | Default inherits the corresponding S3 root; set intentionally only after matching distribution behaviors/origin paths. |
| `DOWNLOAD_CLOUDFRONT_DEFAULT_PATH` | OPTIONAL | `config/downloads.php:29` | No | Default inherits the corresponding S3 root; set intentionally only after matching distribution behaviors/origin paths. |
| `DOWNLOAD_CLOUDFRONT_DOMAIN` | REQUIRED FOR SPECIFIC FEATURE | `config/downloads.php:36` | Yes | Hostname only; required to choose CloudFront for tracked downloads instead of the supported S3 signed fallback. |
| `DOWNLOAD_CLOUDFRONT_KEY_PAIR_ID` | REQUIRED FOR SPECIFIC FEATURE | `config/downloads.php:37` | Yes | Trusted CloudFront public-key ID for tracked download redirects. |
| `DOWNLOAD_CLOUDFRONT_LEGACY_PATH` | OPTIONAL | `config/downloads.php:32` | No | Default inherits the corresponding S3 root; set intentionally only after matching distribution behaviors/origin paths. |
| `DOWNLOAD_CLOUDFRONT_PRIVATE_KEY` | OPTIONAL | `config/downloads.php:38` | Yes | Inline PEM alternative; keep omitted when using runtime file. |
| `DOWNLOAD_CLOUDFRONT_PRIVATE_KEY_PATH` | REQUIRED FOR SPECIFIC FEATURE | `config/downloads.php:39` | Yes | Absolute readable runtime path (unlike the concert relative path). Provision the file privately. |

### Mail/SES

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `MAIL_EHLO_DOMAIN` | OPTIONAL | `config/mail.php:49`<br>`vendor/laravel/framework/config/mail.php:49` | No | SMTP-only EHLO; omitted with SES API. |
| `MAIL_FROM_ADDRESS` | REQUIRED FOR LAUNCH | `config/mail.php:114`<br>`vendor/laravel/framework/config/mail.php:114` | Yes | Replace with an SES-verified production sender identity. |
| `MAIL_FROM_NAME` | REQUIRED FOR LAUNCH | `config/mail.php:115`<br>`vendor/laravel/framework/config/mail.php:115` | Yes | Approved public sender name. |
| `MAIL_HOST` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:44`<br>`vendor/laravel/framework/config/mail.php:44` | Yes | Regional SES SMTP endpoint or other provider, only with MAIL_MAILER=smtp. |
| `MAIL_LOG_CHANNEL` | DEVELOPMENT ONLY | `config/mail.php:75`<br>`vendor/laravel/framework/config/mail.php:75` | No | Fictional-data/local email debugging only; production uses real outbound mail. |
| `MAIL_MAILER` | REQUIRED FOR LAUNCH | `config/mail.php:17`<br>`vendor/laravel/framework/config/mail.php:17` | Yes | Use existing SES API transport with EC2 IAM role; SMTP settings are not needed. |
| `MAIL_MARKDOWN_THEME` | OPTIONAL | `vendor/laravel/framework/config/mail.php:130` | No | Inherited Laravel Markdown email theme. |
| `MAIL_PASSWORD` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:47`<br>`vendor/laravel/framework/config/mail.php:47` | Yes | SMTP provider password; SES SMTP credentials are separate from role API access. |
| `MAIL_PORT` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:45`<br>`vendor/laravel/framework/config/mail.php:45` | Yes | SMTP STARTTLS submission port, not used by SES API. |
| `MAIL_SCHEME` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:42`<br>`vendor/laravel/framework/config/mail.php:42` | Yes | SMTP alternative: use smtp with STARTTLS/587 or smtps/465; MAIL_MAILER must be smtp. |
| `MAIL_SENDMAIL_PATH` | OPTIONAL | `config/mail.php:70`<br>`vendor/laravel/framework/config/mail.php:70` | No | Sendmail-only alternative, unused by SES API. |
| `MAIL_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:43`<br>`vendor/laravel/framework/config/mail.php:43` | No | Alternative SMTP DSN; omit to use separate settings, never commit credentials in a URL. |
| `MAIL_USERNAME` | REQUIRED FOR SPECIFIC FEATURE | `config/mail.php:46`<br>`vendor/laravel/framework/config/mail.php:46` | Yes | SMTP provider username; SES API role access does not require it. |
| `POSTMARK_API_KEY` | REQUIRED FOR SPECIFIC FEATURE | `config/services.php:18` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `POSTMARK_MESSAGE_STREAM_ID` | OPTIONAL | `config/mail.php:58 (commented lookup)` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `POSTMARK_TOKEN` | OPTIONAL | `vendor/laravel/framework/config/services.php:18` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `RESEND_API_KEY` | REQUIRED FOR SPECIFIC FEATURE | `config/services.php:22` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `RESEND_KEY` | OPTIONAL | `vendor/laravel/framework/config/services.php:22` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |

### Queues

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `BEANSTALKD_QUEUE` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:58`<br>`vendor/laravel/framework/config/queue.php:50` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `BEANSTALKD_QUEUE_HOST` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:57`<br>`vendor/laravel/framework/config/queue.php:49` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `BEANSTALKD_QUEUE_RETRY_AFTER` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:59`<br>`vendor/laravel/framework/config/queue.php:51` | No | Only for this alternate general queue backend; retry_after must exceed the 900-second archive timeout. |
| `DB_QUEUE` | REQUIRED FOR LAUNCH | `config/queue.php:50`<br>`vendor/laravel/framework/config/queue.php:42` | Yes | Must match the supplied general systemd worker queue. |
| `DB_QUEUE_CONNECTION` | OPTIONAL | `config/queue.php:48`<br>`vendor/laravel/framework/config/queue.php:40` | No | Laravel DB connection name, not host/schema. Omit to use default MySQL connection. |
| `DB_QUEUE_RETRY_AFTER` | REQUIRED FOR LAUNCH | `config/queue.php:51`<br>`vendor/laravel/framework/config/queue.php:43` | Yes | Reservation must exceed archive job timeout of 900 seconds. |
| `DB_QUEUE_TABLE` | OPTIONAL | `config/queue.php:49`<br>`vendor/laravel/framework/config/queue.php:41` | No | General queue table; programmes connection hard-codes jobs. |
| `QUEUE_CONNECTION` | REQUIRED FOR LAUNCH | `config/queue.php:16`<br>`vendor/laravel/framework/config/queue.php:16` | Yes | Persistent default jobs on RDS; dedicated programmes connection is separate/hard-coded. |
| `QUEUE_FAILED_DRIVER` | REQUIRED FOR LAUNCH | `config/queue.php:140`<br>`vendor/laravel/framework/config/queue.php:127` | No | Persist failed jobs in the migrated failed_jobs table. |
| `SQS_OVERFLOW_ENABLED` | OPTIONAL | `vendor/laravel/framework/config/queue.php:66` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `SQS_OVERFLOW_FLUSH_ON_CLEAR` | OPTIONAL | `vendor/laravel/framework/config/queue.php:70` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `SQS_OVERFLOW_STORE` | OPTIONAL | `vendor/laravel/framework/config/queue.php:67` | No | Framework/commented lookup is overridden or inactive in this repository; see audit findings. Documented only, no template assignment. Documentation only; assignment omitted. |
| `SQS_PREFIX` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:68`<br>`vendor/laravel/framework/config/queue.php:60` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `SQS_QUEUE` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:69`<br>`vendor/laravel/framework/config/queue.php:61` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `SQS_SUFFIX` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:70`<br>`vendor/laravel/framework/config/queue.php:62` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |

### Sessions

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `SESSION_CONNECTION` | OPTIONAL | `config/session.php:76`<br>`vendor/laravel/framework/config/session.php:76` | No | Laravel DB connection name; omit to use default MySQL. |
| `SESSION_COOKIE` | OPTIONAL | `config/session.php:130`<br>`vendor/laravel/framework/config/session.php:130` | No | Optional distinct cookie name if sharing domains. |
| `SESSION_DOMAIN` | OPTIONAL | `config/session.php:159`<br>`vendor/laravel/framework/config/session.php:159` | Yes | Host-only session cookie; signed media cookies have their separate scope. |
| `SESSION_DRIVER` | REQUIRED FOR LAUNCH | `config/session.php:21`<br>`vendor/laravel/framework/config/session.php:21` | Yes | Shared sessions on RDS, not local files. |
| `SESSION_ENCRYPT` | REQUIRED FOR LAUNCH | `config/session.php:50`<br>`vendor/laravel/framework/config/session.php:50` | Yes | Required by production validation. |
| `SESSION_EXPIRE_ON_CLOSE` | OPTIONAL | `config/session.php:37`<br>`vendor/laravel/framework/config/session.php:37` | No | Session cookie lifetime behavior. |
| `SESSION_HTTP_ONLY` | REQUIRED FOR LAUNCH | `config/session.php:185`<br>`vendor/laravel/framework/config/session.php:185` | Yes | Required by production validation. |
| `SESSION_LIFETIME` | OPTIONAL | `config/session.php:35`<br>`vendor/laravel/framework/config/session.php:35` | Yes | Session lifetime in minutes. |
| `SESSION_PARTITIONED_COOKIE` | OPTIONAL | `config/session.php:215`<br>`vendor/laravel/framework/config/session.php:215` | No | Only for a reviewed cross-site context requiring Secure and SameSite=None. |
| `SESSION_PATH` | OPTIONAL | `config/session.php:146`<br>`vendor/laravel/framework/config/session.php:146` | Yes | Session cookie path. |
| `SESSION_SAME_SITE` | OPTIONAL | `config/session.php:202`<br>`vendor/laravel/framework/config/session.php:202` | Yes | Baseline first-party web flow. |
| `SESSION_SECURE_COOKIE` | REQUIRED FOR LAUNCH | `config/session.php:172`<br>`vendor/laravel/framework/config/session.php:172` | Yes | Required by production validation; verify HTTPS/proxy handling. |
| `SESSION_STORE` | OPTIONAL | `config/session.php:104`<br>`vendor/laravel/framework/config/session.php:104` | No | Only for cache-backed sessions; omitted for database sessions. |
| `SESSION_TABLE` | OPTIONAL | `config/session.php:89`<br>`vendor/laravel/framework/config/session.php:89` | No | Existing database sessions table. |

### Cache

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `CACHE_PREFIX` | REQUIRED FOR LAUNCH | `config/cache.php:121`<br>`vendor/laravel/framework/config/cache.php:126` | Yes | Use an application/environment-specific namespace on shared database cache tables. |
| `CACHE_STORAGE_DISK` | OPTIONAL | `config/cache.php:58`<br>`vendor/laravel/framework/config/cache.php:63` | No | Inherited/alternative cache backend setting; not used with CACHE_STORE=database and not accepted as shared production cache by validator. |
| `CACHE_STORAGE_PATH` | OPTIONAL | `config/cache.php:59`<br>`vendor/laravel/framework/config/cache.php:64` | No | Inherited/alternative cache backend setting; not used with CACHE_STORE=database and not accepted as shared production cache by validator. |
| `CACHE_STORE` | REQUIRED FOR LAUNCH | `config/cache.php:18`<br>`vendor/laravel/framework/config/cache.php:18` | Yes | Shared cache/atomic locks for scheduler, archive deduplication and queue restart signals. |
| `DB_CACHE_CONNECTION` | OPTIONAL | `config/cache.php:44`<br>`vendor/laravel/framework/config/cache.php:49` | No | Omit to share default RDS connection. |
| `DB_CACHE_LOCK_CONNECTION` | OPTIONAL | `config/cache.php:46`<br>`vendor/laravel/framework/config/cache.php:51` | No | Omit to use cache connection for atomic locks. |
| `DB_CACHE_LOCK_TABLE` | OPTIONAL | `config/cache.php:47`<br>`vendor/laravel/framework/config/cache.php:52` | No | Atomic lock table from migrations. |
| `DB_CACHE_TABLE` | OPTIONAL | `config/cache.php:45`<br>`vendor/laravel/framework/config/cache.php:50` | No | Database cache table from migrations. |
| `DYNAMODB_CACHE_TABLE` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:92`<br>`vendor/laravel/framework/config/cache.php:97` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `DYNAMODB_ENDPOINT` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:93`<br>`vendor/laravel/framework/config/cache.php:98` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `MEMCACHED_HOST` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:74`<br>`vendor/laravel/framework/config/cache.php:79` | Yes | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `MEMCACHED_PASSWORD` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:67`<br>`vendor/laravel/framework/config/cache.php:72` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `MEMCACHED_PERSISTENT_ID` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:64`<br>`vendor/laravel/framework/config/cache.php:69` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `MEMCACHED_PORT` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:75`<br>`vendor/laravel/framework/config/cache.php:80` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `MEMCACHED_USERNAME` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:66`<br>`vendor/laravel/framework/config/cache.php:71` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_BACKOFF_ALGORITHM` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:164`<br>`config/database.php:177`<br>`vendor/laravel/framework/config/database.php:174`<br>`vendor/laravel/framework/config/database.php:187` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_BACKOFF_BASE` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:165`<br>`config/database.php:178`<br>`vendor/laravel/framework/config/database.php:175`<br>`vendor/laravel/framework/config/database.php:188` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_BACKOFF_CAP` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:166`<br>`config/database.php:179`<br>`vendor/laravel/framework/config/database.php:176`<br>`vendor/laravel/framework/config/database.php:189` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_CACHE_CONNECTION` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:83`<br>`vendor/laravel/framework/config/cache.php:88` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_CACHE_DB` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:175`<br>`vendor/laravel/framework/config/database.php:185` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_CACHE_LOCK_CONNECTION` | REQUIRED FOR SPECIFIC FEATURE | `config/cache.php:84`<br>`vendor/laravel/framework/config/cache.php:89` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_COMMAND_RETRIES` | OPTIONAL | `vendor/laravel/framework/config/database.php:182`<br>`vendor/laravel/framework/config/database.php:196` | No | Redis command retries when Redis is selected. |
| `REDIS_CLIENT` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:148`<br>`vendor/laravel/framework/config/database.php:158` | Yes | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_CLUSTER` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:151`<br>`vendor/laravel/framework/config/database.php:161` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_DB` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:162`<br>`vendor/laravel/framework/config/database.php:172` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_HOST` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:158`<br>`config/database.php:171`<br>`vendor/laravel/framework/config/database.php:168`<br>`vendor/laravel/framework/config/database.php:181` | Yes | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_MAX_RETRIES` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:163`<br>`config/database.php:176`<br>`vendor/laravel/framework/config/database.php:173`<br>`vendor/laravel/framework/config/database.php:186` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_PASSWORD` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:160`<br>`config/database.php:173`<br>`vendor/laravel/framework/config/database.php:170`<br>`vendor/laravel/framework/config/database.php:183` | Yes | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_PERSISTENT` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:153`<br>`vendor/laravel/framework/config/database.php:163` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_PORT` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:161`<br>`config/database.php:174`<br>`vendor/laravel/framework/config/database.php:171`<br>`vendor/laravel/framework/config/database.php:184` | Yes | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_PREFIX` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:152`<br>`vendor/laravel/framework/config/database.php:162` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_QUEUE` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:78`<br>`vendor/laravel/framework/config/queue.php:77` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_QUEUE_CONNECTION` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:77`<br>`vendor/laravel/framework/config/queue.php:76` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_QUEUE_RETRY_AFTER` | REQUIRED FOR SPECIFIC FEATURE | `config/queue.php:79`<br>`vendor/laravel/framework/config/queue.php:78` | No | Only for this alternate general queue backend; retry_after must exceed the 900-second archive timeout. |
| `REDIS_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:157`<br>`config/database.php:170`<br>`vendor/laravel/framework/config/database.php:167`<br>`vendor/laravel/framework/config/database.php:180` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REDIS_USERNAME` | REQUIRED FOR SPECIFIC FEATURE | `config/database.php:159`<br>`config/database.php:172`<br>`vendor/laravel/framework/config/database.php:169`<br>`vendor/laravel/framework/config/database.php:182` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `SESSION_CACHE_KEY` | OPTIONAL | `vendor/laravel/framework/config/cache.php:44` | No | Inherited/alternative cache backend setting; not used with CACHE_STORE=database and not accepted as shared production cache by validator. |

### Payments

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `BRAINTREE_AUD_MERCHANT_ACCOUNT_ID` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:11` | No | Approved AUD merchant account; required by StudioInvoiceGateway mode selection. |
| `BRAINTREE_ENVIRONMENT` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:6` | No | Live studio card payments; do not use sandbox for live invoices. |
| `BRAINTREE_MERCHANT_ID` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:7` | No | Braintree live merchant identifier for studio invoices. |
| `BRAINTREE_PRIVATE_KEY` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:9` | No | Braintree secret API key, supplied privately by the provider. |
| `BRAINTREE_PUBLIC_KEY` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:8` | No | Braintree API public key for studio invoices, supplied by the provider. |
| `PAYMENT_DRIVER` | REQUIRED FOR SPECIFIC FEATURE | `config/payments.php:4` | Yes | Customer checkout remains disabled in production regardless of other driver values: AppServiceProvider has no live customer PaymentGateway. |
| `STUDIO_PAYMENT_DRIVER` | REQUIRED FOR SPECIFIC FEATURE | `config/studio-billing.php:4` | No | Set braintree only after provisioning and rehearsing studio invoice card payments. Fake is local/testing only. |

### Google Maps/Places

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `GOOGLE_MAPS_BROWSER_KEY` | REQUIRED FOR SPECIFIC FEATURE | `config/services.php:39` | Yes | Browser-visible Google key restricted to production referrers/APIs; required for browser maps/autocomplete. |
| `GOOGLE_MAPS_SERVER_KEY` | REQUIRED FOR LAUNCH | `config/services.php:40` | Yes | Current production validator requires this for mobile address search even when the feature is deferred. |

### Push notifications

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `MOBILE_LATEST_VERSION` | OPTIONAL | `config/mobile.php:6` | Yes | Mobile API release/maintenance metadata; does not configure APNs/FCM. |
| `MOBILE_MAINTENANCE` | OPTIONAL | `config/mobile.php:7` | Yes | Mobile API release/maintenance metadata; does not configure APNs/FCM. |
| `MOBILE_MINIMUM_SUPPORTED_VERSION` | OPTIONAL | `config/mobile.php:5` | Yes | Mobile API release/maintenance metadata; does not configure APNs/FCM. |
| `MOBILE_PRIVACY_URL` | REQUIRED FOR LAUNCH | `config/mobile.php:9` | Yes | Replace with actual published HTTPS privacy page; validator requires it. |
| `MOBILE_PUSH_GATEWAY_TOKEN` | REQUIRED FOR LAUNCH | `config/mobile.php:13` | Yes | Current validator requires gateway authentication; provision privately. |
| `MOBILE_PUSH_GATEWAY_URL` | REQUIRED FOR LAUNCH | `config/mobile.php:12` | Yes | Current validator requires a real HTTPS gateway endpoint; APNs/FCM gateway is external to this repo. |
| `MOBILE_SUPPORT_URL` | REQUIRED FOR LAUNCH | `config/mobile.php:8` | Yes | Replace with the actual published HTTPS support page; validator requires it. |
| `MOBILE_TOKEN_EXPIRATION` | REQUIRED FOR LAUNCH | `config/security.php:4` | Yes | Production validator requires 1..43200 minutes. |

### Malware scanning

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `UPLOAD_GUARDDUTY_PLAN_ARN` | REQUIRED FOR LAUNCH | `config/guardduty.php:4` | Yes | S3 malware protection plan ARN covering the physical intake prefix. |
| `UPLOAD_GUARDDUTY_QUEUE_URL` | REQUIRED FOR LAUNCH | `config/guardduty.php:5` | Yes | Dedicated regional SQS results queue in the plan account. |
| `UPLOAD_MALWARE_SCAN_ENABLED` | REQUIRED FOR LAUNCH | `config/operations.php:6` | Yes | Must be true for production and restricted trials. |
| `UPLOAD_MALWARE_SCAN_TIMEOUT_SECONDS` | OPTIONAL | `config/operations.php:7` | Yes | Maximum GuardDuty verdict wait per attempt in seconds. |

### Media processing

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `COMPETITION_MEDIA_DISK` | OPTIONAL | `config/media.php:5` | Yes | Competition media disk. |
| `CONCERT_DOWNLOAD_RATE_LIMIT_PER_MINUTE` | OPTIONAL | `config/concerts.php:9` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `CONCERT_MEDIA_RATE_LIMIT_PER_MINUTE` | OPTIONAL | `config/concerts.php:8` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `CONCERT_PLAYBACK_RATE_LIMIT_PER_MINUTE` | OPTIONAL | `config/concerts.php:7` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `CONCERT_PLAYBACK_SIGNED_URL_TTL_MINUTES` | OPTIONAL | `config/concerts.php:19` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `CUSTOMER_ARCHIVE_QUEUE_THRESHOLD_BYTES` | OPTIONAL | `config/durable-storage.php:15` | Yes | 50 MiB estimated source bytes; larger customer ZIPs use persistent queue. |
| `DOWNLOAD_ACCESS_RETENTION_DAYS` | OPTIONAL | `config/downloads.php:24` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `DOWNLOAD_ALLOWED_DISKS` | OPTIONAL | `config/downloads.php:17` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `DOWNLOAD_DEFAULT_DISK` | OPTIONAL | `config/downloads.php:20` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `DOWNLOAD_SIGNED_URL_TTL_MINUTES` | OPTIONAL | `config/downloads.php:22` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_LEGACY_DISK` | OPTIONAL | `config/media.php:6` | Yes | Legacy concert media disk; current dependency probe still uses this named disk. |
| `MEDIA_LEGACY_PAGE_SIZE` | OPTIONAL | `config/media.php:19` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_BATCH_BYTES` | OPTIONAL | `config/media.php:12` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_FILES_PER_BATCH` | OPTIONAL | `config/media.php:10` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_HLS_OBJECTS` | OPTIONAL | `config/media.php:17` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_HLS_VARIANTS` | OPTIONAL | `config/media.php:18` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_MANIFEST_BYTES` | OPTIONAL | `config/media.php:16` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_OBJECT_BYTES` | OPTIONAL | `config/media.php:13` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_PARTS_PER_REQUEST` | OPTIONAL | `config/media.php:15` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MAX_SINGLE_UPLOAD_BYTES` | OPTIONAL | `config/media.php:11` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_MULTIPART_PART_SIZE_BYTES` | OPTIONAL | `config/media.php:14` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_OBJECT_REF_TTL_MINUTES` | OPTIONAL | `config/media.php:9` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_TEMPORARY_DIRECTORY` | OPTIONAL | `config/durable-storage.php:14` | No | Local scratch only. Defaults to storage/framework/media-processing when omitted. |
| `MEDIA_UPLOAD_DISK` | OPTIONAL | `config/media.php:4` | Yes | Main concert media disk. |
| `MEDIA_UPLOAD_RECORD_TTL_HOURS` | OPTIONAL | `config/media.php:8` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `MEDIA_UPLOAD_URL_TTL_MINUTES` | OPTIONAL | `config/media.php:7` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `PROGRAMME_PHOTO_UPLOADS_ENABLED` | REQUIRED FOR SPECIFIC FEATURE | `config/programme-media.php:6` | No | Explicit production opt-in after durable-file cutover/rehearsal. Set true to enable photo-transfer endpoints; default production false. |
| `PUBLIC_CATALOGUE_CONCERT_LIMIT` | OPTIONAL | `config/concerts.php:15` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `PUBLIC_CATALOGUE_RATE_LIMIT_PER_MINUTE` | OPTIONAL | `config/concerts.php:13` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |
| `PUBLIC_CATALOGUE_STUDIO_LIMIT` | OPTIONAL | `config/concerts.php:14` | Yes | Current configured media limit/TTL/disk policy; tune with matching client, worker and storage policies. |

### Logging/monitoring

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `LOG_CHANNEL` | REQUIRED FOR LAUNCH | `config/logging.php:21`<br>`vendor/laravel/framework/config/logging.php:21` | Yes | Retain application logs with rotation; production validator rejects null logs. |
| `LOG_DAILY_DAYS` | OPTIONAL | `config/logging.php:72`<br>`vendor/laravel/framework/config/logging.php:72` | No | Laravel local log rotation; external log custody configured separately. |
| `LOG_DEPRECATIONS_CHANNEL` | OPTIONAL | `config/logging.php:35`<br>`vendor/laravel/framework/config/logging.php:35` | Yes | Optional separate deprecation channel. |
| `LOG_DEPRECATIONS_TRACE` | OPTIONAL | `config/logging.php:36`<br>`vendor/laravel/framework/config/logging.php:36` | No | Keep traces disabled unless explicitly investigating. |
| `LOG_LEVEL` | REQUIRED FOR LAUNCH | `config/logging.php:64`<br>`config/logging.php:71`<br>`config/logging.php:81`<br>`config/logging.php:87`<br>`config/logging.php:99`<br>`config/logging.php:110`<br>`config/logging.php:117`<br>`vendor/laravel/framework/config/logging.php:64`<br>`vendor/laravel/framework/config/logging.php:71`<br>`vendor/laravel/framework/config/logging.php:81`<br>`vendor/laravel/framework/config/logging.php:87`<br>`vendor/laravel/framework/config/logging.php:99`<br>`vendor/laravel/framework/config/logging.php:110`<br>`vendor/laravel/framework/config/logging.php:117` | Yes | Production validator rejects debug-level logging. |
| `LOG_PAPERTRAIL_HANDLER` | OPTIONAL | `config/logging.php:88`<br>`vendor/laravel/framework/config/logging.php:88` | No | Papertrail handler override; only when selected. |
| `LOG_SLACK_EMOJI` | OPTIONAL | `config/logging.php:80`<br>`vendor/laravel/framework/config/logging.php:80` | No | Slack log notification emoji. |
| `LOG_SLACK_USERNAME` | OPTIONAL | `config/logging.php:79`<br>`vendor/laravel/framework/config/logging.php:79` | No | Slack log notification display name. |
| `LOG_SLACK_WEBHOOK_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/logging.php:78`<br>`vendor/laravel/framework/config/logging.php:78` | No | Optional log-alert delivery; distinct from Slack bot notifications. |
| `LOG_STACK` | OPTIONAL | `config/logging.php:57`<br>`vendor/laravel/framework/config/logging.php:57` | Yes | Only relevant when LOG_CHANNEL=stack. |
| `LOG_STDERR_FORMATTER` | OPTIONAL | `config/logging.php:104`<br>`vendor/laravel/framework/config/logging.php:104` | No | Optional formatter class for stderr channel. |
| `LOG_SYSLOG_FACILITY` | OPTIONAL | `config/logging.php:111`<br>`vendor/laravel/framework/config/logging.php:111` | No | LOG_USER numeric facility, only for syslog channel. |
| `PAPERTRAIL_PORT` | REQUIRED FOR SPECIFIC FEATURE | `config/logging.php:91`<br>`config/logging.php:92`<br>`vendor/laravel/framework/config/logging.php:91`<br>`vendor/laravel/framework/config/logging.php:92` | No | External syslog endpoint port, only when selected. |
| `PAPERTRAIL_URL` | REQUIRED FOR SPECIFIC FEATURE | `config/logging.php:90`<br>`config/logging.php:92`<br>`vendor/laravel/framework/config/logging.php:90`<br>`vendor/laravel/framework/config/logging.php:92` | No | External Papertrail/syslog endpoint hostname, only when selected. |

### Backup/recovery

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `DATABASE_BACKUP_PROVIDER` | REQUIRED FOR LAUNCH | `config/backups.php:5` | Yes | `rds` for externally managed automated recovery; `application` retains logical backups. This declaration does not verify AWS recovery settings. |
| `DATABASE_BACKUP_DIRECTORY` | OPTIONAL | `config/backups.php:9` | Yes | Local-development/local-disk output only; S3 backups use UUID media scratch and prefix instead. |
| `DATABASE_BACKUP_DISK` | REQUIRED FOR SPECIFIC FEATURE | `config/backups.php:7` | Yes | Application logical backups only: private S3 archive and manifest storage. |
| `DATABASE_BACKUP_DUMP_BINARY` | REQUIRED FOR SPECIFIC FEATURE | `config/backups.php:11` | Yes | Logical backups only: install reviewed TLS/GTID-aware wrapper from deploy/production. |
| `DATABASE_BACKUP_ENABLED` | REQUIRED FOR LAUNCH | `config/backups.php:6` | Yes | False for the RDS provider; true only for application-managed logical backups. |
| `DATABASE_BACKUP_PREFIX` | REQUIRED FOR SPECIFIC FEATURE | `config/backups.php:8` | Yes | Object prefix in the private backup disk; confirm approved retention/custody. |
| `DATABASE_BACKUP_RETENTION_DAYS` | REQUIRED FOR SPECIFIC FEATURE | `config/backups.php:10` | Yes | Positive value required. This setting does NOT delete/prune remote S3 objects. |
| `DATABASE_BACKUP_SCHEDULE_TIME` | REQUIRED FOR SPECIFIC FEATURE | `config/backups.php:13` | Yes | Daily HH:MM in APP_TIMEZONE; minute scheduler and atomic locks required. |
| `DATABASE_BACKUP_TIMEOUT_SECONDS` | OPTIONAL | `config/backups.php:12` | Yes | Dump subprocess deadline, seconds. |

### Other external integrations

| Variable | Classification | Source references | In `.env.example` | Production use |
| --- | --- | --- | --- | --- |
| `ABLY_KEY` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:69` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `API_IDEMPOTENCY_RETENTION_HOURS` | OPTIONAL | `config/security.php:5` | Yes | Shared stored idempotency response retention. |
| `IMAGE_DRIVER` | OPTIONAL | `vendor/laravel/framework/config/images.php:18` | No | Framework image driver. Media processing still requires GD. |
| `BROADCAST_CONNECTION` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:18` | Yes | Inherited broadcasting backend. No application broadcast consumer found; a backend alone does not enable realtime features. |
| `CHROME_PATH` | DEVELOPMENT ONLY | `scripts/help-screenshots/capture.mjs:6` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `CI` | DEVELOPMENT ONLY | `playwright.config.js:10` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `COMPOSE_PROJECT_NAME` | DEVELOPMENT ONLY | `compose.yaml (Docker Compose)` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `DEBIAN_FRONTEND` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:13` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `DEPLOY_HEALTHCHECK_URL` | REQUIRED FOR LAUNCH | `config/deployment.php:6` | Yes | Actual APP_URL host, HTTPS /up, no redirect. |
| `FORWARD_DB_PORT` | DEVELOPMENT ONLY | `compose.yaml:33` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `FORWARD_MAILPIT_DASHBOARD_PORT` | DEVELOPMENT ONLY | `compose.yaml:74` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `FORWARD_MAILPIT_PORT` | DEVELOPMENT ONLY | `compose.yaml:73` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `FORWARD_REDIS_PORT` | DEVELOPMENT ONLY | `compose.yaml:58` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `HELP_BASE_URL` | DEVELOPMENT ONLY | `scripts/help-screenshots/capture.mjs:4` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `IGNITION_LOCAL_SITES_PATH` | DEVELOPMENT ONLY | `compose.yaml:19` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `INVOICE_LAYOUT_PREVIEW` | DEVELOPMENT ONLY | `tests/Feature/Timesheets/InvoicePrintLayoutTest.php:39` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `LANG` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:15` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `LARAVEL_SAIL` | DEVELOPMENT ONLY | `compose.yaml:16` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `LOCAL_MAILPIT_URL` | DEVELOPMENT ONLY | `config/services.php:43` | Yes | Fictional-data/local email debugging only; production uses real outbound mail. |
| `MYSQL_ALLOW_EMPTY_PASSWORD` | DEVELOPMENT ONLY | `compose.yaml:40` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_CLIENT` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:7` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_DATABASE` | DEVELOPMENT ONLY | `compose.yaml:37` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_EXTRA_OPTIONS` | DEVELOPMENT ONLY | `compose.yaml:41` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_PASSWORD` | DEVELOPMENT ONLY | `compose.yaml:39` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_ROOT_HOST` | DEVELOPMENT ONLY | `compose.yaml:36` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_ROOT_PASSWORD` | DEVELOPMENT ONLY | `compose.yaml:35` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MYSQL_USER` | DEVELOPMENT ONLY | `compose.yaml:38` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `NODE_VERSION` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:6` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `OPERATIONS_EXTERNAL_RESOURCE_HOSTS` | OPTIONAL | `config/operations.php:13` | No | Comma-separated approved hostnames for external operational links; empty rejects them. |
| `PHP_CLI_SERVER_WORKERS` | DEVELOPMENT ONLY | `vendor/laravel/framework/src/Illuminate/Foundation/Console/ServeCommand.php` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `PHP_EXTENSIONS` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:9` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `PLAYWRIGHT_BROWSERS_PATH` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:18` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `POSTGRES_VERSION` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:8` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `PUSHER_APP_CLUSTER` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:55`<br>`vendor/laravel/framework/config/broadcasting.php:56` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_APP_ID` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:53` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_APP_KEY` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:51` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_APP_SECRET` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:52` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_HOST` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:56` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_PORT` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:57` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PUSHER_SCHEME` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:58`<br>`vendor/laravel/framework/config/broadcasting.php:60` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `PWD` | DEVELOPMENT ONLY | `compose.yaml:19` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `MERCURE_URL` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:74` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_PUBLIC_URL` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:75` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_JWT_SECRET` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:76` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_ENCRYPTION_KEY` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:77` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_JWT_ISSUER` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:79` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_COOKIE_NAME` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:82` | No | Only for the inactive Mercure broadcasting driver. |
| `MERCURE_SUBSCRIBE_EXPIRATION` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:83` | No | Only for the inactive Mercure broadcasting driver. |
| `REVERB_APP_ID` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:37` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REVERB_APP_KEY` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:35` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REVERB_APP_SECRET` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:36` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REVERB_HOST` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:39` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REVERB_PORT` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:40` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `REVERB_SCHEME` | REQUIRED FOR SPECIFIC FEATURE | `vendor/laravel/framework/config/broadcasting.php:41`<br>`vendor/laravel/framework/config/broadcasting.php:42` | No | Alternative backend/integration only, not used by the selected database/SES baseline. Review packages, permissions and deployment before switching. |
| `SAIL_XDEBUG_CONFIG` | DEVELOPMENT ONLY | `compose.yaml:18` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `SAIL_XDEBUG_MODE` | DEVELOPMENT ONLY | `compose.yaml:17` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `SERVER_HOST` | DEVELOPMENT ONLY | `vendor/laravel/framework/src/Illuminate/Foundation/Console/ServeCommand.php:448` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `SERVER_PORT` | DEVELOPMENT ONLY | `vendor/laravel/framework/src/Illuminate/Foundation/Console/ServeCommand.php:449` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `SLACK_BOT_USER_DEFAULT_CHANNEL` | REQUIRED FOR SPECIFIC FEATURE | `config/services.php:34`<br>`vendor/laravel/framework/config/services.php:34` | No | Only for Slack notifications, not the logging webhook. |
| `SLACK_BOT_USER_OAUTH_TOKEN` | REQUIRED FOR SPECIFIC FEATURE | `config/services.php:33`<br>`vendor/laravel/framework/config/services.php:33` | No | Only for Slack notification integration; no current application Slack notification channel consumer found. |
| `SUPERVISOR_PHP_COMMAND` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:16` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `SUPERVISOR_PHP_USER` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:17` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `TZ` | DEVELOPMENT ONLY | `docker/programmes/Dockerfile:14` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `VITE_APP_NAME` | DEVELOPMENT ONLY | `.env.example:213 (no application JS consumer found)` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `VITE_PORT` | DEVELOPMENT ONLY | `compose.yaml:13` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `WWWGROUP` | DEVELOPMENT ONLY | `compose.yaml:7` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `WWWUSER` | DEVELOPMENT ONLY | `compose.yaml:15` | Yes | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `XDEBUG_CONFIG` | DEVELOPMENT ONLY | `compose.yaml:18` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
| `XDEBUG_MODE` | DEVELOPMENT ONLY | `compose.yaml:17` | No | Local Sail/build/browser-review setting or unused legacy example; never part of this EC2 runtime. |
