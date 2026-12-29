# Uploader prepared photo packages — 8 October 2026

The owner explicitly authorised uploader **and backend** edits in the customer
mobile chat on 8 October, superseding its earlier backend restriction for this
processing work. The canonical source remains the Laravel repository and its
native SwiftUI Mac uploader. No customer app code, payments, email, cloud
configuration, deployment, Git operations or release permissions are changed.

## Customer-visible behaviour

The uploader's existing Upload/Ready flow prepares each photo before transfer.
No extra upload screen is needed. Original JPEG bytes and filenames are retained.
The watermarked preview uses a 1600-pixel longest edge; the thumbnail uses 480;
only the branded cover crops to 3:2 after a 600-pixel resize. Small photos are not
upscaled. EXIF orientation is applied to derivatives, and camera metadata is not
copied into them. The watermark is permanently baked into each preview/thumbnail.

P1 should select Top Pics before Upload; only P1 Top Pics prepare initial covers.
P2 still prepares previews and thumbnails. New automatic concert album covers
upgrade from a P2 fallback to the first P1 Top Pic when available. Competition
folder defaults and parent Top Pic defaults prefer P1. Explicit administrator
cover choices and existing historical choices are retained. Missing Top Pics,
legacy uploads and later cover changes can still use server generation.

The server supplies current event/album watermark artwork, fingerprints, JPEG
settings and cover eligibility. Concerts use their concert watermark, including
per-album overrides; competitions use the competition/event settings. Long text
watermarks are rasterised in the existing GD font/style and repeated on the Mac.
Artwork checksums are checked before any image is prepared.

ImageIO and GD have different JPEG quality curves. A native setting of **0.65**
was calibrated against the owner's approved GD quality-88 samples, preserving
those dimensions, watermark placement and visible detail. The seven 57.58 MB
originals produced **1.73 MB** of native derivatives (about 3.0% extra), compared
with **1.79 MB** in the original GD sample batch. These are measured sample sizes,
not guarantees for another event or encoder/OS version. The version fingerprint
includes the encoder settings; future profiles cannot silently reuse old output.

## Private upload protocol

The existing photo reservation response now includes `processing_version: 1`.
Older clients/servers retain their original-only/server-generation workflow.
An unknown non-null version stops the updated uploader before transfer.
Routes below use the uploader's existing `/api/staff` prefix and staff
`concert-media:upload` token ability. Existing request limits are retained.

1. Reserve unchanged originals through existing `programme/photo-files`.
2. `GET events/{event}/programme/photo-files/{file}/processing-profile` returns
   event/item/role UUIDs, current profile, preview/cover artwork descriptors and
   `required_cover`. A null cover requirement means a new package; otherwise the
   requirement is frozen from that file's existing package for safe Resume.
3. `GET .../processing-artwork/{preview|cover}` returns the protected PNG. The
   client caches matching artwork by its exact SHA-256 during that upload run.
4. `POST .../prepared-package` reserves the immutable schema-1 manifest:
   `profile`, `original_sha256`, `original_byte_count`, and variants containing
   `kind`, `byte_count`, `sha256`, `width`, `height`. No local Finder paths are sent.
5. `PUT .../prepared-package/{preview|thumbnail|cover}/content` verifies exact JPEG
   bytes/checksum, decoding and dimensions, then verifies stored bytes. Retrying
   a manifest discovers verified partners; missing stored partners become pending
   again and can be reuploaded. Different bytes under the same identity return 409.
6. The existing original content PUT checks the full original and the current
   required package, including source-oriented dimensions. It creates the same
   logical photo/album identities as before and returns `photo_package` alongside
   its verified original receipt. Incomplete/currently stale packages cannot finish.
7. Only after both receipt validation and durable local Uploaded acknowledgement
   does the app save the small receipt and remove that exact generated package.

An interrupted star change does not alter an already reserved package's variants.
It resumes the frozen package, then normal Top Pic metadata sync applies current
stars without uploading another original. Changed watermark settings require
fresh preparation; archived settings/versions never replace another original.

## Storage, editing and cleanup

