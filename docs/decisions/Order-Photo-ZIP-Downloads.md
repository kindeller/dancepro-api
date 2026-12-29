# Order photo ZIP downloads

Date: 1 October 2026

## Decision

Orders with ten or fewer ready, ZIP-eligible photos use individual downloads.
For more than ten, offer order-specific photo ZIP parts alongside individual protected downloads.
Each archive must be at most 1,000,000,000 bytes. Plan against at most 995,000,000
source bytes and 1,000 files, leaving room for ZIP directory entries; enforce the
actual byte ceiling before storing the result. Unknown/oversized source files
remain individual downloads. Part identities include immutable asset references,
sizes and revisions, so changes to available files invalidate old part links.
Concert video downloads retain their separate multiple-file workflow.

ZIP preparation copies the purchased files byte for byte and uses ZIP storage mode.
It does not decode, resize, re-encode or remove metadata from a photograph. The cost
is predominantly storage reads/writes and downloads, not image processing. The
existing CustomerMediaArchives private cache and hourly prune are reused; order
archives are per customer and expire after two days. Originals are untouched.

V3 integration, 29 December 2026. Use the existing supervised default worker
and the same 900-second timeout as gallery archives. The production queue
reservation must exceed this timeout. Retain the existing private temporary
workspace and publish completed ZIPs to `durable-storage.disks.archives`.
Allow about twice the part size in scratch space and monitor queue latency.
Review isolated workers if representative order volumes delay other jobs.

The page displays queued, processing, ready and failed states with a retry option.
It does not reset scroll or automatically trigger a download; download counts mean
a requested download, not confirmed client completion. Users can leave and receive a ready notification. Individual files always remain
available through their existing protected routes. Throttles for prepare, polling
and downloading use distinct keys so polling cannot consume the download allowance.

All preparation/status/download routes require the paid order owner. Family sharing
continues through the existing library; order financial documents remain private.
Support Act as denies these new routes by default. Permission and expiry checks run
again at download time, including for cached ZIPs. Storage keys are never exposed.

## Limits and follow-up

A 1 GB byte ceiling is not a guaranteed build time or hosting-cost estimate. Benchmark
representative cloud-hosted files, network throughput, available disk and concurrent
orders before production. Individual downloads remain available while the archive is prepared.
