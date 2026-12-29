# Customer mobile handover — 5 October 2026

## Backend parity update

The customer backend now registers 95 customer routes, including cart, checkout,
orders and tracked downloads, family management, recommendations, messages,
Studio Hub, review/release, bookings and studio invoice details. Use the
[customer API contract](Customer-Mobile-API-Contract-2026-10-05.md) for current
endpoints, request bodies, permissions and pagination. The foundation inventory
and remaining-work list below record the earlier audit; the contract supersedes
those API gaps. Native screens and provider integration remain separate work.

## Delivery sequence

Finish locally verifiable web corrections, implement customer API parity and
build the mobile client. At the owner's request, live payments, real email and
online media storage setup follow once the mobile app is running. All three
must be verified before public paid rollout. Use local/private files, Mailpit
and the existing test gateway for development; never simulate paid provider
success in production.

## Reuse the existing customer API

All paths below start with `/api/v1/customer`. These are registered routes,
not a guarantee that every web screen has a matching mobile contract.

| Capability | Existing endpoints |
| --- | --- |
| Account registration and authentication | `POST register`, `POST auth/login`, `POST auth/forgot-password`, `GET auth/me`, `POST auth/logout` |
| Verification and policy onboarding | `POST auth/resend-verification`, `POST policy` |
| My Media and profile | `GET media`, `POST profile` |
| Add/browse competition | `POST competitions`, `GET competitions/{schedulingEvent}` |
| Competition previews | `GET competitions/{schedulingEvent}/photos/{photo}`, `GET recommendations/{schedulingEvent}/{item}/{photo}/thumbnail` |
| Add/browse concert | `POST concert-codes`, `GET concerts/{concert}` |
| Concert delivery | `GET concerts/{concert}/media/{asset}/playback`, `GET concerts/{concert}/media/{asset}/download` |
| Existing studio operations | `POST studios/{studio}/events/{schedulingEvent}/seats`, `POST studios/{studio}/events/{schedulingEvent}/files` |

Customer tokens are distinct from crew tokens. Protected media routes require
verified/policy-complete customer onboarding. Reuse existing authorisation and
tracked delivery, including response/redirect behaviour; do not assume every
endpoint returns the same kind of JSON. Inspect controller resources and tests
when agreeing the client contract.

## Remaining parity work, in build order

| Work | Shared behaviour to preserve |
| --- | --- |
| My Events / recommendations | Full added-event access, All/My dancers/My studio filters, per-customer unread counts and visibility-based marking; support access leaves markers unread |
| My Gallery | Owned event/routine albums, All/Photos/Videos at the top level, clean purchased originals, download tracking and expiry; regenerate watermarked thumbnails |
| Family and studios | Member permissions, dancer/profile editing, invitations, Studio Hub eligibility and review/release gates |
| Favourites, cart and order review | Current three competition products, quantity/bulk discounts, per-account private cart, orderable video/package once photos are released |
| Checkout / fulfilment | Reuse order totals and entitlements; provider payment later. Pending videos are explained after successful checkout and attach to My Gallery when ready |
| Archives and notifications | Authorised archive request/status/download, readiness notification, retries, notification preferences/read state and device registration |
| Account and support | Settings, policies, sign-out/revocation, code error handling and safe support boundaries |

Implement routes through feature Form Requests, actions/services and resources.
Use stable public identities; never let client-supplied prices or event access
replace server authorisation. Feature tests must prove web/API access parity,
including revoked/expired grants, cross-account access and deferred media.

## Shared completion checks

- One competition journey: add code, browse released section, recommend routine,
  order photos/video/package locally, view paid gallery, attach later video.
- One concert journey: successful review-email gate, studio approval/release,
  customer code access, stream/download and family sharing.
- One large order and queued ZIP; one expired/revoked access attempt.
- Reconnect after failed requests without duplicate orders or read-state changes.
- Repeat against live payment, mail and storage providers at the deferred stage.

Current local baseline: 1,292 PHP tests and 28 browser checks passed in the web
audit. Subsequent corrections record their verification in the active milestone.
No mobile repository, technology choice or new API routes are created by this
handover. Refer to [web launch audit](Web-Launch-Audit-2026-10-05.md),
[customer API milestone](../milestones/Customer-Access-and-Mobile-API.md) and
[product plan](../specifications/Integrated-Media-Product-Plan.md).


## Cached mobile saves — 6 October 2026

For a complete smaller MP4 already cached on-device, use the mobile version
lookup and idempotent save receipt described in the current contract. Verify
local size/SHA-256 before requesting permanent-save authorisation. A successful
receipt returns no media bytes and does not count an original transfer.
Files without a verified smaller output remain on original download delivery;
native cache promotion/encryption/export and production rendition generation
remain follow-up work.
