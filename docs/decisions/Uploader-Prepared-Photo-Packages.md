# Uploader prepared photo packages

Date: 8 October 2026
Status: implemented for the existing local photo transport

## Decision

Normal photo resizing, orientation and baked watermark/cover generation run on
the native Mac uploader. The backend supplies versioned event/album profiles and
artwork, verifies complete packages, retains private originals and controls
customer authorisation, release and tracked original delivery. Existing photo
identities and gallery workflows are reused.

P1 Top Pics supply initial covers. P2 does not generate covers. Automatic
fallbacks can upgrade to P1; explicit administrator choices remain authoritative.
Original files are never modified or removed. Only exact verified generated
packages are removed locally, after a matching server receipt and durable local
acknowledgement; small receipts remain. Incomplete transfers stay available for
retry. Required variants are immutable across a resumed package even when stars
change while uploading.

## Consequences

First customer views reuse prepared private derivatives. Existing uploads,
missing covers and later administrator watermark/cover changes retain the server
renderer as a regeneration path. Cover branding fingerprints remain independent
of the sales watermark. Both renderer paths apply source orientation.

Prepared-photo ingestion uses current event/role policies and private local
storage; it does not enable provider accounts, public media URLs or release.
Server verification covers bytes, SHA-256, JPEG decoding and geometry; image
artwork and native encoding have independent client checks and rendering tests.
The calibrated ImageIO setting differs numerically from GD's quality scale and
is part of the version fingerprint.

Legacy original-only uploads remain compatible with server generation. The
uploader uses the package flow only when the server advertises its implemented
version; unsupported versions stop before transfer. This decision does not turn
on the separately proposed paired video upload API or production/cloud transport.

See the [photo package contract](../handbook/Uploader-Prepared-Photo-Packages-2026-10-08.md)
and active Mac uploader milestone for tests, local migration and build status.
