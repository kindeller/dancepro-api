# Durable storage for EC2 / RDS deployment

Implemented 1 October 2026. This documents repository preparation, not a live AWS
rollout. No AWS resources, policies, buckets or objects were changed.
The older deployment review is a historical snapshot; this implementation supersedes
its local-storage findings. The [source inventory](Storage-Occurrence-Inventory.md)
classifies every matching source line, including tests, seeders and the Mac client.
The [storage decision](../decisions/Durable-Object-Storage.md) explains the boundaries.

## Durable categories and disks

| Content | Selection | Existing default / production example | Existing logical keys |
|---|---|---|---|
| Programme competition/concert photo originals and gallery assets | `durable-storage.disks.originals` | `local` / `s3` | `programme-photos/...` |
| Watermarked thumbnails/previews, gallery covers, publicity photo derivatives | `durable-storage.disks.derivatives` | `local` / `s3` | `programme-previews/`, `concert-previews/`, `gallery-covers/`, `publicity/photos/` |
| Persistent uploaded watermark artwork | `durable-storage.disks.watermarks` | `local` / `s3` | `media-watermarks/...` |
| Advertising images/videos and generated slideshow slides | `durable-storage.disks.publicity` | `local` / `s3` | `publicity/slides/`, `publicity/generated/` |
| Customer/crew email conversations and studio conversation attachments | `durable-storage.disks.attachments` | `local` / `s3` | `customer-messages/`, `studio-communications/` |
| Customer ZIP archives | `durable-storage.disks.archives` | `local` / `s3` | `customer-media-archives/` |
| Operational private documents, venue maps, event programmes, retained programme sources, title packages, invoices/crew/chat attachments and studio supplied files | `operations.filesystem_disk` | `local` / `s3` | Existing feature-specific keys |
| Public logos, portraits, website/editor imagery, venue reference images | `uploads.public_disk` | `public` / `s3_public_uploads` | Existing public-upload keys |
| New managed concert originals/HLS | `media.upload_disk` | `s3_concerts` | Existing media ingestion layout |
| Competition videos and existing downloadable competition media | `media.competition_disk` | `s3_competitions` | Preserve existing year/event/filename layout |
| Legacy concert originals | `media.legacy_disk` | `s3_concerts_legacy` | Preserve complete V2 recorded keys |
| Compressed database backups and SHA-256 manifests | `backups.database.disk` | `local` / dedicated private S3 disk | `backups/database/` |

Required existing disk names: `local`, `public` (development), `s3`,
`s3_public_uploads`, `s3_competitions`, `s3_concerts`, `s3_concerts_legacy`.
There is no bucket-per-feature requirement. Optional dedicated backup/original disks
can be configured as ordinary Laravel S3 disks. Existing records always use their
stored disk for originals; changing a default does not silently relocate them.

## Configuration

For production, select:

```dotenv
DURABLE_STORAGE_DISK=s3
OPERATIONS_FILESYSTEM_DISK=s3
PUBLIC_UPLOAD_DISK=s3_public_uploads
DATABASE_BACKUP_PROVIDER=rds
DATABASE_BACKUP_ENABLED=false
MEDIA_UPLOAD_DISK=s3_concerts
COMPETITION_MEDIA_DISK=s3_competitions
MEDIA_LEGACY_DISK=s3_concerts_legacy
PROGRAMME_PHOTO_UPLOADS_ENABLED=true
QUEUE_CONNECTION=database
CACHE_STORE=database
DB_QUEUE_RETRY_AFTER=960
```

RDS automated backups/PITR own database recovery for this deployment. Optional
application-managed logical backups require their own private S3 disk; see
[branch deployment](Branch-Deployment.md).

