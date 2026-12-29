# ADR 0065 - GuardDuty as the only V3 upload scanner

Accepted 29 December 2026. Live acceptance is pending.

## Decision

Use the versioned S3 intake and GuardDuty results described in
[ADR 0062](ADR-0062-Incoming-Upload-Scanning.md) for all previously scanned
forms and shared direct uploads. Production and restricted trials must pass
the same scan configuration checks. Only local and test environments may
use the offline transport with scanning switched off.

## Consequences

There is no scanner selection switch. A missing plan or queue blocks
readiness. Missing, skipped, delayed or unsafe verdicts cannot authorise
release. Existing approved files remain available. Resolve unfinished
uploads before cutover and verify the independent result consumer using
the [upload procedure](../handbook/V3-S3-Uploads.md).

The release changes application behaviour only. Provisioning, queue
supervision and end-to-end verification remain deployment work.
