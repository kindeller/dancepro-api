# ADR 0063 - Share the V3 application bucket across logical media disks

## Decision

Use one private V3 S3 bucket during commissioning. Keep the Laravel disk
names, their per-disk environment settings and disk-relative keys. The
[production template](../../.env.production.example) references the application
bucket independently for each disk. The [storage runbook](../handbook/V3-S3-Uploads.md#v3-media-disk-mapping)
lists the roots and cutover checks. Leave the application root empty to keep
the existing GuardDuty intake at `incoming/`.

This revises the bucket alias rule in [ADR 0004](ADR-0004-Media-Ingest-Compatibility-and-Verification.md)
for V3. The legacy disk itself remains excluded from managed writes. Require separate non-overlapping prefixes on a shared bucket
instead. Apply the check before managed media writes, competition S3
browsing and during production validation. Separate buckets may still have
empty roots. Preserve local emulation.

## Consequences

Sample copies can retain their historical relative keys without granting
V3 access to historical buckets. Restrict access to the legacy concert
prefix to reads for V3 through IAM. Application validation cannot establish
or enforce bucket-wide permissions. The unprefixed application disk remains
capable of addressing arbitrary keys subject to IAM.

A disk mapping affects every record that uses it. A change of bucket or
root does not move objects or update CloudFront. Keep the active competition
disk writable only in V3. If historical and new competitions must coexist on
separate origins, introduce a dedicated read-only historical disk and select
it per record before connecting that origin. Do not redirect new uploads to
a historical bucket.
