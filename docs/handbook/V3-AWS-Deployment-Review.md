# V3 AWS deployment review

## Deployment preparation update - 31 October 2026

The [branch deployment preparation](Branch-Deployment.md) supersedes the older
`master` updater and mandatory logical-backup assumptions in the historical
assessment below. The deployment source is `management-hub-mobile-api`, with
separate disabled-by-default GitHub/SSM delivery and RDS-managed recovery.
The owner clarified that the supplied newer updater takes priority; its separate
deploy/runtime identities and scoped permission repair are now ported. See
[deployment permissions](Deployment-Permissions.md).
Integration requirements, data cutover and real server/provider acceptance remain
outstanding. No live deployment or AWS resource verification was performed.

## Assessment - 3 October 2026

Re-reviewed the working snapshot on `management-hub-mobile-api`, HEAD
`31267c3e64a27f59970aeb43752351b894270031`, including the existing uncommitted
runtime/environment preparation. This is a repository review. No AWS resources,
production configuration, databases or objects were accessed or changed.

**Begin installation and a controlled deployment on the new EC2/RDS environment.**
The previous major local-storage code blockers have been addressed. There is no
remaining finding from this sweep that requires a general storage rewrite before
that deployment. Opening the selected workflows to real users still requires
the server/provider and data checks below; this is not a production acceptance
test. Customer payments remain deliberately outside this launch assessment.

The 1 October findings below are retained as historical evidence. Read their
current status here before treating them as outstanding implementation work.

| Earlier finding | Current source status |
| --- | --- |
| S3 roots contain server paths | Fixed: remote roots default to empty/intentional object prefixes; local emulation remains conditional on `APP_ENV=local`. |
| Photo/gallery paths require local originals | Fixed for new production writes: configurable originals/derivatives, streamed processing copies and remote-backed authorised responses. Existing recorded local files still need cutover. |
| Customer checkout disabled | Still true; accepted deferred feature. Studio invoice payments remain a separate integration. |
| EC2 processes/runtime missing | Repository preparation exists: PHP/FPM/Nginx settings, two systemd workers, guarded minute cron, runtime checks and worker-draining deployment script. Actual clean-host operation remains unverified. |
| Publicity, watermarks, conversations and ZIPs stored locally | Durable disks now configurable. Large ZIPs queue above 50 MiB by default; finished archives persist remotely. Small ZIPs and first image rendering still run in HTTP requests. |
| Backups local and dump TLS missing | Remote gzip/manifest persistence exists. Supplied MySQL wrapper enables identity-verified TLS and disables GTID purging; install/select it explicitly and rehearse RDS restore. |
| Dependency probe writes/deletes S3 objects | Fixed: S3 probes now read-only. They still do not prove writes, provider delivery or job consumption. |
| CloudFront not universally required | Still true. Tracked downloads retain the short-lived S3 fallback; documents/previews/ZIPs can stream through Laravel. Configure and exercise CloudFront for the intended original/playback paths. |

### Remaining launch findings

1. **Studio and photo transport update (3 October):** direct S3 multipart
   studio submissions, asynchronous AV scan states and internal web form upload
   references are now implemented. The Mac photo uploader also prefers signed
   direct S3 transfers with its existing reservation/verification workflow. See
   [the fresh bucket and upload handbook](V3-S3-Uploads.md). The 2 GiB studio
   allowance remains independent of ClamAV's ceiling; limit-exceeded scans stay
   blocked. PHP/Nginx size limits still apply to legacy/mobile multipart clients.
   Actual S3 CORS/IAM, large-file timing, scanner limits and queue operation remain
   deployment acceptance checks. No AWS resources were provisioned.

2. **Deployment scope decision: production preflight still requires optional
   product integrations.** `ProductionEnvironmentValidator` unconditionally
   requires Maps, an HTTPS mobile push gateway and its authentication, mobile
   support/privacy URLs, ClamAV and application backups. `ProductionDependencyCheck`
   also probes the legacy concert disk and concert signing regardless of which
   galleries are in the initial rollout. The deploy script invokes these checks
   before activation. Either provision the required integrations or explicitly
   adjust checks to approved enabled features; a partial launch does not yet
   bypass these requirements. Do not fill them with invented live values to make
   validation pass. Payments are not a prerequisite for this deployment review.