`DURABLE_STORAGE_DISK` supplies all six new responsibilities. Optional individual
overrides: `PHOTO_ORIGINAL_DISK`, `MEDIA_DERIVATIVE_DISK`, `MEDIA_WATERMARK_DISK`,
`PUBLICITY_STORAGE_DISK`, `CONVERSATION_ATTACHMENT_DISK`, `CUSTOMER_ARCHIVE_DISK`.
`MEDIA_TEMPORARY_DIRECTORY` controls scratch space; its default is
`storage/framework/media-processing`. `CUSTOMER_ARCHIVE_QUEUE_THRESHOLD_BYTES`
defaults to 52,428,800 bytes; set zero to queue every archive. Use an asynchronous
persistent queue in production. The archive worker timeout is 900 seconds; configure
its connection's `retry_after` or visibility timeout higher than 900 and provision
scratch capacity for downloaded originals plus ZIP output. A finished archive is
collected using the same authorised Download all link. The page shows preparation
feedback; access is checked again and counts increase only upon collection.

Supply `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_PUBLIC_UPLOADS_BUCKET`,
`AWS_COMPETITIONS_BUCKET`, `AWS_CONCERT_BUCKET`, `AWS_CONCERT_LEGACY_BUCKET` and
`AWS_PUBLIC_UPLOADS_URL` (the controlled public-assets CloudFront URL).
Existing per-disk region/endpoint variables remain supported. Use the EC2 role's
credential provider instead of placing static AWS access keys on the instance.
S3-compatible test services can use the existing `AWS_ENDPOINT` and
`AWS_USE_PATH_STYLE_ENDPOINT` settings. APP_ENV=local deliberately emulates AWS
names locally even if AWS configuration is present, preserving the no-AWS local boundary.

Optional S3 root variables are `AWS_ROOT`, `AWS_PUBLIC_UPLOADS_ROOT`,
`AWS_COMPETITIONS_ROOT`, `AWS_CONCERT_ROOT`, `AWS_CONCERT_LEGACY_ROOT`.
All remote roots default to empty; local roots remain `storage/app/local-aws/...`.
Never place an absolute filesystem path or `storage/app/...` in a remote root.
Run `sail artisan production:validate` with the reviewed production configuration.
It rejects local authoritative stores, unsafe roots and non-shared cache/queues.

## Proposed buckets and prefixes

Use existing competition/concert/legacy buckets with empty roots to preserve their
recorded keys. A private application-content bucket backing `s3` can hold the
feature prefixes in the table above; an optional root `content/` gives an outer
namespace without changing logical database keys. Private operational documents
can share this bucket. Public website/logo content can share one separate
CloudFront origin backed by `s3_public_uploads`; “public” describes intended viewer
access, not a need for public S3 ACLs. Prefer a separately governed backup bucket
with a dedicated configured disk for database dumps. This is a proposed layout;
confirm existing bucket ownership and paths before setting roots.

