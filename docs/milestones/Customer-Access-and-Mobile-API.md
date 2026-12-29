# Customer access and mobile API foundation

## Admin support access — 1 October 2026

- Added **Act as** beside account actions and customer/crew Message Centre threads;
  studio threads list the actual active accounts to choose from.
- Account search includes customer, studio, crew and admin users. Support requires
  an active administrator and target and expires after 30 minutes. The explanation
  prompt is hidden by default; `SUPPORT_ACCESS_REQUIRE_REASON=true` re-enables it
  for a future multi-admin rollout. Auditing remains enabled with a default reason.
- The persistent banner identifies the target and returns to the real admin account.
  Profile/gallery/studio/event/message support uses the target's existing access.
- Server-side route restrictions block payments, invoices, financial screens,
  security changes and administrator tools. Crew bank fields are hidden and cannot
  be changed through support requests. Session concert unlocks are not inherited.
- Added actor-linked session/action audit records with recent history on the Act as
  page. [Architecture and restrictions](../decisions/Admin-Support-Access.md).
- Verification: focused suite passed (10 tests, 103 assertions); full Sail suite
  passed (1,131 tests, 12,193 assertions). Migration ran locally; rollback order
  reviewed. Route list, changed-file Pint and `git diff --check` passed. An initial
  overlapping test run was stopped and rerun sequentially against the test database.
  The browser verification tab required sign-in, so no authenticated browser
  walkthrough was performed; rendered pages are covered by the feature tests.
- Follow-up verification with optional explanation and shared header: full Sail
  suite passed (1,134 tests, 12,258 assertions), with route list, Pint and diff
  checks passing.
- Next: exercise Act as from a customer or studio conversation against a real
  support issue. No commit or push requested.

## Completed locally

- Concert video code groups can be created for one studio/year, assigned to
  concerts, released once, extended with later concerts and have their code
  replaced. Hashes remain server-side and changes are audited without code values.
  Release starts six-month streaming and
  twelve-month download periods; later additions do not restart them. Existing
  per-concert passwords and grants continue to work.
- Customer signup records an explicit acknowledgement of the published Terms
  and Privacy Policy and sends a signed verification link. Existing web customers
  without current acknowledgement are prompted. Media pages require verification
  and current acknowledgement for customer accounts.
- `/api/v1/customer` provides customer-only mobile tokens, onboarding state,
  profile, My Media, event codes, ready competition galleries and previews, and
  concert playback/download entry points for one iPhone/Android contract.

## Validation and remaining work

The feature and regression suite covers group release/expiry, later concerts,
code rotation and audit history, account verification, policy acknowledgement,
token scope and revocation, and web/mobile media access. The full Sail suite
passes (593 tests, 5,113 assertions); `sail artisan route:list` reports 406
routes; Pint and `git diff --check` pass. The three new migrations ran locally.
Their down methods remove only the new group, audit and policy-version schema;
no existing concert passwords, grants or accounts are deleted by the forward
migrations.

Before production, review the current policy content/version and email delivery
configuration, create real code groups, and test their release dates with actual
concert availability. Next build both phone clients against the shared API and
add guest access, reactivation checkout, reminders and device-local saving in the
later plan stages.

## Web-to-mobile handover — 5 October 2026

The [web launch audit](../handbook/Web-Launch-Audit-2026-10-05.md) identifies 88
current v1 routes, including 19 customer routes, and 46 staff uploader routes.
Customer mobile is not complete merely because these foundations exist. Map
web parity for family accounts, Studio Hub review/release, My Gallery, unread
recommendations, cart/payments/orders, archives and notifications before building
screens. Live customer checkout remains an implementation gap shared by web and
mobile; the studio-invoice Braintree gateway is a separate workflow. This session
did not create or change API routes or start a mobile repository.

## Owner sequencing follow-up — 5 October 2026

Live payments, mail and online storage are deferred until the mobile app is
running. The [concrete handover](../handbook/Customer-Mobile-Handover-2026-10-05.md)
maps current routes and the remaining parity work. Next implement shared
customer contracts before mobile screens; no client project or API changes
were made in this web cleanup. Provider rehearsal remains required for launch.

## Customer mobile API parity — 5 October 2026

Implemented locally: 88 registered customer routes cover My Gallery, competition
and concert products/selections, favourites/cart, checkout and order fulfilment,
tracked individual and queued ZIP downloads, customer families and concert
sharing, recommended event/routine unread counts, notifications/support/help,
profile, Studio Hub, bookings, current concert review/release, programmes and
studio invoice information/transfer reports. Thin native controllers reuse the
website's business services and permission checks. Existing gallery work from
the mobile project was retained and extended; backend work now belongs here.

Released photos permit ordering the routine video/package before video upload.
Preparation status appears only after payment; ready media is attached through
existing fulfilment. Hundred-photo orders use paginated downloads and the shared
queued ZIP workflow. Family-shared media does not expose another member's orders.
A separate customer push audience prevents registrations interfering with crew
notifications. Email changes validate the current bearer account's password.

