# Customer mobile API contract — 5 October 2026

The customer API is rooted at `/api/v1/customer`. Use this backend contract in
the separate DancePro Media mobile project; keep backend edits and backend test
database use in this repository. The earlier mobile gallery additions have been
retained and extended. Routes now cover shopping, purchased media, family,
recommendations, inbox/support and Studio Hub using the web business services.

## Authentication and common responses

Send `Authorization: Bearer <customer token>` and `Accept: application/json`.
JSON bodies also need `Content-Type: application/json`; uploads use multipart.
Registration/login/password reset retain the existing contract. Authenticated
routes require the explicit `customer-mobile` ability. Media routes additionally
require an active customer account, verified email and current accepted policy.
Crew tokens cannot substitute for customer tokens. Signing out revokes the token.

Success JSON uses `success`, `message`, `data`; errors use `success: false`,
`message`, `errors`. Validation failures are 422; unauthenticated requests 401;
access/policy denial 403; missing or another person's private resource 404;
expired purchased downloads 410; stale review/ZIP preparation conflicts 409.
Rate limits return 429: respect `Retry-After`, rather than repeating immediately.
Private responses use `Cache-Control: private, no-store`. Never log passwords,
family invitation tokens, entered access codes or push tokens.

Amounts are integer Australian cents, including the configured GST treatment.
Use returned charged prices and totals; checkout rechecks current selections,
permissions, pricing, discounts and credits server-side. Public identities are
UUIDs. ZIP part keys are opaque 64-character hashes, not database identities.
No storage keys, credentials or entitlement database IDs are returned.

List endpoints normally return `items`, `page`, `last_page`, `per_page`, `total`.
The original order list retains `orders`, `page`, `last_page`, `total`; library
albums retain `items`, `page`, `last_page`, `total`. Order fulfilment independently
paginates rows using `items_page` and downloads using `downloads_page`, 50 per
page. This supports orders containing a hundred photographs without truncation.

## Shopping and fulfilment

| Method/path | Purpose and body |
|---|---|
| `GET cart`, `GET favourites` | Grouped private selections, counts, quotes and `cart_group` checkout keys |
| `POST competitions/{event}/selections` | `action`: add/remove/favourite/unfavourite; `product`: photo/routine_video/routine_package; `item_uuid`; `photo_uuid` for photo |
| `POST competitions/{event}/selections/photos` | `action`: add/favourite; `item_uuid`, `photo_uuids` array; uses the existing batch limit |
| `POST concerts/{concert}/selections` | `action`: add/remove/favourite/unfavourite; `asset_uuid` |
| `POST checkout` | Required `cart_groups` array of returned keys; optional `discount_code`, `use_account_credit`; returns prepared order, 201 |
| `GET orders` | Personal order history; shared family purchases do not expose another person's order/payment history |
| `GET orders/{order}` | Original order summary contract, entitlement UUID/state and `fulfilment_url`; own prepared drafts are readable |
| `GET orders/{order}/fulfilment` | Detailed product rows, available tracked downloads, split ZIP parts and invoice URL |
| `POST orders/{order}/test-payment` | Local/testing **only**, fake driver required; `idempotency_key` UUID, `outcome`: approved/declined; disabled provider returns 503 |
| `GET orders/{order}/invoice` | Paid-owner PDF; 409 when issuer details/invoice preparation are incomplete |
| `GET purchases/{entitlement_uuid}/assets/{asset}/download` | Checks exact paid entitlement, family eligibility, expiry and revocation; logs download; follows the tracking-link redirect |
| `GET orders/{order}/photo-zips` | Paid-owner deterministic split bundle status |
| `POST orders/{order}/photo-zips/{part}` | Queue preparation, 202; repeated request while queued/processing/ready does not duplicate work |
| `GET orders/{order}/photo-zips/{part}/download` | Paid-owner ready ZIP, rechecks every entitlement; 409 until ready |

