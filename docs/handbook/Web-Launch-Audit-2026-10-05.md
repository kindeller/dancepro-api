# Web launch audit — 5 October 2026

## Decision

The web application has extensive locally working customer, studio, crew and
administrator workflows. It is **not yet ready for unrestricted paid public
launch**. Customer media checkout is still a local simulation, and production
storage, delivery and operational checks require a live rehearsal. Starting the
mobile client must not hide these remaining web launch requirements.

This audit inspected the agreed product plan, roadmap, active milestones,
deployment code, route inventory, shared interfaces, security boundaries and
media/payment processes. Automated checks cover the complete PHP suite and
representative real browser pages on desktop and phone. They do not constitute
a manual review of every possible record, historical programme or device.

## Agreed next stage — 5 October 2026

The owner has deferred live payments, production mail and online storage setup
until the mobile app is running. Continue local web/mobile development with the
existing test services; these remain explicit pre-launch requirements for both
clients. No live provider integrations are claimed complete by this deferral.

The local follow-up blocks fictional default seeding outside local/testing and
adds PHP GD (JPEG/PNG/WebP), EXIF and ZipArchive checks to production validation.
It does not delete existing demo records, alter the deployment script, or call
external providers. Production validation checks the executing runtime; the web
and worker runtimes still need matching configuration during rollout.
Follow-up verification: **1,295 PHP tests / 16,720 assertions** pass; scoped
Pint, whitespace and handover-link checks pass. See the
[mobile handover](Customer-Mobile-Handover-2026-10-05.md) for the next local work.

## Corrections made

| Area | Correction | Evidence |
| --- | --- | --- |
| PHP dependencies | Laravel 13.19 → 13.34, CommonMark 2.10.0 → 2.10.3 and Flysystem 3.35.2 → 3.36.0, within the existing major-version constraints | Composer audit found four advisories before the update and none afterwards |
| Native programme photos | Use configured private competition/concert disks, retaining the stored disk/key on retries and duplicate receipts | Upload regression test with a separate event disk |
| Watermarked previews | Read remote originals through bounded private temporary files; retain verification, cache locking and completed-file publication | Remote preview, size-limit and cleanup-on-error tests; no AWS access used |
| Purchased gallery | Reject original identities already attached to another album; regenerate missing cached photo thumbnails from the protected original; retain authenticated album checks and clean purchased large previews | Missing-thumbnail regression test |
| ZIPs | Store generated archives on a configured private shared disk; preserve entitlement checks, per-file tracking and existing archive reuse | Original-source/destination-disk archive tests |
| Production validation | Reject non-durable/private photo and archive disks when those features are enabled | Configuration validation tests |
| Security feedback | Do not flash access codes, current passwords or payment nonces into old input following a storage failure | Storage error regression test |
| Crew roles | Keep the role matrix inside its own scroll area and prevent role-field grid expansion | Desktop/mobile overflow check |
| Product language | Remove the retired routine-wide photo product from the competition information page and release email; use the three current products | Exact-copy migration preserves staff edits and supports rollback |
| Naming and links | Studio Hub accessibility label, obsolete welcome registration reference, literal route/asset and controller-action integrity checks | Interface reference tests |
| Deployment instructions | Correct contradictory statements about automatic backups and Vite builds | Compared with the checked-in deployment script |
| Browser verification | Update stale test controls/labels and add repeatable public/customer/crew/admin page, script, image and overflow checks | Browser suite |

