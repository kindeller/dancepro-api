# Photo pipeline audit — 8 October 2026

The agreed normal photo package is one unchanged original and shared derivatives.
Purchasing does not create another image version. P1 Top Pics prepare covers;
P2 prepares preview/thumbnail only. Legacy/missing covers can still use the same
backend cover recipe. A cover is optional until a photo is used as a cover.

| Version | Dimensions | Treatment | Uses |
| --- | --- | --- | --- |
| Original | Camera resolution | No watermark; unchanged bytes | Purchased desktop/app viewing and original downloads/exports |
| Large preview | 1600 longest edge, no upscaling | Baked sales watermark | Unpurchased website/app galleries, Cart and Favourites previews |
| Thumbnail | 480 longest edge, no upscaling | Baked sales watermark | Website/app image grids, including purchased photos |
| Cover | 600 longest edge then 3:2 crop | DancePro cover logo | Album cards before and after purchase |

Paid large previews read the original; they are not a separate clean 1600 file.
The browser fits it on screen. Grid loading does not fetch purchased originals.
Opening a purchased app photo downloads the original through the tracked route,
verifies its available server size/SHA descriptor, and retains an encrypted copy.
Later views, sharing and Photos exports reuse that authorised original.

## Corrections made

- Purchased library covers now resolve through the same programme/concert image
  services as unpurchased covers. They reuse the uploaded branded JPEG instead
  of making another `gallery-covers` image from the original.
- Purchased thumbnails resolve current watermark settings and update their stored
  reference when changed; they retain watermarks. Competition sale catalogue
  assets retain the verified source SHA-256 with their programme photo identity.
- Phone image URLs carry a pixel-version tag. It changes for the relevant watermark
  or cover change, allowing existing widgets to reload the new JPEG after resource
  refresh. The tag never selects permissions or exposes private storage. Shopping
  preview URLs use the same protected variants as gallery viewing. Purchased mobile
  album cards request branded covers, matching the website.
- New app originals use asset UUID and exact original SHA-256 as their saved-copy
  identity. A changed entitlement/download URL cannot create another copy of the
  same original. Old copies keep their original encryption identity and can be
  reused/verified without redownloading. Different known original versions remain
  distinct. Incomplete/incorrect-size/checksum responses cannot become completed
  downloads; account/session boundaries remain.
- Purchased app viewing decrypts into memory for `Image.memory`, removing the
  previous write/read/delete of a full plaintext original on every view. Metadata
  reads coalesce only while in flight, scoped to the caller's async zone. Native
  export/video APIs still get a temporary file where their interfaces require it.
- After a matching upload receipt and durable local acknowledgement, uploader
  cleanup removes the confirmed generated package and older complete preparations
  of that same exact original. Every removed directory must match its manifest,
  filename, expected contents, SHA-256, byte counts and JPEG decoding. Other
  originals, unknown files, corrupt packages and incomplete staging are retained.

## What storage and processing remain

These are necessary or explicit customer/operator actions, not purchased variants:

- Camera/source original on the Mac/NAS and one private server original. The
  uploader uses one transient stable original copy for URLSession upload and
  generated staging, removed after the request/confirmed upload. It does not
  delete photographers' source originals.
- Private server preview/thumbnail and eligible cover. Source SHA identities and
  catalogue assets reference existing originals; they do not copy them into a
  second purchased directory. Gallery reads reuse prepared files. Server upload
  validation still checks hashes, JPEG decoding and geometry; those checks remain
  necessary even when resizing/watermarking ran on the Mac.
- One encrypted app original per exact photo version/account. Display decoding
  uses memory. Native sharing/Photos export uses a short-lived plaintext file;
  iOS clears it after completion, Android sharing retains it until the next
  startup/logout cleanup because the recipient may read the URI later. An explicit
  Photos/Files export is a separate customer-owned copy.
- Repeated attempts can retransmit interrupted photo bytes. Complete app copies
  and verified uploader partners are reused. Very small originals can make two
  size targets coincide; formats/branding still determine their role.