Competition galleries return `commerce` with the three current product choices,
prices (including package upgrades), ownership/selection flags and bulk discount tiers. All-routine-photos is not a
current displayed product; existing web/cart legacy selections remain supported.
Video and package ordering is available with released routine photos even when
the video has not uploaded. Do **not** show pending-video messaging in the
product or prepared checkout screen. After payment, fulfilment returns `pending`
and the message explaining that later videos appear automatically in My Gallery.
The existing fulfilment service attaches the released files without a new order.

Order ZIP preparation follows the existing bounded parts: at most 1,000 files
and 995 MB per part; split ZIPs are offered for more than ten eligible photos.
Unknown-size or individually oversized files retain their individual downloads.
The `media-archives` worker must run. Existing ZIP-ready email/inbox behaviour is
reused; registering a push device does not itself enable a live push provider.

## Browsing and My Gallery

| Method/path | Result |
|---|---|
| `GET media` | My Events, existing catalogue, grouped recommended events, unread/inbox counts and studio submissions |
| `GET gallery?media=all|photos|videos` | Purchased event/studio groups and albums; this is the top-level filter |
| `GET library/{competition|concert}/{event}` | Owned album; optional `routine` UUID, `page`; concert albums retain whole-event grouping |
| `GET library/{kind}/{event}/assets/{asset}/thumbnail` | Private purchased thumbnail; cover logo remains |
| `GET library/{kind}/{event}/assets/{asset}/preview` | Clean original photo preview; does not count as a download |
| `GET library/{kind}/{event}/photo-zip` | Existing bounded synchronous album photo ZIP; optional `routine`; large albums use order ZIP parts |
| `GET competitions/{event}?folder={uuid}&page=1` | Full added-event gallery with days, sections, competitors, photographs and commerce |
| `GET competitions/{event}/photos/{photo}?size=thumbnail|preview|cover` | Protected gallery image |
| `GET concerts/{concert}/photos?folder={uuid}&group={uuid}` | Released photo groups/albums, photos and commerce |
| `GET concerts/{concert}/photos/assets/{asset}?size=thumbnail|preview|cover` | Protected concert photo image |
| `GET concerts/{concert}` | Released concert videos, access windows and delivery links |
| `GET concerts/{concert}/media/{asset}/playback` | Existing private playback handoff; stream access rechecked before browser-session helpers |
| `GET concerts/{concert}/media/{asset}/download` | Existing original delivery, respecting download access window |
| `GET concerts/{concert}/programme` | Current protected prepared/studio programme PDF, 404 if none |

Album items include `entitlement_uuid`, readiness/expiry, `can_preview`, preview
and tracked download URLs. Expired/revoked grants do not supply clean originals.
Native previews should offer arrow/swipe navigation and download actions, with
no cart/favourite actions on purchased files. Bearer headers are required on
private API images/files. Never forward the bearer token to a different host
when following a signed storage/CDN redirect.

## Profile and families

`GET profile` returns account details, email preferences, dancers, linked studios
and studio review requests. Existing `POST profile` actions are unchanged:
`details`, `preferences`, dancer add/update/remove, studio add/remove/request and
studio-gallery verification. Changed email requires the **bearer account's**
current password and the existing verified email-change process; it does not
silently change the email. `GET studios/search?q=...` searches names only and
never publishes studio/gallery codes.

`GET family` returns manager status and public member/dancer IDs and permissions.
`POST family` uses the web action schema: save/manager/invite/cancel/remove/leave,
`member_uuid`, first/last names, email, dancer flag, programme-name aliases,
`can_view_media`, `can_purchase`. Manager permissions and the one-family rule
remain server-side. Invitation hashes are never returned.

`POST family/invitations/{member}/accept` takes the raw emailed `token` in the
body. The existing pending/expiry/email/one-family checks apply. The mobile
client can recognise the existing email link and send the member UUID/token to
this endpoint after verified sign-in. A manager may see/save family details;
non-manager members cannot change another person's permissions or names.

