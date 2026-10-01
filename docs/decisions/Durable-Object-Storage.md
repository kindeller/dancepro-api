# Durable object storage and temporary processing

Date: 2026-10-01
Status: Implemented; production data cutover and AWS integration validation pending

Durable server content uses configurable Laravel filesystem disks and logical keys.
Reuse the existing S3 disks and buckets; the six responsibilities in
`config/durable-storage.php` may all select `s3`. Local development retains local
backing stores and existing fixture behaviour. S3 roots are optional intentional
object prefixes; `storage_path()` is only a local-root definition. Production
validation rejects local durable stores and filesystem-shaped S3 prefixes.

GD and ZIP processing stream originals into UUID-scoped private local workspaces,
upload only finished output, close streams and remove scratch files in `finally`.
PDF extraction already downloads retained sources into a private temporary copy;
its Python pipeline uses temporary raster/OCR files. Small normalised watermark
PNGs are read as bounded object bytes. Shipped fonts/artwork remain application assets.
Deterministic derivative keys retain their existing source/render/watermark versions.
Concurrent requests may redundantly render a derivative; each publishes a complete
object, so no distributed filesystem lock is required. No source deletion is added.

Archives below the configured size threshold retain the existing synchronous path.
Larger requests enqueue an immutable authorised asset snapshot; a shared cache key
suppresses duplicate requests. The completed database record stores disk/key, size,
fingerprint and existing expiry policy. Queuing does not count a download. Every
collection request repeats existing access/entitlement checks before delivery and
logging. A queued archive never gains an independent public URL. Failed jobs release
the cache marker; hard worker failures expire it after 30 minutes. Use persistent
shared queues/cache and a worker retry interval exceeding the job's 900-second timeout.

Gallery responses continue through authorised Laravel routes; purchased originals
retain database-backed short-lived tracking links and CloudFront signing. Explicit
viewer-prefix configuration aligns signatures with S3 roots/origin paths without
rewriting stored keys. HLS continues to use signed cookies. Private buckets remain
private; browser-visible logos/website assets are a separate delivery responsibility.

Publicity slides gain a nullable disk identifier. Null represents previous local
records until copied and verified. Conversation attachment JSON gains a disk field;
old JSON similarly remains local. Other durable models already have disk/key fields.
Path-only operational/public assets continue using their existing configurable
shared responsibility; switch configuration only after copying those keys.

Database backups optionally publish gzip plus checksum manifest to a configured
S3 disk and remove working copies. Local CLI backup behaviour remains available.
Remote retention is an operator-managed policy, not an implicit application delete.
S3 dependency probes are read-only.

See [implementation and cutover requirements](../handbook/Durable-Storage.md) and
[the source inventory](../handbook/Storage-Occurrence-Inventory.md).
