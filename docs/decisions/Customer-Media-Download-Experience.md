# Customer media download experience

## Decision

DancePro records purchased-media download requests per entitlement and asset. The first download remains prominent. After the first request, the customer sees a downloaded tick, the request count and the last request date. A repeat request remains available behind a confirmation reminding the customer to check their Downloads folder or DancePro offline media.

The customer mobile client should download into encrypted application storage by default. Offline playback must use that local copy. Export to the native Photos library is a separate, explicit customer action and requires operating-system permission. The API advertises these capabilities; device-local state remains authoritative for whether a file is currently stored on that device.

The server stores request count, first and last request times, estimated bytes transferred, channel, a limited user-agent value and a one-way hash of the requesting IP address. It does not store a raw IP address. Admin download reporting displays repeat activity and estimated transfer volume.

ZIP generation for full albums should be implemented as an asynchronous, cached derivative when production object storage and delivery are connected. Generating a new archive synchronously for every click would increase processing and storage churn.

## Consequences

- Customers retain access throughout their entitlement period.
- Repeat downloads require one additional deliberate action.
- Download reporting represents issued download handoffs. It cannot prove that a browser completed writing the file.
- The mobile client can avoid repeat network transfer by retaining an encrypted offline copy.

## Local/S3 readiness check — 2 October 2026

The current gallery ZIP builder reads each original with the asset's recorded
filesystem disk/key and a read stream, so S3 originals are supported by the
storage abstraction. A regression check verifies original bytes inside the ZIP,
cache reuse and download tracking with local and fake S3 disks; this is not a
live S3 transfer or performance test.

Gallery Download All still builds a missing archive in the HTTP request, subject
to its 1,000-file and 995 MB source-size limits. My Orders uses the background
`media-archives` queue for split photo ZIPs. Both currently save generated ZIPs on
the private local disk. Instant local preparation is not a production timing
promise: initial S3 retrieval and ZIP generation depend on source size, network,
server capacity and load; reused, unexpired archives avoid rebuilding.

Before launch, complete the existing asynchronous gallery-archive decision,
provide persistent/shared private archive storage for web/worker instances,
operate the media-archives worker with its configured timeout/retry interval,
ensure temporary disk capacity and cache availability, and test real S3 access,
representative 100-photo galleries and recovery/error notifications. Individual
file downloads remain the fallback. No infrastructure or S3 objects were changed
for this check.