Concert sharing is separate from account-family membership:
`GET/POST concerts/{concert}/family-sharing`,
`POST concerts/{concert}/family-sharing/{share}/renew`, and
`DELETE concerts/{concert}/family-sharing/{share}`. Create takes
`recipient_name`, `recipient_email`, selected asset UUIDs in `assets`, and
accepted `terms`. The existing recipient limit, verification, expiry and
per-video download allowance remain. The response provides selected videos,
request counts and invitation URL. **Recipient verification/player links remain
a browser flow** with the existing session verification, not an unrestricted
native download link. Only the owner can renew/revoke that concert's share.

## Recommendations, notifications and support

`GET recommendations?filter=all|dancers|studios` returns one card per event and
unread counts. `GET competitions/{event}/recommended?filter=...` returns matching
routines and their unread flags. The whole event remains available separately.
`POST competitions/{event}/recommended/seen` takes `routines` (visible UUIDs,
maximum 100). Mark only routines actually displayed, not those outside the
current filter or an offscreen page. Opening the read APIs alone does not mark
recommendations read. Support-mode behaviour remains unchanged.

`GET notifications` returns the shared web inbox, counts and read timestamps;
`POST notifications/{notification}/read` marks an owned notification read.
`POST push-devices` takes `installation_id` UUID, ios/android platform,
`push_token`, development/production environment, app_version and device_name.
`DELETE push-devices/{device}` removes only this customer's customer-app device.
Tokens are encrypted and never returned. Customer and crew installations have
separate app scopes; crew push delivery excludes customer-app registrations.
Customer APNs/FCM delivery/provider setup remains a deferred integration.

`GET messages`, `POST messages`, `GET messages/{conversation}` and
`POST messages/{conversation}/replies` use the existing support conversations.
Create takes type general/download_reactivation, subject, message and optional
`order_uuid`, `entitlement_uuid`, `event_uuid`, attachment. Replies take message
and optional attachment. Reactivation requires an owned ready-but-expired grant;
revoked grants cannot be reactivated. Reading an owned conversation uses existing
read semantics; unrelated accounts cannot view/reply/download attachments.
`GET message-attachments/{message}` serves the protected attachment.

`GET help?q=...` searches published articles; `POST help/{article}/feedback`
takes boolean `helpful`. Article body/email content may be formatted text: render
safely in the mobile client. Notification action URLs and existing historical
booking timeline links are web destinations; map recognised own-site links to
native screens or explicitly use authenticated browser navigation. A bearer
token is not a web sign-in session. Never put it in a browser URL.

## Studio Hub

Studio access is **not inherited through families**. All operations use the
existing active Studio Hub access/linked email policy and event/studio scoping.

| Method/path | Purpose |
|---|---|
| `GET studios/{studio}/hub` | Events, applicable checklists, production progress/access codes, reserved seats and studio messages |
| `GET studios/{studio}/events/{event}` | Event details, times, current uploaded files and change eligibility |
| `POST studios/{studio}/events/{event}/requirements` | group portrait/event_details, requirements array; same confirmation semantics |
| `POST studios/{studio}/events/{event}/changes` | Existing change_type/requested_value/details or booking change schema; cutoff remains event day |
| `POST studios/{studio}/events/{event}/seats` | Existing role-code/reserved seats schema |
| `POST studios/{studio}/events/{event}/files` | Existing multipart kind programme/studio_video and files array |
| `GET studio-files/{file}` | Authorised protected studio attachment |
| `POST studios/{studio}/messages` | Existing studio message schema and optional attachment/event UUID |
| `POST studios/{studio}/messages/{email|message}/{uuid}/read` | Existing studio read action |
| `GET studios/{studio}/attachments/{attachment}` | Protected studio message attachment |
| `GET studios/{studio}/bookings` | Booking history, public event types/venues, requirements, prefill and versioned draft |
| `POST studios/{studio}/booking-draft` | Existing draft fields plus public items.*.event_type_uuid; server converts public IDs; not submission |
| `POST studios/{studio}/bookings` | Existing booking fields/requirements, public items.*.event_type_uuid (optional concert default); studio comes from route |
| `GET studios/{studio}/bookings/{booking}` | Frozen submitted summary and current timeline/quote |
| `POST studios/{studio}/bookings/{booking}/families` | final_family_count and accepted confirm_unique_families |
| `GET studio-review/{event}` | Current revision/batch, review availability, blockers, files and release state |
| `POST studio-review/{event}/feedback` | revision, batch_uuid, required feedback |
| `POST studio-review/{event}/release` | revision, batch_uuid, required accepted confirm_release |
| `GET studio-review/{event}/programme` | Current protected programme |
| `GET studio-review/{event}/videos/{file}` | Private current delivery stream |
| `GET studio-review/{event}/videos/{file}/download` | Original download **only after release** |
| `GET studios/{studio}/invoices`, `GET studios/{studio}/invoices/{invoice}` | Confirmed ledger totals/status, transfer-report state, bank details and PDF URL |
| `GET studios/{studio}/invoices/{invoice}/pdf` | Protected invoice PDF |
| `POST studios/{studio}/invoices/{invoice}/bank-transfer` | action report/cancel; balance_cents for report; does not mark invoice paid |

