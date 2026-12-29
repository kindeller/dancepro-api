# ADR-0067 Private photo originals and shared archives

Date: 5 October 2026

Status: Accepted for implementation; production storage rehearsal outstanding.

## Context

The first native programme photo transport wrote to the private local disk.
Catalogue creation and preview processing rejected other disks. Photo ZIPs also
stored their reusable archive on the local disk. These assumptions prevented
S3-backed originals and made server replacement break saved archive records and
thumbnail references.

## Decision

- Follow the [V3 storage decision](Durable-Object-Storage.md) for both
  event types. Use the configured private originals disk and retain the explicit
  production upload opt-in.
- Retain the recorded disk/key for retries and duplicate receipts. Changing a
  default must not move or relabel existing records.
- Use filesystem streams for original receipt, verification and delivery. Where
  GD needs a filesystem path, stage the remote original in a bounded 0600
  temporary file and remove that temporary file on success or failure.
- Publish prepared and regenerated derivatives on the private derivative disk.
  Check the original and watermark profile before reusing a preview. Never
  substitute a clean original when generating a watermarked preview fails.
- Regenerate missing purchased photo thumbnails from their authorised asset,
  preserving the programme/event identity used to choose a watermark.
- Configure ZIP archives on durable private shared storage in production.
  Temporary assembly remains private local work. Existing authorisation,
  per-asset logging, cache reuse and readiness notifications remain intact.
- Production configuration validation rejects public or non-durable photo and
  archive disks. No cloud resources or permissions are created by this change.

## Consequences

The same feature code supports local and remote originals. Web servers can
regenerate derivatives without exposing the originals. Real IAM, object access,
large-file processing, queue timing and deployment persistence still require a
pilot. Native original records pointing at the development machine must be
reconciled before migrating that database; configuration alone does not transfer
their files. No source object deletion or migration is part of this decision.
