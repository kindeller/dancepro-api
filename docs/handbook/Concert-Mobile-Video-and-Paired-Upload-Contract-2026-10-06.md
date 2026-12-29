# Concert mobile video verification, reset and paired upload contract

Updated 29 December 2026

## Scope and status

The Mac uploader and staff API implement paired event uploads locally.
Deployment, private S3 transfers and playback on customer devices still
need verification. This document also covers native cache handling and
the approved video preparation profiles.

## Customer video verification and reset

1. Fetch the exact verified mobile descriptor. Watch uses `mobile_version_url`
   (`intent=stream`); explicit saving uses `mobile_version_download_url`
   (`intent=download`). The returned content URL preserves intent. Do not substitute
   an original URL, HLS chunks or a filename-matched video.
2. Bind partial bytes to account, asset UUID and exact version. Check actual
   complete bytes and SHA-256 against the descriptor before permanent saving.
   Declaring `complete: true` alone does not prove a complete local file.
3. Post the save operation's retained idempotency UUID to the existing save URL.
   Retry uncertain responses with that same UUID. Promote into permanent encrypted
   storage only after the matching receipt. Keep its UUID/version with the file.
4. On 409, refresh metadata and compare the actual cache with the current version.
   Matching complete bytes need no transfer; stale/partial bytes cannot be promoted.
   New server access still requires current permissions; an already authorised
   permanent old version remains usable indefinitely.
5. Reset/retry means restarting the **local transfer operation**. Pause/cancel
   local workers before discarding that operation's partial cache. Preserve an
   already authorised permanent copy unless the customer explicitly removes it.
   A confirmed removal from app storage affects that app copy only; Photos/Files
   exports are separate user-controlled copies. It does not delete server media,
   revoke access, remove purchases, reset access deadlines or delete audit receipts.
6. Re-exporting an existing authorised permanent copy is local and needs no new
   receipt. A new save after removing that copy is a new operation; acquire current
   metadata/access, then retain a new UUID across that operation's retries. Do not
   treat a historical receipt as proof that the removed file still exists.

No backend destructive reset/delete endpoint is required for local transfer reset.
Invitation-limited downloads retain their separate existing browser/limit flow.
Device interruption, byte-range, hashing, encryption, storage capacity and export
checks remain native/provider rehearsal work.

## Owner-approved preparation profiles

The mobile/uploader handover records owner acceptance of:

- Competition: `apple-h264-aac-half-size-adaptive-v3`.
- Concert: `apple-h264-aac-half-size-concert-720-v4` (720p where the source permits;
  no upscaling or silent lower-detail substitution).

Keep H.264/AAC MP4 mobile output, source proportions/orientation/frame rate,
audio presence and the checked duration. Actual completed mobile bytes must be
at least 50% smaller than the original. Preserve the unchanged original and its
true name/format; never relabel MOV/MXF/M4V originals as MP4. Reused preparation
must verify the existing local package's version, size and checksums. A changed
source/profile requires a new immutable package. Sample approval does not prove
long concert/full catalogue quality or production upload integration.

## Existing event APIs and their limits

Older uploaders use the following routes under /api/staff.

- Concert `POST events/{event}/concert-videos/batches`, then file `address`,
  `verify`, and batch `complete` routes.
- Competition `POST events/{event}/competition-videos/batches`, reserve `files`,
  verify each file and complete the batch.

These enforce assigned editor/role and event permissions, HOLD/review/publication,
programme/routine identity and manual completion gates. They currently reserve
one original per file with a 5 GiB limit. They do not reserve/register the mobile
partner. Do not send a mobile file as another routine or album, and do not send
unrecognised paired fields to the old endpoints: validation may ignore them.
An older server leaves both files on the Mac.

The managed concert ingest already has two-output infrastructure, restricted to
its own managed processing assets and staff upload permissions:

- `POST media-collections/{collection}/media-assets` reserves `expected_outputs`
  including `original` and `fallback_mp4`, using an `Idempotency-Key`.
- `POST media-assets/{asset}/upload-urls` uses file `relative_path`, `content_type`,
  `size_bytes`, base64 `checksum_sha256`; it returns short-lived PUT requests.
- Complete each upload batch; finalise with the matching expected outputs.
- Multipart start/parts/complete/abort use the existing CRC64NVME contract;
  its maximum object size defaults to 100 GiB, part size 64 MiB. Single PUT limit
  defaults to 100 MiB. These are configuration policies, not a guarantee that
  the event endpoints support those sizes.

Managed ingest cannot be used to bypass event/role completion or amend an already
verified customer asset. Multipart CRC-only records do not currently supply the
full-file SHA-256 mobile discovery requires. This infrastructure is a reuse target,
not the event pair feature itself.

## Event pair API v1

Use the staff upload ability and an authorised event account. All routes
below are relative to /api/staff/events/{event}/paired-videos/v1.

1. GET capability with role_uuid for a competition. Require schema_version 1.
2. POST batches with the batch body below. Competition requests also include
   role_uuid and plan_uuid from the selected station and current programme.
   Use the same batch and file UUIDs on retry. The reply lists both variant
   UUIDs and verification states per file. The already_uploaded list identifies
   matching completed competition pairs from earlier batches.