3. **High when importing a database snapshot: its files are a separate cutover.**
   `DURABLE_STORAGE_DISK=s3` controls new/default writes; it does not rewrite stored
   `storage_disk`, attachment JSON, null publicity disks, source documents,
   thumbnail references or immutable order/download snapshots. Copy and verify
   existing files before updating all corresponding references. Path-only public
   and operational assets also need copying before their global disk changes.
   `uploads:migrate-public` covers selected logos/reference images, not all media,
   website or crew images, and is not a universal verified migration command.
   Follow [Durable storage](Durable-Storage.md#database-changes-and-existing-file-migration).
   A fresh empty RDS database avoids historical-file migration, but importing V2
   data still requires separate schema/data compatibility work. A code snapshot
   alone does not include ignored local media or a production data migration.

4. **Server setup: install the locked runtime and prove both processing paths.**
   Use the [EC2 runtime guide](EC2-Production-Runtime.md), not a generic PHP 8.3
   Laravel tutorial: the current lock requires PHP >=8.4.1 and the supplied
   services target PHP 8.5. Python, Poppler and Tesseract with English data are
   required for programme extraction; FFmpeg/FFprobe are optional advertising
   checks. The general and `programmes` workers and minute cron are all needed.
   Database sessions/cache/queues can use RDS; Redis/SQS are not mandatory.
   Keep writable processing space on EC2, size it for concurrent originals plus
   ZIPs and SQL/gzip backups, and measure image/ClamAV/FPM memory. This temporary
   disk use is compatible with deployment; it is not authoritative media storage.

5. **Provider/data verification remains necessary.** Check RDS connectivity/TLS,
   schema migration and an isolated backup restore; real S3 read/write and
   checksum verification; public logo delivery; signed playback/downloads for
   each disk/origin; actual mail delivery; queue consumption, minute scheduling
   and reboot recovery. Prefix mappings, CORS and cookie scope are configuration
   work. `/up` dispatches Laravel's health event, but this app registers no custom
   dependency listener, so a 200 alone does not prove RDS/S3/mail health. Keep
   the dependency command and workflow smoke tests separate.

6. **Operational policies: existing remote cleanup needs deliberate handling.**
   Hourly `PruneCustomerMediaArchives` deletes expired archive objects from their
   recorded disks. Existing replacement/privacy/error-cleanup actions also invoke
   deletion. With a role that prohibits all S3 deletion, these operations can
   fail; do not solve that by granting blanket original-media deletion. Review
   the intended archive/replacement policy and recovery protections before those
   workflows run. No deletion or permission change was performed in this review.

7. **Fresh-install/data boundary.** The updater expects a bootstrapped clean
   `master` checkout and does not install an empty host; follow the explicit first
   installation sequence. This working snapshot has uncommitted/untracked runtime
   files that must be included in the eventual approved release. The default
   `DatabaseSeeder` creates demo data using factories; it is not a production
   bootstrap. Provision the initial authorised account or import approved V3
   records separately and keep fictional accounts/data out of the public launch.

### Verification for this sweep

- `sail artisan test --compact`: **1,137 tests, 1,136 passed, 1 failed;
  12,169 assertions**. The failure is
  `PhotoReleaseAudienceTest::test_three_messages_cover_two_events_once_and_keep_customer_and_studio_inboxes_separate`:
  expected customer photo-release inbox records were absent. Email-count and
  delivery-status assertions preceding it passed. A focused rerun using
  `sail artisan test --compact --filter=PhotoReleaseAudienceTest` passed all five
  tests / 75 assertions. The full-suite failure remains unresolved; the focused
  pass does not establish a clean full suite or prove a particular root cause.
  This is not evidence of an EC2/local-storage incompatibility.
- `sail composer check-platform-reqs --lock --no-dev`: passed on Sail PHP 8.5.11.
- `sail artisan route:list --json`: passed, 716 routes (702 excluding vendor).
- `sail npm run build`: passed, including the concert-player manifest.
- `sail php scripts/check-production-runtime.php`: passed.
- `sail php scripts/audit-production-environment.php --check`: passed, 303 source
  variables classified and template/AWS credential-omission checks passed.
- `bash -n scripts/dancepro-deploy.sh deploy/production/mysqldump-rds`: passed.
- `python3 tests/Deployment/test_deploy.py`: passed, four isolated lifecycle tests
  including nine deployment failure stages.
- `git diff --check`: passed.

Source inspection covered application storage/path/process calls, environment
consumption, database/queue/cache/session configuration, schedulers, migrations,
upload/delivery paths, production templates and deployment procedures. No code,
routes, migrations or infrastructure were changed. Existing working changes were
preserved. Actual EC2/FPM/Nginx/systemd/RDS/S3/CloudFront/provider acceptance tests
and browser/device smoke tests were not run against a production environment.

## Historical review - 1 October 2026

Reviewed 1 October 2026 against branch `management-hub-mobile-api`, HEAD
`b03785da5a1304f52ee2e865be218b24208a6015`, including the uncommitted local
environment isolation changes. This is a source review, not an audit of the
live AWS account. No production database, bucket, distribution or instance was
queried or changed.

## Assessment

EC2 for Laravel and workers, RDS for MySQL, and S3/CloudFront for media is a
compatible target. The repository is not ready to deploy unchanged for all
V3 features. RDS connection support exists; the main code gaps concern newer
photo workflows and delivery, customer payments, and production verification.

## Where work runs

| System | Location and implementation |
| --- | --- |
| Authentication, permissions, API, Blade pages, pricing and tracking | Laravel on EC2 |
| Application records, sessions, database cache and database queues | RDS MySQL when configured; Redis/SQS are optional alternatives for some stores |
| Managed video uploads | Laravel authorises and presigns; client uploads directly to S3, including multipart uploads (`S3MediaStorage`) |
| Managed concert playback and tracked media downloads | Laravel authorises/signs; CloudFront serves private S3 media using signed URLs/cookies |
| New programme photo receipt | Currently uploads through Laravel and stores originals on local disk (`ReceiveProgrammePhoto`) |
| Thumbnails, watermarks and gallery covers | GD processing on EC2; many generated files and delivery paths currently use local disk |
| PDF programme extraction | Dedicated EC2 queue worker, Python, Poppler and Tesseract; retained sources can be read from S3 into temporary local workspace |
| Advertising video validation | Optional FFmpeg/FFprobe checks when both tools are installed; absent tools do not block MP4 uploads. Request type/size checks remain. |
| ZIP downloads | Currently built synchronously on EC2, retained locally, with database archive records |
| Operational documents | Configurable private storage; supported on S3, but Laravel streams some responses |
| Email | Laravel and queues on EC2 deliver through SES or another configured mail provider |
| In-app notifications | Database records and Laravel endpoints |
| Mobile push | Laravel queues HTTPS requests to an external gateway, which owns APNs/FCM integration |

## Findings requiring changes or explicit launch decisions

1. **High: production S3 roots incorrectly retain local absolute paths.** Every
   AWS-named disk in `config/filesystems.php` has an unconditional
   `root => storage_path('app/local-aws/...')`. Laravel's
   `FilesystemManager::createS3Driver` passes `root` to the S3 adapter as the
   object prefix. Production therefore reads/writes under a server filesystem
   path inside the bucket. The CloudFront signer builds URLs from logical keys
   without adding this prefix. Make roots conditional on local mode or define
   intentional production prefixes, and verify existing object keys and
   distribution origin paths before migration. Do not move existing objects
   blindly to accommodate this defect.

2. **High: newer photo and gallery functionality does not yet meet the S3
   requirement.** `ReceiveProgrammePhoto` saves `storage_disk=local`;
   `CompetitionOrderCatalogue`, `ProgrammePhotoPreview`, `CompetitionGallery`,
   `AdminTopPics` and several customer/admin endpoints explicitly require local
   files. `ConcertPhotoGallerySetup` also creates local-backed records. An
   environment variable alone cannot convert these paths. Introduce configurable
   durable original/derivative storage, stream originals into temporary local
   processing files, upload derivatives to S3, and authorise CloudFront delivery.
   Preserve watermarking and access checks; merely exposing original S3 objects
   is not equivalent. Existing local originals and database disk/key references
   need a verified transfer.

3. **High for a sales launch: customer checkout is disabled in production.**
   `AppServiceProvider` binds the customer `PaymentGateway` to a fake implementation
   only in local/testing and otherwise uses `DisabledPaymentGateway`. Production
   cannot be enabled through `PAYMENT_DRIVER` alone. Implement and test real
   customer payment processing, reconciliation and refund handling before
   enabling sales. Studio invoices use a separate Braintree-capable gateway and
   need `STUDIO_PAYMENT_DRIVER` and the `BRAINTREE_*` configuration.

4. **High: EC2 runtime and process setup must be updated.** Despite PHP 8.3
   documentation, locked production Symfony 8.1 packages require PHP 8.4.1 or
   later. Sail uses PHP 8.5. Check the production platform against the lock file.
   Install GD, ZIP and database extensions plus Python, Poppler, Tesseract,
   a compatible MySQL dump client; FFmpeg/FFprobe are optional for advertising-upload checks. Run a general persistent
   queue worker, a separate `programmes` connection/queue worker, and cron for
   `schedule:run` each minute. The Sail supervisor runs the programme worker
   but does not provision the general production worker or cron. Restart workers
   after deployment. This runtime gap is now addressed in repository configuration:
   see [EC2 production runtime](EC2-Production-Runtime.md). The updated script drains
   both services before code/schema changes and starts them after HTTPS health.
   Clean-host installation and real reboot/job/RDS rehearsals remain unverified.

5. **Medium/high: other durable content and downloads still rely on EC2 disk.**
   `CustomerMediaArchives`, custom `MediaWatermarks`, publicity slides/videos and
   some conversation attachments hard-code local storage. EBS persistence can
   support a single instance, but these paths fail the requested S3 delivery
   model and need backup/recovery. Store durable outputs in S3; keep temporary
   processing/cache files on EC2. Large archive builds and first-request image
   processing should be queued to avoid web timeouts and CPU contention.

6. **Medium: RDS backup integration needs verification and adjustment.**
   `DatabaseBackup` accepts remote MySQL host/port, but does not pass Laravel's
   configured TLS CA/options to the dump client. It requests routines, events
   and triggers, which require appropriate database privileges, and retains
   backups on EC2 rather than uploading them to S3. Verify TLS, client/server
   compatibility and restore behavior against RDS. Configure RDS automated
   backups and recovery testing; retain/export logical backups separately where
   required. Production validation currently requires application backups even
   if RDS backups have been configured.

7. **Medium: production preflight does not prove delivery.**
   `production:validate` requires push, Google Maps, malware scanning and backup
   configuration even if those features are not in the initial rollout.
   `production:check-dependencies` constructs a mail transport without actually
   delivering mail, parses signing keys without fetching signed CloudFront
   content, and does not verify a worker is consuming jobs. It also writes and
   deletes probe objects on public/private storage. Under this repository's S3
   deletion policy, do not run that command against S3 until exact probe deletion
   targets have separate confirmation, or redesign the probe to be non-destructive.
   Add explicit live smoke tests for intended upload, playback, download,
   email, push, scanning, scheduler and recovery behavior.

8. **Medium: CloudFront-only delivery is not universally enforced.**
   `DownloadUrlSigner` falls back to S3 temporary URLs when CloudFront is absent,
   and production validation permits all download signing settings to be empty.
   Configure the download signer for launch and make production validation fail
   when it is missing if CloudFront delivery is mandatory. Operational PDF
   responses and generated gallery covers can also stream through Laravel;
   converting all durable file delivery to CloudFront requires explicit changes.
   The ingest implementation validates supplied HLS packages; it does not show
   an automatic server transcoding pipeline that turns arbitrary MP4 uploads
   into HLS. Supply prepared packages or implement that processing separately.

## Configuration and AWS resources

- **RDS MySQL:** set `DB_CONNECTION=mysql`, the private RDS endpoint,
  `DB_PORT=3306`, database and user; configure `MYSQL_ATTR_SSL_CA` and enforce
  TLS. Permit database access from the application security group. A private
  managed database is compatible with Laravel's existing MySQL configuration.
  Sessions, cache and queues can remain database-backed; no mandatory ElastiCache
  or SQS service was found. Database load must be measured.
- **S3/CloudFront:** configure the separate logical disks and prefixes, EC2
  instance role permissions, private buckets, CloudFront OAC and trusted key
  groups. Configure a media custom domain, certificate, signed-cookie domain,
  CORS and HLS credential handling. Forward/cache response disposition and
  revision query parameters appropriately. Public logos can use a separate
  CloudFront behavior/domain while the bucket stays private. Newer photo
  delivery still requires the code changes above.
- **Email:** existing SMTP can be retained, or use `MAIL_MAILER=ses`. SES requires
  verified sender identities, domain authentication and production access in
  the chosen region. Arrange bounce/complaint processing and delivery monitoring.
  Mailpit and the log mailer are development tools.
- **Push:** a separate gateway implementation/deployment is needed if one is
  not already available. This repository documents the HTTP contract but does
  not contain the APNs/FCM provider gateway. It may run on EC2 or elsewhere;
  SNS is not a drop-in replacement for its current custom HTTP contract.
- **Malware scanning:** run ClamAV privately on EC2 or another private host,
  update signatures and configure its endpoint. No managed AWS scanning service
  is required by the current implementation.
- **Other providers:** mobile address lookup requires Google Places; browser
  maps have a separate browser key. Payments require Braintree configuration
  where implemented. These values are not all in `.env.example`.
- **Operations:** HTTPS, logs and alarms, scheduler/worker monitoring, instance
  role, object protection and backup/recovery are deployment work. CloudWatch
  can collect logs and alarms; enable S3 access logging/data events and relevant
  metrics according to cost and audit requirements. RDS, S3 requests/storage,
  CloudFront transfer, SES and optional monitoring all add usage charges.

## Migration and verification boundaries

SQLite references are development/test fallbacks; production validation rejects
SQLite. A fresh V3 MySQL 8.4 database has migrated successfully, which establishes
fresh-schema compatibility, not a successful upgrade of the existing V2 data.
Rehearse on a separate RDS instance or isolated database using a V2 copy. Compare
users, access grants, orders, balances, event records and S3 keys, then test
realistic uploads and delivery. Preserve the matching existing application
encryption key when importing encrypted records; generating a new key would
make those records unreadable. Confirm legacy schema and migration-history
compatibility before running pending migrations. Never treat a fresh install
as evidence that a legacy Laravel 8 database can be upgraded automatically.

AWS reference checks: [RDS connection security](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/securing-mysql-connections.html),
[CloudFront private content](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/private-content-overview.html),
[SES production access](https://docs.aws.amazon.com/ses/latest/dg/request-production-access.html),
and [SES identity verification](https://docs.aws.amazon.com/ses/latest/dg/creating-identities.html).

## Local verification

The repository-specific V3 Sail image was built and activated. The clean,
sequential `sail artisan test --compact` run passed **1,121 tests and 12,087
assertions**. Fresh MySQL migrations, frontend build, route listing (702 routes),
scoped PHP formatting and `git diff --check` passed. V3 returns HTTP 200 at
`localhost:8001`; V2 remains running under its original Compose project and
separate volumes. These results do not exercise production RDS, S3, CloudFront,
SES, push delivery or imported V2 data.
