# V3 AWS deployment review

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
| Advertising video validation | FFmpeg/FFprobe on EC2; current advertising video and slideshow storage/delivery is local |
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
   FFmpeg/FFprobe and a compatible MySQL dump client. Run a general persistent
   queue worker, a separate `programmes` connection/queue worker, and cron for
   `schedule:run` each minute. The Sail supervisor runs the programme worker
   but does not provision the general production worker or cron. Restart workers
   after deployment; `dancepro-deploy.sh` currently does not do that.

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