Review availability requires a successfully sent initial 3.5 email and current
verified uploads. Release still uses the existing current-batch, corrections,
financial and automatic Studio Hub grant/handover-email rules. New revisions
must reload after 409. Published code changes do not bypass release deadlines.

Studio card checkout remains an explicitly labelled browser payment destination
using the existing invoice flow. Live customer media payments, transactional
mail, customer push delivery and production S3/CloudFront setup/rehearsals remain
deferred until the mobile app is running. No production launch is authorised.

Concert media responses return `programme_url: null` when no current PDF is
available. My Gallery filters albums with `media=all|photos|videos` and omits
empty groups.

## Database and verification

Two additive migrations backfill public entitlement UUIDs and scope mobile push
installations to the app. Existing website entitlement links still use their
original database route key. The UUID rollback removes only the added identity,
so deployed mobile clients must stop using it before rollback. Push-scope
rollback refuses overlapping crew/customer installation IDs instead of deleting
registrations. Index creation precedes removing the older index so MySQL retains
foreign-key support; partial migration retry is supported.

Local migration, route, formatting and regression verification is recorded in
[the customer gallery milestone](../milestones/Customer-Web-Gallery.md).

## Gallery and profile parity additions — 5 October 2026

The customer API now has 89 routes. These additions extend existing contracts;
no new commerce, ZIP, invoice, programme or Studio Hub workflow is required.

### Event and album pictures

`GET media` event objects now include `thumbnail_url` alongside `cover_url`.
Both identify the same picture: a released concert Top Pic, then the configured
concert cover, then the studio logo. Registered competitions use the approved
ready cover or a ready folder cover, then the franchise/event logo. A competition
not added to the account only exposes its public logo here. Missing artwork is
`null`. Use bearer-authenticated image requests for API image URLs; never attach
the token as a query parameter. Returned thumbnails retain gallery branding.

`GET concerts/{concert}/photos` returns `children[].thumbnail_url` and
`children[].photo_count` for albums and release groups. Counts include available,
visible photos in published albums, excluding hidden and unpublished media.
Album covers use the same Top Pic/first-photo selection as the website. Group
covers use a Top Pic/first available photo across their released albums. The root
also returns `thumbnail_url` and `photo_count`; within an album, this count is the
full photo total, not the current 48-photo page length. Image access remains
subject to current studio and gallery release permissions.

### Native and external concert galleries

Both `GET media` concert entries and `GET concerts/{concert}/photos` return:

```json
{
  "photo_gallery": {
    "type": "native",
    "external_url": null,
    "url": "http://localhost/api/v1/customer/concerts/CONCERT_UUID/photos"
  }
}
```

`type` is `native`, `external` or `none`. Native published albums take precedence
when an external URL also exists. An authorised external-only gallery returns
its existing configured website URL in `external_url` and `url`, no native
children, `commerce: null`, and `photo_count: null` because its count is unknown.
`none` means no authorised photo destination. My Events entries also retain
`native_photos` as a convenience flag. Prefer `photo_gallery.type` for navigation.
Open external galleries in the browser without sending the DancePro bearer token
to that website. An unrelated account cannot request the external destination.

