# Direct S3 uploads and studio scan states

Date: 3 October 2026. Status: implemented for web submissions; AWS acceptance pending.

Studio files can be 2 GiB and must not depend on PHP request limits or durable
EC2 storage. Reuse `S3MediaStorage` and the managed concert uploader's CRC64/NVME
multipart protocol, with independent owner/event permissions and key allocation.
Use a shared `direct_uploads` session record and extend the existing
`studio_event_files` record with upload/scan state. Completed multipart IDs cannot
be reused to overwrite a scanned object, so private retained studio keys do not
need a quarantine-to-ready move. Only clean, completely processed files replace
the current version. Old records retain an explicitly unverified `legacy` state.

Follow [ADR 0065](ADR-0065-GuardDuty-Only.md) for asynchronous studio scans.
A 2 GiB upload allowance does not guarantee a clean result. Preserve rejected originals
privately for review; add no destructive S3 cleanup automation.

Internal web forms use owner/path/method/field-bound verified references adapted
to existing UploadedFile validation and actions. Persist copies inside S3 where
possible; materialise bounded temporary files only for pathname-based processors.
Internal submissions and customer messages require a clean verdict before
issuing bound references. Failed studio
submissions can be withdrawn with a review note; original objects are retained
and scans cannot turn a withdrawn submission current. API/mobile multipart
compatibility remains.
App settings and internal/all-file AV policy belong to a later documented feature.

See [the upload/bucket handbook](../handbook/V3-S3-Uploads.md) for contracts,
fresh V3 origins, scan limits, monitoring, scratch requirements and acceptance.