Two migrations ran locally: public entitlement UUIDs (website route keys remain
unchanged), and per-app push registration uniqueness. Rollback behaviour was
reviewed: UUID removal only removes the added field; push rollback refuses
conflicting installations instead of deleting registrations. Index creation is
ordered to preserve the MySQL foreign key, with partial retry supported.

The [API contract](../handbook/Customer-Mobile-API-Contract-2026-10-05.md) records
endpoints, request examples, amounts, pagination, browser handoffs and errors.
Customer live payment/provider integration, production email/remote storage,
customer push delivery and native device saving remain deferred. Local fake
payments are restricted to local/testing with the fake driver.

Verification: final full `sail artisan test` passes **1,321 tests / 17,042
assertions** (417 seconds). The focused customer/gallery/crew-push checks pass
**30 tests / 200 assertions**. `sail artisan route:list --path=api/v1/customer
--json` succeeds with 88 unique named routes; all 81 onboarded routes have private
API middleware. Scoped Sail Pint, handbook links and `git diff --check` pass.
Both additive migrations ran successfully locally; down behaviour was reviewed.
The working tree was reviewed on `management-hub-mobile-api`; unrelated changes
remain untouched.

Next connect the native screens to this contract, then perform the deferred
provider/production rehearsals before public paid rollout. No branch, commit,
push, PR or deployment was made.

## My Events catalogue logo fix — 5 October 2026

The mobile report identified an unhandled null event type in the logo lookup.
The root cause was the available-competitions query selecting only id, UUID,
name and date: valid competition types were omitted from hydrated models. It
now selects event type, contact ID and own logo, and eager-loads the competition
contact. The model also safely falls back to its own logo or null when a partial
model has no event type. Existing logo precedence and access gates are preserved;
no stored event types or registrations were changed.

A regression covers the authorised catalogue with available competitions,
missing/own-logo output, partial-model fallback and unchanged access denial.
Read-only verification of Gustomer Accountford loads 4 My Events and 17 available
competitions. Verification: final `sail artisan test` passes **1,323 tests / 17,063
assertions** (615 seconds). Focused catalogue/mobile/reset/verification checks
pass **18 tests / 157 assertions**; scoped Sail Pint, documentation links and
`git diff --check` pass. No routes or migrations changed in these two fixes.
The working tree was reviewed; unrelated changes remain untouched. No commit,
push or deployment was made. Next the mobile client should retry My Events
with its current token.

## Native gallery/profile parity follow-up — 5 October 2026

Added authorised event covers with logo fallbacks; concert album/group covers
and visible released photo counts; native/external/none photo-gallery descriptors;
direct purchased concert-photo state; explicit family editing capabilities and
linked-account identity output; private AUD account credit in cents. Native
Improvisation uses a thin dedicated route over the existing ready web routine
service and opens albums through the existing folder query. Shared day/section
UUIDs and positions preserve programme order. The API now has 89 customer routes.
No additional commerce, order, invoice, programme, ZIP or Studio Hub APIs were
created. No database migrations or offline lease were introduced.

The [API contract](../handbook/Customer-Mobile-API-Contract-2026-10-05.md) documents
all fields and the existing indefinite completed-download policy, per-request
online expiry/revocation and limits of recalling downloaded files. Device-local
storage/playback and production provider integration are still unverified.

Verification: `sail artisan test` passes **1,328 tests / 17,132 assertions**
(419 seconds). Focused mobile/gallery checks pass **66 tests / 703 assertions**.
Scoped Sail Pint, all 89 customer routes (no duplicate names), documentation
links and `git diff --check` pass. Read-only verification of Gustomer Accountford
loads the new picture, gallery and AUD credit fields. The working tree was
reviewed; unrelated changes remain untouched. No commit, push or deployment
was made. Next wire the existing native screens to these fields and test
device storage at its implementation stage.


## Cached mobile video save authorisation — 6 October 2026

Owner clarified that permanent cached saves use the smaller mobile version.
Added protected verified fallback-MP4 descriptors/content and idempotent cached
save authorisation for concert and purchased videos. Reuses current account,
release, paid entitlement, family, expiry and revocation services. Save receipts
are separate from original-download counters and return no media bytes.
New receipt-table migration has a simple table-only down operation; legacy
files without verified smaller outputs continue to use original downloads.
The API contract and cached-save decision document app/server responsibilities.

Verification: `sail artisan test` passes **1,333 tests / 17,196 assertions**
(467 seconds); focused mobile/gallery checks pass **71 tests / 755 assertions**.
Scoped Sail Pint, all 95 customer routes (no duplicate names), documentation
links and `git diff --check` pass. The receipt migration ran successfully locally
and its table-only down behaviour was reviewed. Working-tree status was reviewed;
unrelated changes remain untouched. Next connect native cache hashing, receipt
handling and permanent encrypted storage/export; test on devices. Production
rendition generation/storage remains deferred. No commit or deployment.