Prepared files live in the event root's hidden `.dancepro-photo-variants` folder.
Preparation is serial on a separate actor, with immutable manifests, checksum
verification on reuse, private staging and symlink/path checks. Failed transfers
keep prepared versions for retry. Cancellation removes only that preparation's
own generated partial directory. Unexpected or corrupt cache contents are kept
for inspection rather than overwritten/deleted. Completed receipts are retained
in `photo-processing-receipts`; original photo folders remain untouched.

The backend migration adds `prepared_photo_packages`. Verified derivatives use
the private V3 derivative disk under `prepared-photo-variants/{package UUID}` and existing
protected gallery routes. Customer access, release, family, purchases, tracked
clean-original delivery and entitlement rules remain canonical. Changed sales
watermarks choose another profile and use the existing server renderer when no
matching package exists. Covers are fingerprinted independently of sales
watermarks. Backend regeneration applies orientation consistently for both types.
Migration rollback removes package metadata only, retaining stored media files.

This is the implemented **photo** package transport for the existing local
server. Storage-provider transport, production deployment and representative
large-event/operator rehearsal remain launch work. Existing mobile video
preparation profiles remain in place; paired original/mobile video uploads and
video poster/thumbnail ingestion remain a separate unimplemented wire extension
in `Concert-Mobile-Video-and-Paired-Upload-Contract-2026-10-06.md`.

## Verification

Verification and final build results are recorded in the active uploader milestone.
The actual native renderer was exercised on all seven approved photo originals;
21 JPEG derivatives decoded and passed exact byte/SHA/dimension checks. Sources
were not modified or registered as customer uploads. Native test coverage includes
real rendering, portrait orientation, immutable reuse, corrupt caches, P2 cover
restrictions, safe cleanup and exact receipt binding. Backend tests cover both
gallery types, access boundaries, original integrity, incomplete/corrupt packages,
retry/idempotency, missing stored variants, frozen star-change requirements,
watermark changes, P1 fallback promotion and explicit manual covers.


Final checks: **143 native uploader tests** pass using
`swift test --package-path apps/mac-uploader --parallel --num-workers 4`;
**1,350 Laravel tests / 17,488 assertions** pass using
`./vendor/bin/sail artisan test --compact`. Scoped Sail Pint and diff whitespace
checks pass. New protected routes are registered. Only the new photo-package
migration was applied to the local app database; its down method was reviewed to
retain stored files. The local `apps/mac-uploader/build-app.sh` build completed,
and `codesign --verify --deep --strict` passed on the resulting app.
The updated app is at
`/Users/davidmueller/Downloads/dancepro-api-1-migration/apps/mac-uploader/dist/DancePro Uploader.app`.
Quit/reopen it to use the new flow; a running old copy is not restarted by the
build. No real customer originals were uploaded or released by these checks.

The final native samples and size comparison are at
`/Users/davidmueller/Downloads/dancepro-media-mobile/work/photo-variant-native-final-2026-10-08/index.html`.
They use the bundled default competition artwork for comparison, not a lookup of
BUN626's assigned settings. Real uploads use the event/album's live local-server
profile. Operator and large-event/provider rehearsal remain outstanding.


## Cross-client delivery audit follow-up

The agreed shared set is one original, one watermarked large preview, one logo
cover and one watermarked thumbnail. Paid full-screen views use the original;
there is no second paid cover/thumbnail/clean preview. Purchased library covers
now reuse the same prepared cover; purchased thumbnails follow current watermark
settings. Versioned phone image URLs refresh pixels after settings changes.
Verified source SHA is returned for authorised original downloads and used by the
app to avoid duplicate copies when access/grant links change. App photo viewing
uses decrypted bytes in memory; export APIs retain their necessary temporary file.
Confirmed uploader cleanup also handles old complete preparations of the same
exact original. Originals/unknown/incomplete content stay untouched.

The actual native renderer, web/API delivery and Flutter encryption/view/export
path were rehearsed using synthetic contracts and exact JPEG bytes. Reading all
variants retained exactly four server JPEGs, and the app reused one original for
viewing and both export actions. All **144 uploader**, **1,353 Laravel / 17,574
assertions**, and **152 Flutter** tests pass; analysis and all three local builds
pass. Historical server cache retention and browser preview/download byte reuse
remain optimisations; physical/cloud/operator rehearsal remains separate. See
[the complete audit](Photo-Pipeline-Audit-2026-10-08.md).