### Purchased concert photos

Album responses return `photos[].is_owned`, calculated from the viewer's own
paid/fulfilled orders with a payment date, using the website's purchase rules.
Unpaid orders do not mark a photo owned. Hide/disable its add-to-cart control
when true; the server also rejects buying it again. Ownership remains true
when its download window ends: reactivation is separate from a new purchase.
Family-shared access does not transfer ownership or expose the buyer's order.
Use My Gallery for clean originals and tracked downloads; gallery preview URLs
remain watermarked and do not substitute for entitlement download links.

### Improvisation

Use `GET competitions/{event_uuid}/improvisation`. It returns only the same ready
Improvisation routines shown on the web, including British/American label
variants. The event must be added/authorised; unreleased sections are omitted.

Each `routines[]` entry has `uuid`, `label`, `day_uuid`, `day`, `section_uuid`,
`section`, `position`, `thumbnail_url` and `gallery_url`. The response describes
`grouping: "day_section"` and `ordering: "programme"`. Preserve array/position
order; group on the supplied UUIDs, not alphabetically on repeated section/day
names. The shared routine folder created for an Improvisation section is
`01 Improvisation`; printed entrants are not individual customer albums.
Existing old programme folders retain their reviewed identities and labels.

Tap the routine to load the existing competition gallery query:
`GET competitions/{event_uuid}?folder={routine_uuid}` (also supplied as
`gallery_url`). Products, photo previews and purchases then use existing APIs.
The ordinary whole-event gallery also includes these ready sections, but does
not reproduce the filtered Improvisation tab by itself.

### Family editing capabilities

`GET family` returns top-level `capabilities.can_add_member`, `can_invite`,
`can_leave`. Each member returns `capabilities.can_edit_identity`,
`can_edit_permissions`, `can_edit_dancer`, `can_remove` and `can_invite`.
The manager is returned first, followed by other members in creation order.

Only the manager can edit family rows or remove/invite other people. Manager
identity and account permissions are locked in this surface; their dancer flag
and programme aliases remain editable. A linked account's name/email follows
that account's current profile and cannot be changed by the manager here.
Unlinked dancer/invitation identities can be edited by the manager. Accepted
members can leave but cannot edit other rows. Invite capability is false for
accepted and dancer-only members; resend throttling/expiry validation still
applies server-side. Flags describe UI actions, not a replacement for validation.

### Account credit

`GET media` and `GET profile` expose:

```json
{"account_credit":{"balance_amount":2500,"currency":"AUD"}}
```

This means $25 available to the signed-in account. Amounts are integer cents,
clamped to zero when the ledger has no spendable credit. Credits are private,
not shared with family members. Refresh after checkout/payment; checkout already
accepts `use_account_credit` and rechecks the balance at preparation and payment.

## Customer offline policy

This follows the agreed product plan's Access periods section and the Customer
Family Accounts decision. It applies to **completed, authorised downloads**,
including copies saved in app storage or exported to the device library:

- Completed downloads remain usable indefinitely. There is no offline expiry,
  24-hour lease, periodic revalidation deadline or requirement to redownload an
  original merely because streaming/download access later expires.
- Online streaming and new downloads still require current account access,
  release, entitlement, family permissions, revocation and expiry checks on
  every server request. Adding a code again does not restart those periods.
- Revoking access, changing family membership, signing out or disabling an
  account stops subsequent authorised server requests. Previously downloaded
  originals cannot be recalled by the backend. Do not promise remote deletion.
- A streaming buffer is not a completed permanent download. Permanent saving
  requires either an authorised tracked original download or the authorised
  mobile-version save receipt described below. Do not silently promote cached
  chunks or a gallery preview into a permanent copy.
- Keep private app files isolated by account, protect tokens and use the agreed
  encrypted app storage. Clear authentication on logout and prevent a different
  account from viewing the first account's private cache. Native-library exports
  are user-controlled copies and remain on the device.