## Concert favourites/cart folder context — 6 October 2026

Added `folder_uuid` and `folder_name` to concert-photo selections in both native
favourites and cart. Reuses each asset's already eager-loaded collection; no
extra query, route or migration. Competition routine/section output is unchanged.
The existing customer shopping/checkout regression now checks the folder fields
on both surfaces. Contract updated. Verification: `sail artisan test` passes
**1,333 tests / 17,200 assertions** (486 seconds). Scoped Sail Pint, documentation
links and `git diff --check` pass. Working-tree status reviewed; unrelated changes
remain untouched. No routes, migrations, commit or deployment. Next wire these
fields into the native favourites/cart preview.


## Concert gallery root parity — 6 October 2026

Reviewed the mobile album-mixup handover. The native mapper replaced own-event
albums with release-group cards, causing the app's single-choice navigation to
open a combined announcement batch. Changed only the mobile mapping: the root
now uses shared web own-event collections, while explicit groups retain their
combined view. Cards and selected albums now carry owning-concert UUID/title/date;
root requested-event context stays explicit and video links identify the owner.
Removed the unused automatic group-card mapper. No associations/media changed.

A regression covers two concerts and a flat rehearsal sharing one release batch,
explicit combined-group browsing, actual selected concert/video context and
unrelated-account denial. Focused checks pass 32 tests / 280 assertions. Read-only
Energy verification returns Junior 39 own albums/292 photos, Senior 33 own albums/
202 photos and Dress Rehearsal 34 portraits directly. Full `sail artisan test`
passes **1,334 tests / 17,233 assertions** (452 seconds). Scoped Sail Pint,
documentation links and `git diff --check` pass. Working-tree status reviewed;
unrelated changes remain untouched. Next retry the three galleries in the native
simulator and check their preview/shopping/video links. No routes, migrations,
commit or deployment.


## Shopping web display fields — 6 October 2026

Mapped quote date/logo, display subtotal, director discount and principal flag
onto shopping groups, and filename/display line price onto selections. The
shared event quote now carries its already calculated principal flag into
favourites as well as studio carts; pricing and grouping are unchanged.
Contract documents cents, null unpriced lines, principal display/charge totals
and non-photo filenames. Added a two-concert principal regression and extended
normal concert/competition shopping checks. Focused checks pass **25 tests /
270 assertions**. Full `sail artisan test` passes **1,335 tests / 17,277 assertions**
(461 seconds). Scoped Sail Pint, documentation links and `git diff --check` pass.
Working-tree status reviewed; unrelated changes remain untouched. Next wire these
display fields into the native shopping layout/controls. No routes, migrations,
commit or deployment.


## Concert ownership, studio context and download-only mobile delivery — 6 October 2026

Forwarded existing direct paid ownership into native concert cart/favourites
`is_owned`/`can_add`, matching server duplicate-purchase rejection. Added studio
UUID/name to concert cards, media/gallery/selected event and purchased-library
resources. Added validated stream/download intent to mobile descriptors/content;
explicit downloads can use the download window without reopening streaming.
Registered rendition delivery now accepts the configured private competition disk.
No photos/assignments, account verification/password-reset APIs or access periods
changed. The mistaken account-auth additions were removed before verification.

The video verification/reset contract records local integrity, receipt/retry and
reset responsibilities. The owner-approved v3/v4 encoding profiles are recorded;
the event-scoped paired transport is a documented proposal, **not implemented or
owner-approved as a wire API**. Existing original-only event endpoints remain
unchanged and the uploader must retain its waiting state. Provider/native-device
and paired-event integration remain follow-up work. Focused checks pass **44
tests / 451 assertions**. Full `sail artisan test` passes **1,338 tests / 17,321
assertions** (493 seconds). Scoped Sail Pint, documentation links and
`git diff --check` pass. Working-tree status reviewed; unrelated changes remain
untouched. No routes or migrations were added, and no commit or deployment was
made. Next wire metadata/download intent in the app and implement the reviewed
paired transport through the existing event/ingest services.


## Competition cart/favourites scheduled date range — 7 October 2026

Added structured `date_range` bounds to competition shopping groups, using all
scheduled shift dates with existing event-date/unknown fallbacks. Web display and
API share one model bounds helper; the existing `date` and web wording remain
unchanged. Quote queries eager-load competition shifts. A regression checks both
APIs against shuffled/duplicate/undated shifts, month crossing, missing-shift and
single-day fallbacks; existing web scheduling assertions cover unknown dates.
Contract updated. Focused checks pass **29 tests / 349 assertions**. Full
`sail artisan test` passes **1,339 tests / 17,339 assertions** (458 seconds).
Scoped Sail Pint, documentation links and `git diff --check` pass. Read-only
Express event ranges match SQL MIN/MAX scheduled dates; EDC1126 currently spans
6–8 November 2026. Working-tree status reviewed; unrelated changes remain
untouched. Next use the structured range in the native shopping display.
No routes, migrations, commit or deployment.