3. POST batches/{batch}/files/{file}/{kind}/address for original or mobile.
   A verified file needs no transfer. For a single upload, PUT the bytes with
   the returned headers to the temporary URL. Keep API authorisation on the API.
4. For multipart, compare local chunks with the returned part numbers and
   SHA-256 values. POST number (one-based) and sha256 (lowercase hex) to
   the sibling part route for each missing or mismatched chunk, then PUT
   the chunk. A lost provider session returns restart. Request a fresh address.
5. POST the sibling verify route. Poll while pending. A failed check blocks
   completion. A full-file mismatch requires operator review.
6. POST batches/{batch}/complete with all_items_included set to true after
   rechecking the folder. Assign unmatched clips in Competition Videos first.

```json
{
  "schema_version": 1,
  "batch_uuid": "<batch UUID>",
  "files": [{
    "file_uuid": "<stable logical file UUID>",
    "preparation_uuid": "<immutable local preparation UUID>",
    "profile": "apple-h264-aac-half-size-concert-720-v4",
    "original": {
      "file_name": "18 Waiting for tonight.mp4",
      "content_type": "video/mp4",
      "byte_count": 20000000000,
      "sha256": "<64-character lowercase full-file hex SHA-256>"
    },
    "mobile": {
      "file_name": "fallback.mp4",
      "content_type": "video/mp4",
      "byte_count": 4000000000,
      "sha256": "<64-character lowercase full-file hex SHA-256>"
    }
  }]
}
```


## Server setup and storage

Apply the paired event video migration and restart the default queue worker
when deploying the server code. The worker needs read access to both private
video disks. The server needs to sign writes and initiate multipart uploads,
list their parts and complete them. The verification job has a 900 second
timeout. Keep the queue retry interval longer than this (database default 960 seconds).

Concert originals use concert-uploads/{event}/{batch}/{file}.mp4 on the
concert upload disk. Competition originals keep year/event-code/filename
on the competition disk. Both disks retain their configured root prefixes.
The smaller file uses {collection}/media/{asset}/stream/fallback.mp4.
For a clip awaiting assignment, the event UUID supplies the initial prefix.
If the assignment changes, asset metadata retains that prefix for playback.

Private S3 transfers default to a 100 MiB single PUT threshold and 64 MiB
parts, with a 100 GiB object limit. The worker streams the completed object,
checks the provider composite checksum and computes its full SHA-256.
Local development uses a signed single PUT with byte and hash checks.
The local route does not accept uploads in production.

## Invariants

Do not transmit absolute Finder paths. Server validates role/event/batch identity,
profile, original's true format and both sizes/hashes, including `mobile bytes * 2
<= original bytes`. Return stable logical file/asset UUIDs plus independently
addressed original/mobile variant UUIDs and states. The mobile partner belongs to
that same asset at its canonical `stream/fallback.mp4` location; it never creates
another performance, routine or album. Keep existing original storage references.
Reserve multipart transfers for large originals/mobile outputs; return bounded
short-lived PUT requests rather than proxying bodies through Laravel.

Retries must reconcile existing variants, refresh expired URLs and reuse verified
partners without duplicate assets. Same operation/identity with different bytes
returns 409. A failed transfer can retry its unverified variant; resetting local
queue state must not remove a verified server variant. Original replacement needs
a separately authorised workflow and new immutable identity; no in-place overwrite
of available customer media. Do not delete existing S3 data as a reset/cleanup step.

Verification must check actual remote object size and provider checksums for each
variant, and persist authoritative full-file mobile SHA-256 (normalise the local
hex into the existing base64 field), exact size/type/key and completed upload
identity. Multipart mobile verification needs a trusted full-file SHA-256 path,
not a client claim backed only by a CRC checksum. Register the mobile record in
the existing completed-upload format consumed by CustomerMobileVideoVersion.
Only after **both** required variants verify should one logical available video
be created/finished and event completion become eligible. Publication/HOLD,
Director review/release, programme ordering and late-video entitlements remain
independent existing gates; uploading both variants cannot grant customer access.

Uploader total progress should weight bytes across both transfers, separate
Preparing/Uploading/Verifying/Complete and survive reconnection/reconciliation.
A network transfer reaching 100% is not verified pair completion. Server responses
must distinguish pending verification, failed variant and complete pair.

## Private server rehearsal before rollout

Check concert and competition roles, original greater than 5 GiB, small/large
mobile files, unchanged original names/formats, either partner failing, expired
PUT URLs, interruption/retry, changed manifests, duplicate/concurrent reservations,
server verification rejection, one logical asset, correct routine identity,
HOLD/review gates and delayed purchased-video fulfilment. Rehearse remote signed
byte ranges and current stream/download windows. Production storage/provider and
native long-file/device checks remain deferred launch work.

The [customer API contract](Customer-Mobile-API-Contract-2026-10-05.md#ownership-studio-context-and-video-download-intent--6-october-2026)
contains the implemented customer fields and download-intent URLs.
