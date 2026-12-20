# V3 S3 uploads and studio security scanning

Implementation: 3 October 2026. This is a fresh V3 layout. No live V2 objects,
AWS resources, credentials or bucket policies were inspected or changed.

## GuardDuty intake and release

GuardDuty is opt-in under [ADR 0062](../decisions/ADR-0062-Incoming-Upload-Scanning.md).
ClamAV remains the default. No infrastructure is created by switching configuration.
Keep the switch off until a private acceptance environment passes the checks below.

With GuardDuty enabled, all shared direct uploads, including studio videos, internal
forms and customer attachments, stage at `incoming/<original-key>`. Ordinary
operational and conversation uploads stage at `incoming/forms/<uuid>`. GuardDuty
must cover the **physical** prefix, including the operations disk root if set.
Keep intake private and outside CloudFront. Managed concert ingest, dedicated
photo ingest and backups do not use this transport.

1. Enable bucket versioning on the private operations bucket and protect the
   intake prefix with automatic GuardDuty Malware Protection for S3. Confirm
   the plan is active. Grant the separate GuardDuty service role access per
   [AWS guidance](https://docs.aws.amazon.com/guardduty/latest/ug/how-malware-protection-for-s3-gdu-works.html).
2. Forward all [object scan results](https://docs.aws.amazon.com/guardduty/latest/ug/monitor-with-eventbridge-s3-malware-protection.html)
   from the regional default EventBridge bus to a dedicated standard SQS queue.
   Match the source `aws.guardduty`, detail type
   `GuardDuty Malware Protection Object Scan Result`, account, plan ARN and bucket.
   Preserve the full event. Include failed and skipped scans. Configure a dead-letter
   queue and monitor delivery failures, message age and consumer health.
3. Restrict queue writes to the exact EventBridge rule. Deny other senders,
   including the app role. Event fields alone cannot authenticate the sender.
   Give the application role receive, delete-message and get-queue-attributes
   access to this queue. Include GetBucketVersioning, GetObjectVersion on intake,
   existing multipart, checksum and final write permissions, and relevant KMS access.
4. Apply the migration. Drain old sessions and jobs before switching either way.
   Set `UPLOAD_MALWARE_SCAN_ENABLED=true`, `UPLOAD_GUARDDUTY_ENABLED=true`,
   `UPLOAD_GUARDDUTY_PLAN_ARN` and `UPLOAD_GUARDDUTY_QUEUE_URL`. Use a regional
   HTTPS queue URL in the bucket's region and plan account. Refresh cached
   configuration and restart workers. Run `artisan uploads:guardduty-results` as
   a separate supervised process using the application identity. The optional
   `--once` flag receives one batch. This queue carries raw events and must stay
   separate from the Laravel job queue. Restart the consumer on each release.
5. Before opening access, verify the full chain with clean, rejected and delayed
   results, replacements, duplicates, multipart interruption, an offline worker,
   large videos and ordinary form submissions. Production dependency checks verify
   bucket versioning and queue access only. Verify IAM restrictions, actual event
   shape, post-scan destinations and browser latency in AWS before rollout.

The receiver records a verdict keyed by plan, bucket, exact key and version
before acknowledging SQS. Unknown senders and malformed envelopes stay unacknowledged.
A clean replay cannot override a stored block. Missing, failed, skipped and
unversioned results never release content. Studio jobs use the existing retry
policy. A late result after retries are exhausted requires operator review and a
retry. A stored block needs a new submission. Synchronous callers wait up to
`UPLOAD_MALWARE_SCAN_TIMEOUT_SECONDS` per file and can hold a request and database
transaction during that wait. Confirm timeouts and capacity before enabling.

Direct uploads copy the verified version to the existing key before acceptance.
Form uploads check the submitted bytes against the staged SHA-256 and use the
existing storage action. No intake objects or versions are removed. Budget for
retained copies and review retention separately. The migration rollback blocks
active intake sessions and drops verdict history when allowed. Review pending
work and recovery needs before rollback.

## Upload behaviour

Set `DIRECT_UPLOADS_ENABLED=true` after configuring the private operations S3 disk,
CORS, the default queue worker, scheduler and the selected scanner. It defaults off locally.
Local development can enable it using signed local emulation; local mode never
contacts AWS. Production validation still requires S3 for every durable disk.

Studio Hub programmes, videos/slideshows and the equivalent booking forms use
the existing `S3MediaStorage` multipart service: 32 MiB parts, CRC64/NVME checksums,
15-minute signed part URLs and a 24-hour upload session. The browser sends bytes
to S3. Laravel receives metadata and receipts, completes the multipart upload,
then checks S3's size and full-object checksum before queueing a scan.
The shared browser transport also supplies the existing managed concert uploader.

The studio maximum remains **2 GiB per file**, one programme or up to 20 videos
per submission. Each user can have 20 unexpired unfinished sessions. Browser
retries in the same tab reuse completed part receipts. Re-select the same file
after an interruption. This flow does not require PHP/Nginx to accept a 2 GiB body.

Internal admin and crew web file forms automatically stage through the same
transport. A verified opaque reference is bound to its owner, target path, HTTP
method and input field. The original Form Request and action still authorise,
validate and save the file; claiming an image MIME type does not bypass content
validation. Direct internal submissions skip AV only under the legacy ClamAV path.
Customer message/reply and studio message attachments also prefer direct S3;
their existing 10 MiB cap remains. In default mode these attachments stream through
ClamAV during completion before a usable reference is issued. They are not queued
as large studio submissions are. Message creation and access permissions still
run through the existing controllers/actions.

Existing purpose-specific limits, such as 20 MiB programme PDFs, remain enforced.
S3-to-S3 persistence uses server-side copies where existing actions call
`store`/`storeAs`; stream-based consumers can read the object directly.

The Mac photo uploader now requests a signed S3 PUT for each reserved photo,
then calls a small completion endpoint. Its SHA256/byte-count and JPEG checks,
assignment/revision permissions and gallery privacy still apply. The retained
original uses a separate key, so a valid staging URL cannot overwrite it. Existing
photo records track uploading/verifying/verified/error. Verification streams the
S3 source into bounded JPEG decoding scratch; completion is synchronous (180-second
client timeout), not a queued photo pipeline. Older servers or deployments with
direct uploads disabled retain the raw transfer fallback.

Other existing laptop media upload APIs retain their transport and contracts. Mobile
and non-JavaScript multipart endpoints remain compatible and may create PHP's
temporary upload files. They save durable results to the configured S3 disks.
Clients should adopt the direct transport rather than increasing PHP limits.
The new session endpoints currently use authenticated web sessions and CSRF;
they are not a new bearer-token mobile API.

## Tracking and availability

`direct_uploads` records owner, purpose, field/target binding, controlled disk/key,
size, checksum, multipart ID, expiry and completion. `studio_event_files` existed
already; it now also records upload status, scan status, scan time and a safe
processing error. Uploading records have no `uploaded_at` and are not current.
Studio Hub and booking pages show pending and blocked submissions. The status
endpoint `GET /direct-uploads/{uuid}` is owner-authorised and can be polled.

S3 studio/editing downloads redirect to short-lived signed URLs after access
checks; local emulation streams the file.

Studio files stay private and unavailable for download/review until scanning
passes. Only then are they made current, programme references updated, preparation
queued and received alerts created. A pending or rejected replacement retains
the previous current version. Conflicting replacements are retained for review;
an earlier programme that scans later cannot displace a newer accepted programme.
New received videos reset approval tracking and pending completed submissions
block concert release readiness. Administrators can withdraw a failed/expired
submission with a required review note when it is not current or actively scanning.
This cancels further processing and removes its readiness blocker without deleting
its private S3 original or database review history. It does not approve/bypass AV.

Existing records are marked `legacy`, preserving previous behaviour without
claiming they were scanned. This migration does not retrospectively scan them. Its rollback refuses pending
or blocked records before removing scan gates; resolve those records and review
the older application's access behaviour before attempting a code/schema rollback.
Production never treats a disabled scanner as a successful studio scan. Local
development may explicitly disable scanning and records `skipped`.

Multipart completion consumes the upload ID. The browser receives **only part
URLs**, never a PUT URL for the completed object, and Laravel never reopens the
same key. This prevents reuse of upload URLs to overwrite an already scanned file.
Do not grant clients bucket credentials, arbitrary key selection or object PUTs.

In default mode the scan job streams the S3 object into ClamAV `INSTREAM` without an application
copy. Scanner outages retry three times. Scheduler command `uploads:retry-scans`
recovers interrupted dispatches/scans after 20 minutes. Failed scans remain
visible and blocked; after correcting the service/limits, an operator can run:

```bash
sail artisan uploads:retry-scans --include-failed
```

On production use the equivalent PHP command as the application service user.
This command does not delete S3 objects. Inspect queue failures and records with
`scan_status` pending/scanning/error/failed/limited/infected, and alert on old
pending records, processing errors and scanner unavailability.

## ClamAV limits and scratch space

The 2 GiB **upload** allowance is independent of scan capability. ClamAV has an
internal roughly 2 GiB file ceiling and can skip oversized content. This app caps
scanning at 2,147,483,647 bytes, checks the configured application ceiling before
streaming, requires the complete expected byte count and accepts only the exact
clean protocol response. Limit-exceeded results are blocked, not clean.
Align `UPLOAD_MALWARE_SCAN_MAX_BYTES` with `MaxFileSize`, `MaxScanSize` and
`StreamMaxLength`; **enable `AlertExceedsMax yes`** so incomplete archive/document
scans cannot silently pass. See the mergeable
[scanner profile](../../deploy/production/clamd-upload.conf.example).
[ClamAV documents the ceiling and limit alerts](https://blog.clamav.net/2023/08/clamav-120-feature-version-and-111-102.html),
and [INSTREAM requires bytes within StreamMaxLength](https://docs.clamav.net/manual/Usage/ClamdProtocol.html).

A file at the maximum upload boundary, or an archive exceeding expansion limits,
can upload successfully and still require a different scanner or smaller safe
replacement. There is no automatic scan bypass. Do not split a file into arbitrary
scan chunks and claim the original was completely scanned.

ClamAV itself may spool streams and extracted content to its own temporary area.
Host it on a separate private scanner machine/container with its own bounded
scratch storage if avoiding application EC2 scratch is essential. Keep TCP 3310
private. Raising the supplied limits requires load testing and memory/concurrency
sizing; the profile alone does not prove that a 2 GiB scan will complete in time.
The default scan job has a 900-second timeout, so large scans must be rehearsed.

Some processors need filesystem paths: PDF/OCR extraction, ZIP inspection,
image decoding and ffmpeg/ffprobe. Direct internal uploads materialise only on
demand, reject processing scratch above 256 MiB and unlink it at request end.
Existing queued programme extraction separately caps inputs at 100 MiB. Larger
studio programme PDFs remain retained and marked `needs_conversion` instead of
being passed to that extractor. Completed data stays in S3. A completely diskless
processor/scanner architecture is not implemented here.

## New test buckets

Use an environment-specific naming convention, for example
`dancepro-v3-test-<account>-<region>-<purpose>`; globally unique names are required.
Keep all disk roots empty initially. Existing features already generate their
own prefixes; adding arbitrary roots can change CloudFront paths. V2 structure
does not govern newly generated studio or internal upload keys.

| New bucket purpose | Logical disk / configuration | Contents and access |
| --- | --- | --- |
| Private application content | `s3`, `AWS_BUCKET`; `OPERATIONS_FILESYSTEM_DISK=s3` and durable responsibility disks select `s3` | Studio submissions, operational documents, retained programme sources, photo originals/derivatives, conversations, publicity, watermarks and customer archives. No public/CloudFront read policy over this entire bucket. |
| Managed concerts | `s3_concerts`, `AWS_CONCERT_BUCKET` | Existing UUID-based media packages and `concert-uploads/` laptop content; private signed playback/downloads. |
| Competitions | `s3_competitions`, `AWS_COMPETITIONS_BUCKET` | Existing competition media keys; private signed playback/downloads. |
| Browser-visible assets | `s3_public_uploads`, `AWS_PUBLIC_UPLOADS_BUCKET` | Logos and reference images; private S3 origin with a dedicated public CloudFront behaviour. `AWS_PUBLIC_UPLOADS_URL` is that CDN base. No studio submissions here. |
| Backups | New `s3_backups`, `AWS_BACKUPS_BUCKET`; `DATABASE_BACKUP_DISK=s3_backups` | Database gzip/manifest exports under `backups/database/`; separate recovery permissions and retention. RDS snapshots remain an additional recovery layer. |
| Legacy compatibility test origin | `s3_concerts_legacy`, `AWS_CONCERT_LEGACY_BUCKET` | Fresh empty/read-only test origin. Current validation/managed-ingest separation still requires this disk and a distinct origin. It is not permission to connect to or rewrite live V2. Can be removed only with a later compatibility retirement change. |

The application bucket contains these new controlled upload paths:

```text
studio-event-files/<event-uuid>/programme/<upload-uuid>/source
studio-event-files/<event-uuid>/studio_video/<upload-uuid>/source
direct-uploads/<upload-uuid>/source
photo-upload-staging/<event-uuid>/<photo-file-uuid>/<attempt-uuid>.jpg
```

The first two hold private studio originals. GuardDuty mode populates them
only after a clean verdict. ClamAV mode gates reads at the original key. Message/internal
`direct-uploads/` and `photo-upload-staging/` objects are staging: consumers retain results in established
feature prefixes such as `programme-sources/`, `operations/`, `logos/` or media
paths. Do not apply staging expiration to `studio-event-files/` or other retained
source prefixes. S3 prefixes do not need directories created in advance. If importing a database
snapshot, historical rows keep their recorded disk/key references: new empty
buckets do not automatically contain those files. Inventory/copy the retained
sources and review disk mappings before expecting historical downloads to work.
This implementation does not migrate existing objects or rewrite live V2 data.

All buckets: Block Public Access, bucket-owner-enforced ownership/no ACLs,
encryption, TLS-only policies, appropriate versioning and least-privilege EC2
instance-role access. If using SSE-KMS, multipart writes, checksum verification,
copies and scans also require the relevant KMS permissions. No static credentials
are required. Do not make scan-pending objects CloudFront-accessible.

Apply CORS to application/managed upload buckets using the exact test app origin.
For the new multipart browser transport this baseline suffices:

```json
[
  {
    "AllowedOrigins": ["https://test.example.invalid"],
    "AllowedMethods": ["PUT", "GET", "HEAD"],
    "AllowedHeaders": ["content-type", "x-amz-*"],
    "ExposeHeaders": ["ETag", "x-amz-checksum-crc64nvme"],
    "MaxAgeSeconds": 300
  }
]
```

Replace the origin; do not permit arbitrary origins or browser DELETE. Laravel
creates/completes multipart sessions with its role. Browser PUTs are signed and
need the exposed ETag receipt. See [AWS CORS elements](https://docs.aws.amazon.com/AmazonS3/latest/userguide/ManageCorsUsing.html)
and [multipart checksums](https://docs.aws.amazon.com/AmazonS3/latest/userguide/mpuoverview.html).

Configure monitoring for stored bytes, incomplete multipart parts, S3 errors,
scan latency/failures and worker backlog. Incomplete parts incur storage charges.
An abort-incomplete-multipart rule after a few days and a staging-only retention
rule can control costs, but **neither was installed or executed**. Under this
repository's S3 protection rules, any lifecycle change that deletes data needs
its own explicit reviewed approval. Versioned staging also needs a reviewed
noncurrent-version policy; expiring current versions alone does not bound costs.
Never auto-expire retained studio originals merely because a scan failed.

## Deployment acceptance

1. Create/configure the new origins and instance-role access; map environment
   examples to real names without importing V2 roots or credentials.
2. Run the migration, config cache, production validation and dependency checks.
3. Start the general/programme workers and minute scheduler; enable direct uploads.
4. Rehearse an actual browser multipart upload against S3, interrupted resume,
   duplicate completion, scanner outage, clean file, EICAR rejection and a file
   above the scan limit. Verify pending/blocked files cannot be downloaded/reviewed.
5. Rehearse PDF preparation, internal image/document validation, large video timing,
   CloudFront playback and RDS/backup restore. Confirm the application EC2 stores
   no durable uploaded files. Local emulation tests do not prove AWS IAM/CORS/KMS.

No buckets, lifecycle rules or hosted scan service have been provisioned by this
change. Configurable internal/all-file AV policy is a deferred product feature,
documented in the integrated media plan; no settings UI or policy toggle is added.


## Repository verification

Final full Sail suite: 1,149 tests / 12,324 assertions passed. Eight JavaScript
transport/form tests, scoped Pint, both migration checks, route listing, frontend
build, runtime checks and source-only environment inventory passed. Swift/macOS
and real-browser/AWS acceptance remain unverified in this Linux environment.