The advertised six-month streaming and twelve-month concert download periods
retain their seven-day, 11:59pm Australia/Perth buffer. That buffer does not extend
manual restrictions or revoked grants. Purchased-photo and family invitation
windows keep their existing separate expiry rules. A token expiry is an online
sign-in condition, not an expiry imposed on already downloaded originals.

`download_behaviour` describes the intended native client functionality; this
backend session does not implement encrypted device storage, local playback,
OS-library export or offline playback tests. No offline licence/renewal endpoint
is required for the agreed indefinite-download policy. Provider and real-device
integration remain separate verification work.


## Saving a cached mobile video — 6 October 2026

The owner confirmed that this is the **smaller mobile version**, separate from
an original. A complete verified mobile MP4 can be authorised and recorded for
permanent saving without retransferring its bytes. This applies to released
concert videos and paid purchased videos (including routine videos).

### Discover the exact version

Concert video entries and active purchased-video library entries expose
`mobile_version_url`. It is a capability lookup, not a promise that a smaller
version exists for every legacy file. The endpoints are:

- `GET concerts/{concert}/media/{asset}/mobile-version`
- `GET purchases/{entitlement}/assets/{asset}/mobile-version`

Each returns the existing success envelope with:

```json
{
  "kind": "mobile_mp4",
  "version": "<64-character opaque version identifier>",
  "checksum_sha256": "<base64 SHA-256 of the complete MP4>",
  "size_bytes": 12345678,
  "mime_type": "video/mp4",
  "content_url": "<authenticated mobile-version/content URL>",
  "save_url": "<authenticated mobile-version/save URL>",
  "can_save": true,
  "offline_expires_at": null
}
```

Use this `content_url` for the mobile cache. It serves only the verified complete
`stream/fallback.mp4` rendition; it never falls back to the original or HLS
segments. The client follows its short-lived storage redirect where applicable,
without forwarding the API bearer token to another host. No storage disk/key is
returned in the JSON. The ordinary playback endpoint can choose a different
source, so its buffered bytes must not be assumed to match this descriptor.

A missing verified rendition returns 404. Only a completed upload batch with
its SHA-256, size and content type recorded, a verified video asset and matching
stored file is eligible. Legacy originals and files without this rendition
record remain on the existing original-download path. Transcoding/creating
these versions, multipart-only checksum registration and production storage
integration are not implemented by this change.

Concert descriptor/content requests default to streaming permission. Explicit
`intent=download` requests use current download permission as described below;
a new permanent save also uses current download permission. Purchased videos use the existing paid
entitlement, readiness, expiry, revocation and family-access checks throughout.
Expiry does not invalidate an already completed authorised saved copy.

### Authorise a complete cached copy

After checking the **actual complete local file** against the descriptor size
and SHA-256, retain one operation UUID and post to `save_url`:

```json
{
  "idempotency_key": "<UUID retained across retries of this save>",
  "version": "<descriptor version>",
  "checksum_sha256": "<SHA-256 calculated from the complete local file, base64>",
  "size_bytes": 12345678,
  "complete": true
}
```

The server rechecks current access and the current verified mobile file. It
returns 201 for the first authorised save or 200 with the same receipt for a
retry. The response `data` contains `uuid`, `asset_uuid`, `kind`, `version`,
`size_bytes`, `authorized_at`, `offline_expires_at: null` and
`transfer_required: false`. It contains no media payload, original download
link or redirect. Only after success should the app promote that cached copy
into permanent encrypted app storage or export it on the user's action.

409 means the local declaration does not match the current rendition, or the
operation UUID was reused for another asset/version/access context. Refresh
metadata and acquire the matching complete file if necessary; do not automatically
retransfer when the current cached file still matches. Invalid/incomplete input
returns 422. Concert access denial returns 403; purchased access denial returns
404, with 410 for an expired otherwise authorised entitlement. Retries also
recheck access; they do not reopen expired or revoked access.

The server records an **authorised, client-reported complete mobile save**,
not proof that bytes were physically written, transferred or exported. It cannot
inspect the device. Receipts are separate from original download counters and
network bytes; this endpoint does not inflate either. It records one operation
per user/idempotency UUID. Keep the receipt alongside the version locally.
Re-exporting the same permanent copy is a local operation, not another save
request. Dedicated invitation-based concert family downloads retain their
existing limited-download flow and are not supported by these new endpoints.

