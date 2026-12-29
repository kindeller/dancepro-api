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

A dedicated database queue connection and queue, both `media-archives`, isolate
large jobs from emails and programme extraction. One worker limits concurrent
scratch-disk use. Jobs time out at 1,200 seconds; retry_after is 1,230 seconds.
Start with:

```sh
sail artisan queue:work media-archives --queue=media-archives --sleep=2 --tries=1 --timeout=1200 --memory=256
```

The local supervisor definition includes this worker on subsequent container starts.
Provision the equivalent supervised worker in production before enabling the flow.
Allow roughly twice the source-part size in temporary disk during a build plus the
cached archives. Existing hourly `customers:prune-media-archives` must run to remove
expired temporary packages. Worker hard kills can leave scratch files; monitor disk
and clean abandoned scratch directories only after confirming no active build.

The page displays queued, processing, ready and failed states with a retry option.
It does not reset scroll or automatically trigger a download; download counts mean
a requested download, not confirmed client completion. Users can leave and return;
there is currently no extra ready email/notification. Individual files always remain
available through their existing protected routes. Throttles for prepare, polling
and downloading use distinct keys so polling cannot consume the download allowance.

All preparation/status/download routes require the paid order owner. Family sharing
continues through the existing library; order financial documents remain private.
Support Act as denies these new routes by default. Permission and expiry checks run
again at download time, including for cached ZIPs. Storage keys are never exposed.

## Limits and follow-up

A 1 GB byte ceiling is not a guaranteed build time or hosting-cost estimate. Benchmark
representative cloud-hosted files, network throughput, available disk and concurrent
orders before production. This change does not alter the older library ZIP endpoint's
packaging limits or storage locations, and does not implement resumable browser
transfers. The completed order is the bounded ZIP path. Consider a single ready
notification for long-running orders if requested later.