- A changed watermark or absent/damaged derivative can require regeneration.
  Old private **server** cache/profile versions are currently retained rather
  than automatically swept across event/collection references. Healthy new uploads
  and reads have the four-file model; this is not a claim of zero historical
  cache storage after administrator changes. No S3 objects or customer originals
  were deleted by this audit. A bounded, reference-aware server cache retention
  policy is still needed before claiming old versions never accumulate.
- Publicity/TV clean images, curated website branding and requested ZIPs serve
  different features. They can create additional derivatives or temporary archives.
  They cannot use the sales-watermarked JPEG as a clean publicity image. ZIP
  retention remains its existing expiry/cleanup policy.

The website currently fetches the original for paid preview and transfers it again
on a later tracked Download click. That creates no new processed/stored JPEG, but
it can use additional bandwidth. Reusing browser-held bytes while preserving
tracking is a separate optimisation. Browser `no-store`/private delivery and
access checks are retained in this audit.

## Verification and scope

The actual Swift uploader renderer processed synthetic competition and concert
JPEGs using Laravel-exported profiles/artwork. Those exact packets were then
received by the existing photo APIs in the isolated testing database. Website
purchased viewing, protected API thumbnails/covers, app metadata and tracked
original redirects returned matching bytes/SHA-256. Reading all variants left
**exactly four JPEG files** per test photo; no second cover or purchased thumbnail
was created. Current watermark changes refresh thumbnails and preserve the shared
logo cover. The website preview did not record a download; the tracked request did.

Flutter's bridge test consumes the API-generated metadata and the same native
original bytes. It verifies full-screen display bytes, one encrypted copy, no
plaintext viewing file, exact bytes passed to sharing/Photos platform channels,
no export redownload and reuse after the download URL changes. The native Photos
implementation uses creation from file URL rather than JPEG recompression.
Platform-channel mocks prove supplied bytes, not a real device's Photos result.

The fixture files live under the backend's ignored
`storage/framework/testing/photo-pipeline`, contain synthetic imagery, and are
not customer uploads. Rehearsal flags and commands are recorded in the canonical
uploader milestone. Physical iPhone testing, cloud byte-range/delivery and full
operator/catalogue rehearsal remain unverified launch work. Existing video
paired-upload/poster work is separate. No live providers, production deployment,
app-store/signing changes, Git actions or real customer media writes were performed.


Final checks: **144 Swift uploader tests**, **1,353 Laravel tests / 17,574
assertions** (with the cross-language rehearsal enabled), and **152 Flutter tests**
(with both native/backend packets supplied) passed. Flutter analysis is clean.
Scoped Sail Pint and diff checks passed. The Mac uploader rebuilt and passed its
existing strict ad-hoc signature verification; iOS simulator and Android debug
builds succeeded. Local artifacts remain under backend `apps/mac-uploader/dist`
and mobile `build/development`.

Rehearsal sequence:

1. `./vendor/bin/sail exec -T -e DANCEPRO_PHOTO_BRIDGE=1 laravel.test php artisan test --compact --filter=test_export_synthetic_native_processing_contracts_when_requested`
2. Compile/run `work/photo-pipeline-audit-2026-10-08/NativeBridge.swift` with the
   actual native `PhotoVariantPreparation.swift` and built PreparationCore objects.
   This reads the exported profiles/PNG artwork and writes the two synthetic packets.
3. `./vendor/bin/sail exec -T -e DANCEPRO_PHOTO_BRIDGE=1 laravel.test php artisan test --compact`
4. `DANCEPRO_PHOTO_BRIDGE_ROOT=/Users/davidmueller/Downloads/dancepro-api-1-migration/storage/framework/testing/photo-pipeline /Users/davidmueller/flutter/bin/flutter test --no-pub`
5. `/Users/davidmueller/flutter/bin/flutter analyze --no-pub` and
   `swift test --package-path apps/mac-uploader --parallel --num-workers 4`.

The optional rehearsal flags skip their external fixture tests in an ordinary
run; the recorded audit run supplied them and exercised both gallery types.
The fixture authentication/local-delivery environment are confined to tests and
never enable production provider success. Browser memory/download reuse and
bounded historical server-cache cleanup are next optimisations, not completed
or enabled by this audit.