Configure encryption at rest, HTTPS-only access and least-privilege role policies.
Configure CloudFront OAC for private S3 origins, scoped to the distribution ARN;
keep S3 Block Public Access enabled. See [AWS OAC guidance](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/private-content-restricting-access-to-s3.html)
and [S3 encryption](https://docs.aws.amazon.com/AmazonS3/latest/userguide/bucket-encryption.html).
Enable access logging, relevant CloudTrail data events and storage/request metrics
under the operational audit policy. Storage, requests, transfer, rendering and
retained ZIPs all incur costs; repeated uncached previews add GET/PUT and CPU work.
No prices or lifecycle rules are assumed or configured by this change.

## Secure delivery and CloudFront

Gallery access, release readiness, purchases, family grants and watermarks retain
their existing authorisation gates. Thumbnails/previews are burned-in derivatives
served through protected Laravel streaming endpoints, including remote-backed
assets. Originals are never substituted on processing failure. Unwatermarked TV
photo derivatives remain restricted to administrator/paired-screen endpoints.
Documents, attachments and completed ZIPs stream through authenticated Laravel
routes with private/no-store headers; object-storage URLs are not exposed there.
This retains application processing/bandwidth on these routes; moving them to a
CDN later requires equivalent per-request access checks and short-lived handoffs.

Purchased originals keep the public-facing Laravel tracking link, database access
logging and short-lived CloudFront redirect. Configure `DOWNLOAD_CLOUDFRONT_DOMAIN`,
`DOWNLOAD_CLOUDFRONT_KEY_PAIR_ID` and the existing server-side signing key provider.
If CloudFront is absent the existing fallback remains a short-lived private S3
signature, never a public object URL. Production launch should configure CloudFront
and exercise tracked downloads against every selected original disk.

For multi-origin distributions set `DOWNLOAD_CLOUDFRONT_DEFAULT_PATH`,
`DOWNLOAD_CLOUDFRONT_COMPETITIONS_PATH`, `DOWNLOAD_CLOUDFRONT_CONCERTS_PATH`,
`DOWNLOAD_CLOUDFRONT_LEGACY_PATH`. These viewer prefixes default to the matching
S3 roots. Explicitly set an empty prefix if the origin path supplies the root;
otherwise it would be duplicated. Custom disks can add entries to
`downloads.cloudfront_disk_paths`. Prefixes must uniquely resolve the intended
bucket/origin. Existing empty-root URLs remain unchanged.

Concert playback retains its signed URL/cookie implementation and trusted key
group. Existing `CLOUDFRONT_CONCERT_*` configuration remains required; optional
`CLOUDFRONT_CONCERT_PATH_PREFIX` similarly aligns the viewer path with the concert
root. Configure HTTPS, cookie domain/path, CORS and HLS behaviour consistently.
Signed cookie policies cover only the authorised asset's prefix. Signing material
remains server-side and is never included in responses.
See [AWS private delivery guidance](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/PrivateContent.html).

## IAM requirements

Scope `s3:GetObject`/`s3:PutObject` to the application role's exact content prefixes
and `s3:ListBucket` to those prefixes for catalogues/existence checks. Legacy origins
should be read-only. Existing multipart workflows also need
`s3:AbortMultipartUpload`, `s3:ListMultipartUploadParts`, and
`s3:ListBucketMultipartUploads` where used. SSE-KMS requires the applicable
`kms:Decrypt`/`kms:GenerateDataKey` and key policy grants. CloudFront OAC needs
read permission on its origin objects, with the appropriate distribution condition.
[The AWS API-to-permission mapping](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-with-s3-policy-actions.html)
is authoritative for the chosen operations.

This refactor introduces no new remote deletion. Existing explicit application
replacement/privacy/archive-pruning operations may need narrowly scoped
`s3:DeleteObject`; evaluate and authorise their policy separately. Original media
must not receive blanket delete privileges. No health-check write/delete probe
is sent to S3. Remote database backup retention uses an operator-reviewed policy;
`database:backup --prune` only prunes managed local backup copies.

## Database changes and existing-file migration

New migration: `2026_10_01_120000_add_storage_disk_to_publicity_slides.php` adds
nullable `publicity_slides.storage_disk`. Null means the pre-existing local backing
store; new images/videos save the configured disk. Down drops only the new column,
never objects. After remote slides exist, application rollback must preserve or
export disk metadata before dropping the column; old code cannot deliver them.

Existing fields updated on new writes: `programme_photo_files.storage_disk/key`,
`media_collections.storage_disk`, `media_assets.storage_disk/key` and
`thumbnail_storage_disk/key`, `media_watermarks.storage_disk/key`,
`customer_media_archives.storage_disk/key/bytes`,
`studio_conversation_attachments.disk/storage_key`, and the disk field in
`customer_support_messages.attachment` JSON. Commerce setting JSON now records
`competition_watermark_disk` alongside `competition_watermark_path`.
Archive job state is held in the persistent queue/cache; completed records retain
the existing fingerprint/expiry columns. No entitlement/order IDs or business
ownership relationships change.

Before production cutover:

1. Inventory V2 and V3 source files and every corresponding database disk/key
   reference, including soft-deleted retained records and download-link snapshots.
   External V2 files have not been inspected in this repository.
2. Copy each exact key to its destination disk without deleting the source.
   Verify byte counts and SHA-256 before changing references. Preserve duplicate
   photo references and immutable order/catalogue asset identities.
3. Update all referencing records together: photo receipt, asset original/thumbnail,
   watermark, source document, studio file, attachment and still-valid download
   links. Old attachment JSON and null publicity disks must explicitly be updated
   after copy; changing a default will not convert them. Apply reviewed mappings
   to any historical absolute paths, never upload those paths as keys.
4. Copy path-only operational/public assets before switching their global disk
   settings. The existing `uploads:migrate-public --apply` command supports
   copy-only public-asset transfer; review its existing source/target
   arguments before use. It enumerates studio/competition/event logos and venue
   reference images, not every website/crew image; include those in the cutover
   manifest and independently verify copied bytes. Other categories need an explicit reviewed record manifest.
5. Existing derivative keys can be copied or regenerated from verified originals;
   regenerate catalogue thumbnail references on the selected derivative disk.
   Existing archives can remain on their recorded disk until expiry or be copied
   with their database reference updated. Do not delete sources during cutover.
6. Confirm CloudFront viewer/origin-prefix mappings using signed downloads and HLS.
   Validate authorised/unauthorised users, purchases, family access, watermarks,
   local fixture behaviour and replacement-instance recovery before rollout.

No AWS copy or database disk-reference rewrite has been executed. The local
additive schema migration was run successfully. Production data movement requires
the real source inventory and a separately authorised AWS cutover.

## Intentionally local usage and remaining deployment prerequisites

Keep private UUID scratch files for GD/ZIP, uploaded-file validation, FFprobe/FFmpeg,
ClamAV streams, PDF extraction and Python/Poppler/Tesseract raster/OCR processing.
Keep shipped fonts, logos, watermark fallback artwork, JSON content, Vite assets,
logs and framework caches local as appropriate. PHP temporary upload files and
`tmpfile()` streams are disposable. CLI contact import/export archives are operator
transfer artifacts; their local path is explicitly requested, not an authoritative
content record. Local S3 multipart emulation and demo seeders remain local-only.
Mac source photos, offline review and upload queues are client storage, not EC2 data.

Normal failures clean workspaces in `finally`; SIGKILL/instance loss can leave
unreferenced scratch directories until host housekeeping/replacement. Never apply
scratch cleanup rules to durable disks. Provide shared sessions/cache/queues,
central log collection, RDS recovery and object-storage recovery policy. Live S3/
CloudFront integration, source-file cutover, role policies, native uploader transfer
rehearsal, scratch/worker sizing and production configuration still need validation.
The pre-existing production payment gateway readiness issue is separate and remains
as documented in the deployment review. These are rollout prerequisites, not
remaining authoritative local writes in the production application paths.

## Changed files and verification

The change covers photo receipt/catalogue/gallery services and protected image
controllers; programme/concert preview rendering; gallery covers and watermark
services/controllers; customer/studio conversation attachment services; publicity
storage/playlists/controllers; ZIP service/controller/job and feedback view;
filesystem/durable/backup/download/concert configuration; backup, dependency and
production validators; `.env.example`; the additive migration; and documentation.
The complete task file list appears below; unrelated pre-existing local
environment changes are preserved. Only appended storage settings in
`.env.example` belong to this task.

Tests add remote-style adapters that reject `path()`/remote directory creation,
original upload and preservation, image/watermark processing, success/failure scratch
cleanup, queued exact ZIP contents, private attachment isolation, publicity record
disk compatibility, remote backup persistence, S3 prefix validation, read-only health
probes and CloudFront viewer-prefix signing. Existing gallery, archive, slideshow,
local development and purchase-access regressions run in the full Sail suite.

Verification results: `sail artisan test --compact` passed **1,133 tests / 12,156
assertions**; `sail artisan route:list` passed (**716 routes**); scoped `sail pint`
completed; `git diff --check` passed. The new migration ran successfully through
Sail with its explicit `--path`; its down method was reviewed. No actual AWS
integration calls were made, so fake-disk tests prove the application contract,
not live IAM, bucket or CloudFront operation.

Task files:

- [.env.example](../../.env.example)
- [app/Features/Concerts/Services/ConcertCloudFrontSigner.php](../../app/Features/Concerts/Services/ConcertCloudFrontSigner.php)
- [app/Features/Customers/Controllers/CustomerMediaLibraryController.php](../../app/Features/Customers/Controllers/CustomerMediaLibraryController.php)
- [app/Features/Customers/Jobs/BuildCustomerMediaArchive.php](../../app/Features/Customers/Jobs/BuildCustomerMediaArchive.php)
- [app/Features/Customers/Services/CompetitionOrderCatalogue.php](../../app/Features/Customers/Services/CompetitionOrderCatalogue.php)
- [app/Features/Customers/Services/ConcertPhotoPreview.php](../../app/Features/Customers/Services/ConcertPhotoPreview.php)
- [app/Features/Customers/Services/CustomerConcertGallery.php](../../app/Features/Customers/Services/CustomerConcertGallery.php)
- [app/Features/Customers/Services/CustomerConversations.php](../../app/Features/Customers/Services/CustomerConversations.php)
- [app/Features/Customers/Services/CustomerMediaArchives.php](../../app/Features/Customers/Services/CustomerMediaArchives.php)
- [app/Features/Customers/Services/CustomerPrivacyData.php](../../app/Features/Customers/Services/CustomerPrivacyData.php)
- [app/Features/Customers/Services/StudioCommunicationHistory.php](../../app/Features/Customers/Services/StudioCommunicationHistory.php)
- [app/Features/Deployment/Services/DatabaseBackup.php](../../app/Features/Deployment/Services/DatabaseBackup.php)
- [app/Features/Deployment/Services/ProductionDependencyCheck.php](../../app/Features/Deployment/Services/ProductionDependencyCheck.php)
- [app/Features/Deployment/Services/ProductionEnvironmentValidator.php](../../app/Features/Deployment/Services/ProductionEnvironmentValidator.php)
- [app/Features/Downloads/Services/DownloadUrlSigner.php](../../app/Features/Downloads/Services/DownloadUrlSigner.php)
- [app/Features/Media/Controllers/AdminConcertPhotoGalleryController.php](../../app/Features/Media/Controllers/AdminConcertPhotoGalleryController.php)
- [app/Features/Media/Controllers/AdminMediaCommerceController.php](../../app/Features/Media/Controllers/AdminMediaCommerceController.php)
- [app/Features/Media/Controllers/AdminMediaWatermarkController.php](../../app/Features/Media/Controllers/AdminMediaWatermarkController.php)
- [app/Features/Media/Services/AdminConcertPhotoPreview.php](../../app/Features/Media/Services/AdminConcertPhotoPreview.php)
- [app/Features/Media/Services/AdminTopPics.php](../../app/Features/Media/Services/AdminTopPics.php)
- [app/Features/Media/Services/ConcertPhotoGallerySetup.php](../../app/Features/Media/Services/ConcertPhotoGallerySetup.php)
- [app/Features/Media/Services/MediaCommerceSettings.php](../../app/Features/Media/Services/MediaCommerceSettings.php)
- [app/Features/Media/Services/MediaWatermarkRenderer.php](../../app/Features/Media/Services/MediaWatermarkRenderer.php)
- [app/Features/Media/Services/MediaWatermarks.php](../../app/Features/Media/Services/MediaWatermarks.php)
- [app/Features/Media/Services/StoredGalleryCover.php](../../app/Features/Media/Services/StoredGalleryCover.php)
- [app/Features/Programmes/Actions/ReceiveProgrammePhoto.php](../../app/Features/Programmes/Actions/ReceiveProgrammePhoto.php)
- [app/Features/Programmes/Services/CompetitionGallery.php](../../app/Features/Programmes/Services/CompetitionGallery.php)
- [app/Features/Programmes/Services/ProgrammePhotoPreview.php](../../app/Features/Programmes/Services/ProgrammePhotoPreview.php)
- [app/Features/Publicity/Controllers/AdminSlideshowController.php](../../app/Features/Publicity/Controllers/AdminSlideshowController.php)
- [app/Features/Publicity/Controllers/ScreenController.php](../../app/Features/Publicity/Controllers/ScreenController.php)
- [app/Features/Publicity/Services/AdvertisingVideo.php](../../app/Features/Publicity/Services/AdvertisingVideo.php)
- [app/Features/Publicity/Services/CompetitionSlideTemplates.php](../../app/Features/Publicity/Services/CompetitionSlideTemplates.php)
- [app/Features/Publicity/Services/SlideshowArtwork.php](../../app/Features/Publicity/Services/SlideshowArtwork.php)
- [app/Features/Publicity/Services/SlideshowManagement.php](../../app/Features/Publicity/Services/SlideshowManagement.php)
- [app/Features/Publicity/Services/SlideshowPlaylist.php](../../app/Features/Publicity/Services/SlideshowPlaylist.php)
- [app/Shared/Storage/TemporaryWorkspace.php](../../app/Shared/Storage/TemporaryWorkspace.php)
- [config/backups.php](../../config/backups.php)
- [config/concerts.php](../../config/concerts.php)
- [config/downloads.php](../../config/downloads.php)
- [config/durable-storage.php](../../config/durable-storage.php)
- [config/filesystems.php](../../config/filesystems.php)
- [config/programme-media.php](../../config/programme-media.php)
- [database/migrations/2026_10_01_120000_add_storage_disk_to_publicity_slides.php](../../database/migrations/2026_10_01_120000_add_storage_disk_to_publicity_slides.php)
- [docs/decisions/Durable-Object-Storage.md](../../docs/decisions/Durable-Object-Storage.md)
- [docs/handbook/Deployment.md](../../docs/handbook/Deployment.md)
- [docs/handbook/Durable-Storage.md](../../docs/handbook/Durable-Storage.md)
- [docs/handbook/Storage-Occurrence-Inventory.md](../../docs/handbook/Storage-Occurrence-Inventory.md)
- [docs/milestones/Customer-Web-Gallery.md](../../docs/milestones/Customer-Web-Gallery.md)
- [docs/specifications/Integrated-Media-Product-Plan.md](../../docs/specifications/Integrated-Media-Product-Plan.md)
- [resources/views/customers/media/library.blade.php](../../resources/views/customers/media/library.blade.php)
- [tests/Feature/Deployment/DatabaseBackupTest.php](../../tests/Feature/Deployment/DatabaseBackupTest.php)
- [tests/Feature/Deployment/DurableStorageTest.php](../../tests/Feature/Deployment/DurableStorageTest.php)
- [tests/Feature/Deployment/ProductionDependencyCheckTest.php](../../tests/Feature/Deployment/ProductionDependencyCheckTest.php)
- [tests/Feature/Deployment/ProductionEnvironmentValidationTest.php](../../tests/Feature/Deployment/ProductionEnvironmentValidationTest.php)
- [tests/Feature/Downloads/DownloadUrlSignerTest.php](../../tests/Feature/Downloads/DownloadUrlSignerTest.php)
- [tests/Feature/Programmes/PhotoContributionsTest.php](../../tests/Feature/Programmes/PhotoContributionsTest.php)