Maintainer advisories: [Laravel debug-page XSS](https://github.com/laravel/framework/security/advisories/GHSA-jh5r-qr3c-85q8),
[CommonMark table denial of service](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3q6v-r5mr-hxv8),
[CommonMark raw HTML bypass](https://github.com/thephpleague/commonmark/security/advisories/GHSA-97jj-33gv-5xf9),
[Flysystem malformed-path bypass](https://github.com/thephpleague/flysystem/security/advisories/GHSA-cxf4-7mrp-vvpr).

## Workflow review

| Journey | Current implementation and audit boundary |
| --- | --- |
| Accounts and access | Sign-in/onboarding, verified access, case-insensitive codes, franchise code versus internal competition code, linked studios and family account permissions have feature coverage. Public/crew/customer/admin entry pages are included in browser checks. |
| Competition preparation | Programme approval, optional day/date labels, stable routine identities, shared corrected folder names, improvisation structure and zero-padding retain their existing services and tests. Dates do not prohibit historical/testing uploads. |
| Competition upload and release | Per-role reserved/verified files and automatic section completion remain separate from whole-event completion. Required contributions gate section release; incomplete earlier sections can be flagged. Recommendation access follows released sections. |
| Competition customer experience | Event cards group recommended routines; unread markers remain per customer and support access does not consume them. My Events permits full-event browsing. Video/package ordering precedes video receipt; readiness information remains after successful checkout. |
| Competition communications | First-section guest welcome is automatic. The final all-media-ready message is reviewed/sent after the event and verification, with distinct guest/account/organiser versions. Organiser Top Pics access is signed, bounded and event-specific. |
| Concert preparation/review/release | Supplied studio files remain separate ordered files with delivery names. Successfully sent initial review email gates studio review/release. Review downloads remain unavailable. Group release/handover, shared codes and linked Studio Hub users retain their existing behaviour. |
| Purchased media | Authorisation, paid asset identities, readiness-based periods, expiry/revocation, preview versus tracked download, deferred videos and private ZIP delivery have feature coverage. A 100-photo preview/order regression protects payment from shared request throttling. |
| Roster and crew | Draft consecutive competition-shift cautions, leader eligibility/exclusivity, chronological shifts, grouped time saves, meaningful re-acknowledgement and afternoon pre-start exemptions retain feature coverage. |
| Admin and reporting | Five menu groups, sentence-case labels, invoice status tags, competition/concert tracker tasks, GST-inclusive media sales plus paid studio invoices and event revenue preserve the agreed structure. |
| Support | Actor-linked support access permits selected edits, blocks financial/security actions and leaves notification/recommendation read state unchanged. Ordinary crew cannot enter Admin. |

These are code/test-backed behaviours, not proof of production delivery or a
claim that every combination of real event data has been exercised manually.

## Remaining launch gates

1. **Customer payments:** `PaymentGateway` currently binds only the local fake
   gateway or `DisabledPaymentGateway`. The customer checkout page has test
   controls locally and an unavailable state outside that mode. Implement live
   tokenisation, provider charging/reconciliation, settlement and refund handling
   before accepting real media orders. Existing studio invoice Braintree code
   does not enable customer checkout. Apple Pay, Google Pay and PayPal must be
   verified individually; they are not implicitly enabled by the SDK dependency.
2. **Production media rehearsal:** enable native photos only after checking the
   private disks and operating limits. Verify an actual P1/P2 upload, section
   release, watermarked preview, paid original, deferred video and ZIP from S3.
   Test CloudFront playback, seeking and expired access. Local filesystem fakes
   are deliberately not presented as AWS verification.
3. **Existing files and persistent storage:** copy/reconcile any records pointing
   at the current Mac's local files before moving the database. No automatic
   record relabelling or source deletion was performed. Generated previews may
   be regenerated; custom watermark artwork, TV advertising and other existing
   local operational assets still need a persistent-volume inventory/transfer.
   Do not treat a fresh deployment directory as durable storage.
4. **Mail and background work:** verify real transactional sender/domain delivery,
   scheduler, supervised queue workers, retries, failed-job alerting and worker
   restart during deployment. Instantiating a mail transport does not prove
   receipt of an email. Exercise review/release and ZIP-ready messages in a pilot.
5. **Deployment/recovery:** complete the existing production launch checklist,
   HTTPS/session/2FA configuration checks, backup restore rehearsal and rollback
   record. Run production validation on the production host. The dependency
   checker includes write/delete storage probes; it was not invoked against AWS
   during this audit. Follow the repository's exact-target deletion approval rules.
6. **Production data and commercial review:** exclude fictional demo accounts,
   galleries, rates and transactions; confirm current price lists, bank payee,
   licence/copyright wording, privacy, download periods and contact destinations.
   The policy text audit is not legal approval.
7. **Representative pilot/load:** perform the section-26 scenarios in the product
   plan with real crew laptops and one studio group. Include slow/interrupted
   uploads, a large photo order, deferred video, blocked/unpaid release and ZIP
   queue delays. Local instant ZIP creation is not a production speed guarantee.

Use [Production launch checklist](Production-Launch-Checklist.md) and
[Deployment](Deployment.md) for the operational record. No deployment, branch,
commit, push or production credentials change was performed in this session.

## Production photo settings

Local/testing defaults retain private local storage. Production defaults select
the private event disks; activation is deliberately explicit:

```dotenv
PROGRAMME_PHOTO_UPLOADS_ENABLED=true
PROGRAMME_COMPETITION_PHOTO_DISK=s3_competitions
PROGRAMME_CONCERT_PHOTO_DISK=s3_concerts
MEDIA_ARCHIVE_DISK=s3
```

The archive disk must be private and shared/durable. Existing files retain their
recorded disk. Originals are not moved by these settings. Preview caches and
bounded temporary processing require private writable local space, appropriate
PHP memory and request/upload limits, and disk-space monitoring. An archive can
take longer on remote storage; preserve the queued order-ZIP path for larger
orders rather than promising instant responses.

## Mobile handover

The API work has already started: the inspected inventory has **88 `/api/v1`
routes**, including **19 customer routes**, plus **46 staff uploader routes**.
Reuse the current customer auth, verification/onboarding, profile, My Media,
event-code, competition browse/photo, concert playback/download and studio
file/seat endpoints. Existing crew endpoints and security tests are separate
from a finished customer mobile app.

Before building customer screens, map web-to-API parity for My Family, Studio
Hub approval/release, My Gallery albums, unread routine markers, favourites,
cart/checkout, order invoices and deferred media, archive request/status,
notifications, code failures and account settings. Add missing contracts to
`app/Features/`; do not create a second commerce or entitlement implementation.
Prioritise a real payment-to-entitlement vertical slice shared by web and mobile.

Use [Customer access and mobile API milestone](../milestones/Customer-Access-and-Mobile-API.md)
and [Integrated media product plan](../specifications/Integrated-Media-Product-Plan.md)
as the next project's handover. A separate mobile client repository is a later
explicit action; this audit does not create one.

## Verification record

Browser suite: **28 checks passed**, including **66 page states at desktop and
phone sizes** (10 public, 40 admin, 9 customer and 7 crew). The final full PHP
suite passes **1,292 tests / 16,710 assertions** (437 seconds).

Already verified: dependency audits clean, production Vite build, Blade view
compilation, route cache build/clear, local migration application and scheduler
inventory. Scoped Pint and whitespace checks pass. The full PHP run includes
the new remote-photo, archive, configuration, thumbnail, copy, sensitive-input
and interface-reference regressions. Live-provider checks remain open.
