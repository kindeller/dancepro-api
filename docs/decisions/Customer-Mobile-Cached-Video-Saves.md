# Authorised cached mobile video saves

Date: 6 October 2026
Status: Accepted by owner clarification; backend verification recorded in milestone

## Decision

A customer can permanently save a complete smaller mobile video already cached
on their device without downloading its bytes again. The backend authorises the
operation under current download access and records an idempotent receipt.
Existing indefinite completed-download retention applies. Original download
tracking remains separate, and existing ordinary download routes remain unchanged.

Use the existing verified fallback MP4 output as the mobile rendition. Its
completed upload record supplies a trusted SHA-256 and size. A public opaque
version identifies that exact rendition, without exposing private storage keys.
Legacy files without this verified output do not fabricate a mobile rendition.
A dedicated protected content route ensures the cache actually targets this
file; generic playback may choose HLS or an original and is not interchangeable.

The app calculates the checksum/size of the complete local file, then posts the
version and its retained operation UUID. Current access, release, readiness,
expiry and revocation are rechecked. Wrong/stale file declarations and reused
operation UUIDs are rejected. A receipt records authorisation and client-reported
completion, not independently proven device persistence. User-level locking and
a database unique key prevent duplicate retries. No media bytes or download
redirect are returned by save authorisation.

## Consequences

The app can promote matching cached bytes into permanent encrypted storage after
successful authorisation. No periodic offline lease or remote deletion promise
is introduced. The receipt table can be rolled back by dropping that table;
rollback removes receipts only, not files, ordinary downloads or entitlements.

Original transfer counts are not increased by cached saves. Invitation-based
three-download family sharing is outside these account routes and keeps its
existing flow. Production rendition generation, remote storage verification and
native cache/encryption/export implementation remain separate rollout work.

The [API contract](../handbook/Customer-Mobile-API-Contract-2026-10-05.md#saving-a-cached-mobile-video--6-october-2026)
contains route, field and error details.