The indefinite offline policy above applies to these authorised smaller copies.
Native cache hashing, promotion, encryption and OS export still require device
testing. See [the decision](../decisions/Customer-Mobile-Cached-Video-Saves.md).


## Concert selection folders — 6 October 2026

Every concert-photo selection in `GET favourites` and `GET cart` now includes
`folder_uuid` and `folder_name`, identifying the selected asset's released photo
album (`MediaCollection` UUID and current name). These match the `uuid` and
`label` of an album returned by the concert photo gallery. They are not the
concert UUID or a parent release-group UUID. The same fields are null for
competition selections, which retain their existing routine/section fields.
No access, prices, grouping or selection flags change.


## Concert photo roots and combined-release context — 6 October 2026

`GET concerts/{concert}/photos` without `folder` or `group` now returns that
concert's own released album cards, matching the web. Shared announcement/release
groups do not replace the event root. `group_uuid` is null until a group is
explicitly requested. Dress Rehearsal retains its existing flat portrait gallery
when its own photos are in one album. No photos or album assignments were moved.

`children[]` album cards include `event: {uuid, kind, title, date}` for the album's
owning concert. Existing `?group={release-group-uuid}` browsing still supports
combined albums; identify the concert using this per-album event context.
When an album is selected, root `event` and `selected.event` identify its actual
owning concert, while `requested_event` records the concert in the request URL.
`has_video` and the new `video_url` target the selected album's owning concert;
`video_url` is the authenticated `GET concerts/{concert}` API URL or null when
no released video exists. Existing protected thumbnail/preview paths and pricing
retain their shared-gallery access checks. Release groups, media storage,
favourites, carts, orders and album associations are unchanged.

Read-only local Energy verification returned Junior 39 albums/292 photos,
Senior 33 albums/202 photos and Dress Rehearsal 34 photos directly. The mobile
client should retry these roots and check preview, shopping and video navigation.


## Shopping display parity — 6 October 2026

`GET favourites` and `GET cart` shopping `groups[]` now additionally expose:

- `date`: quote event date as `YYYY-MM-DD`, or null. Studio-scoped carts retain
  the existing quote's representative event date; this is not a date range.
- `logo_url`: existing quote event/studio logo URL, or null.
- `display_subtotal_amount`: the web display subtotal, falling back to
  `subtotal_amount` for groups without special display pricing.
- `director_discount_amount`: the web director discount, or 0.
- `principal_price`: boolean indicating eligibility for studio principal photo
  pricing, including concert favourites. Competition groups return false.

Each `selections[]` additionally exposes:

- `photo_filename`: competition individual-photo filename from the shared quote
  detail, or the concert asset's original filename with display-name fallback.
  Non-photo competition products and unavailable filenames return null.
- `display_amount`: shared web display line price, falling back to the charged
  line `amount`. Both are integer AUD cents before the group bulk discount.
  Like `amount`, this is null when the selection has no priced cart line (for
  example a favourite which has not been added to the cart).

Principal concert photos currently have `amount: 100` and
`display_amount: 1000`. The group shows the matching director discount so the
app can reproduce the web presentation without changing what is charged.
For two such photos, `subtotal_amount: 200`, `display_subtotal_amount: 2000`,
`director_discount_amount: 1800`, `discount_amount: 0`, `total_amount: 200`.
Group totals describe existing cart pricing, not a new quote for all favourites.
No pricing calculations, checkout rules, grouping, access, photos or assignments
were changed. The root `director_discount_amount` already existed and remains.


## Ownership, studio context and video download intent — 6 October 2026

Concert selections in `GET favourites` and `GET cart` now return `is_owned`
and `can_add`. They use the same direct paid/fulfilled order-asset ownership
as concert photo gallery ownership and duplicate-purchase rejection. Unpaid
orders do not count. A borrowed family purchase is not a direct purchase by
this account; existing web purchase rules stay authoritative. Released accessible
unowned selections return false/true; owned selections return true/false.
No ownership is inferred from filenames. Competition `can_add` remains unchanged;
its shopping `is_owned` field is null (use existing competition commerce ownership).

Concert event resources now include flat `studio_uuid` and `studio_name`:
My Media event/purchase cards, concert media detail, concert photo root/children/
selected/requested event context, purchased library event resources and concert
album cards. Shopping concert groups also include `studio_name` beside the
existing `studio_uuid`. Values come from the owning concert's studio, including
mixed release groups. A missing/deleted studio yields null, not a guessed name.

### Smaller video during download-only access

`GET .../mobile-version` and its `/content` route accept `intent=stream|download`.
Omitted intent is `stream`, preserving current playback checks. Invalid intent
returns 422. An explicit `intent=download` checks current download access,
including release, account/family permission, revocation and the existing download
window. It does not reopen the streaming window.

Concert video rows and active purchased-video library items expose
`mobile_version_download_url` beside `mobile_version_url`. Use the former for an
explicit cloud/download action. Descriptors return `intent`, `can_stream` and
`can_save`; the returned `content_url` carries the same intent. Download intent
content is served with attachment disposition (or its short-lived private storage
redirect). Save only after the complete local checksum/size matches and the
existing save endpoint authorises a receipt. No original fallback is introduced.

A concert in its download-only period can therefore return
`intent: download, can_stream: false, can_save: true`. Complete the download and
receipt first; playback of the completed authorised local copy follows indefinite
offline retention. Do not put download-only content in the normal streaming player
or auto-save it merely to bypass the streaming window. Both expired or revoked
access deny new delivery/saving. The configured private competition disk is also
supported for registered verified mobile renditions; public/arbitrary disks are
not accepted. Invitation-based limited concert sharing remains a separate flow.

Video verification/reset and paired-uploader details are in the
[video contract](Concert-Mobile-Video-and-Paired-Upload-Contract-2026-10-06.md).
No account verification or password-reset API was added in this video task.


## Competition shopping date ranges — 7 October 2026

Competition shopping `groups[]` in `GET cart` and `GET favourites` now include:

```json
{"date_range":{"start":"2026-11-06","end":"2026-11-15"}}
```

Both bounds use every dated shift belonging to that competition, not just the
selected routine's day or uploaded/released media. Sorting ignores creation order,
duplicate morning/afternoon dates and undated shifts. Gaps and month/year crossings
are retained as the earliest/latest scheduled dates. This uses the same bounds
as the web event date-range display; competition shifts are eager-loaded together.

With no dated shifts, fall back to the existing event date for both bounds. A
single scheduled date also produces equal bounds. If neither scheduled dates nor
an event date is known, both bounds are null. Concert groups return `date_range:
null`; this change does not infer a studio-wide concert span. The existing `date`
field is unchanged, including when it differs from the first scheduled date.
Display one date for equal bounds; otherwise format the range locally. No event
schedules, media, access, pricing, grouping or routes were changed.


## Shared photo versions and original integrity — 8 October 2026

Purchased/unpurchased photo grids share watermarked thumbnails; album cards
share logo covers. Purchased clean viewing/downloads use the existing original.
Owned-library photo items include optional `original_sha256` (lowercase full-file
hex from verified source metadata) and existing `size_bytes`. Clients use both
when supplied to verify saved bytes and identify an exact original independently
of its entitlement/download URL. Legacy descriptors without SHA retain their
existing authorised copy behaviour. No new access or purchase permission is
implied by SHA, version tags or source identities.

Photo image links may include a `v` pixel-version query tag. It refreshes client
widgets after relevant watermark/cover changes; the image endpoint still resolves
current server settings and normal authorisation, rather than trusting the tag.
Cart/Favourites now include explicit `preview_url` pointing at that same protected
large watermarked version. Mobile purchased album covers use `size=cover`, while
individual purchased tiles use `size=thumbnail`, matching the web versions.
See the photo pipeline audit for version sharing and cross-language checks.
