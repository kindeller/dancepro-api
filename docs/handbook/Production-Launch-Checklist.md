# Production Launch Checklist

Use this checklist for the final production go/no-go review. It records external
deployment decisions that cannot be discovered or completed from the repository
alone. Do not write credentials, private keys, personal phone numbers or other
secrets in this file; keep those in the selected provider's secret store and the
restricted deployment record.

The application is not launch-ready until every required item below has an
owner, has been tested in the final production environment and is marked
complete in the private deployment record.

## Web sales and media readiness

- [ ] Resolve the open items in [Web launch audit — 5 October 2026](Web-Launch-Audit-2026-10-05.md).
- [ ] Implement and rehearse live **customer media checkout**. The local test
  gateway and the separate studio invoice Braintree integration do not make
  customer media orders chargeable in production.
- [ ] Verify settlement, reconciliation and refund behaviour, and each enabled
  wallet, against the intended provider environment before offering them.
- [ ] Explicitly enable native programme photos after private storage checks;
  use durable private `CUSTOMER_ARCHIVE_DISK` storage and reconcile existing local
  original/operational file records before migrating a development database.
- [ ] Test real remote previews, P1/P2 section release, deferred video delivery,
  a large order and queued ZIP-ready email on the production configuration.
- [ ] Verify GD/JPEG/PNG/WebP, EXIF and ZipArchive in the web and worker runtimes,
  with memory, upload, request-time and temporary-disk limits sized for real files.

## Production ownership

- [ ] Production host and support responsibility are identified.
- [ ] Public domain, DNS owner and cutover window are recorded.
- [ ] Incident owner and monitored alert destination are recorded privately.
- [ ] A developer or managed-host escalation path is recorded, if applicable.
- [ ] The approved privacy retention periods and legal-hold owner are recorded.

## Hosting and processes

- [ ] The server meets the PHP, Composer, Node.js, npm, database and web-server
  requirements in [Deployment](Deployment.md).
- [ ] The Laravel scheduler runs every minute and is supervised.
- [ ] Queue workers use the configured production queue and are supervised.
- [ ] PHP-FPM and the web server restart automatically after a host reboot.
- [ ] Install the [EC2 runtime](Amazon-Linux-2023.md) systemd units and guarded
  minute timer; verify both queues, clean shutdown, reboot and failed-deploy guards.
- [ ] `DB_QUEUE_RETRY_AFTER=960` exceeds the archive job timeout; programmes
  reservations exceed 180 seconds. Run runtime and Composer platform checks.
- [ ] `storage` and `bootstrap/cache` are writable only by the required runtime
  accounts.
- [ ] TLS is valid for the public hostname and HTTP redirects safely to HTTPS.

## Configuration and secrets

- [ ] The production `.env` exists only in the deployment environment and was
  reviewed against [`.env.production.example`](../../.env.production.example)
  and the [production environment inventory](Production-Environment.md), with
  required blanks/placeholders completed, feature decisions recorded and EC2
  role credentials used instead of AWS access-key assignments.
- [ ] Database, mail, AWS and CloudFront credentials have least-privilege access.
- [ ] The production `APP_KEY` is stored in the secret manager and a separately
  controlled recovery copy exists.
- [ ] Two-factor authentication is enabled and enforced.
- [ ] Google Maps and other browser-facing keys are restricted to the production
  domains.
- [ ] `GOOGLE_MAPS_SERVER_KEY` is stored server-side, restricted to the Places
  API and the production server egress addresses, and mobile address search is
  smoke-tested without exposing the key to the client.
- [ ] The mobile support and privacy URLs are public HTTPS pages containing the
  approved production information.
- [ ] The mobile push gateway uses a stored bearer secret, valid HTTPS and the
  production Firebase/APNs projects; invalid-token removal is smoke-tested.
- [ ] Verify GuardDuty covers the versioned intake prefix and the supervised
  results consumer records matching verdicts before acknowledging messages.
- [ ] Configure the [fresh V3 buckets and direct uploads](V3-S3-Uploads.md), enable
  `DIRECT_UPLOADS_ENABLED`, and rehearse S3 CORS/checksums, interrupted resume,
  pending-file gates, EICAR rejection, scanner outages and scan-limit blocking.
- [ ] Verify delayed and missing scan results keep uploads blocked.
- [ ] Monitor `direct_uploads`, studio upload/scan states, Mac photo verification
  errors and `uploads:retry-scans` scheduler recovery. Do not grant CloudFront
  access to pending studio files or enable destructive lifecycle cleanup implicitly.
- [ ] No local-development credentials or fictional demo data are present.
  The default `DatabaseSeeder` refuses non-local/non-testing environments; this
  does not remove demo records already copied into a database.
- [ ] Customer paid-sales scope is explicit: the current customer gateway is
  disabled in production and requires a live implementation before paid checkout
  can launch. Studio Braintree invoice payments are configured and rehearsed
  separately if selected; credentials do not enable customer checkout.
- [ ] Customer policy URLs/version and the production photo-upload opt-in are
  reviewed in the production environment inventory before those features launch.

## Data, media and recovery

- [ ] The V1/live media configuration has been reconciled with the final merged
  application without changing existing object keys or public media behavior.
- [ ] Competition, current concert and legacy concert storage pass read checks.
- [ ] Public uploads and private operational files use durable backed-up storage.
- [ ] Object-storage versioning and backup/replication are active.
- [ ] RDS automated backups/PITR have positive retention, a monitored latest
  restorable time and a successful isolated restore rehearsal. Optional logical
  backups are checked separately when selected.
- [ ] Production database storage, snapshots and every backup destination are
  encrypted at rest; any database connection crossing a host or network
  boundary uses authenticated TLS.
- [ ] Database and backup access is least privilege and its administrative
  access logs are enabled and retained under the approved policy.
- [ ] An isolated restore of database, object storage and the matching `APP_KEY`
  has succeeded using [Sensitive Data Retention and Key Recovery](Sensitive-Data-Retention-and-Key-Recovery.md).

## Mail, monitoring and alerts

- [ ] Transactional mail sends from the production domain and passes SPF, DKIM
  and DMARC checks appropriate to the selected provider.
- [ ] Uptime, application errors, queues, scheduler, backups, storage capacity
  and TLS expiry are monitored as specified in
  [Production Monitoring](Production-Monitoring.md).
- [ ] Test failure and recovery alerts have reached the recorded owner.
- [ ] Production logs have an approved retention period and do not contain
  credentials or sensitive form values.

## Final technical verification

Run these commands on the production host through the standard deployment
process, not against the existing live application from a development machine:

```bash
php artisan production:validate
php artisan production:check-dependencies
php artisan migrate:status
php artisan schedule:list
```

- [ ] The standard deployment dry run completes against the intended branch and
  remote.
- [ ] The complete automated test and browser test suites pass for the release.
- [ ] All four production commands above complete successfully.
- [ ] The migration's recovery point and RDS restore availability are reviewed.
  Deployment does not create a dump or snapshot; code rollback does not reverse
  schema changes. See [branch deployment](Branch-Deployment.md).
- [ ] The HTTPS `/up` endpoint returns status 200 and exactly `{"status":"up"}`.
- [ ] Admin and non-admin crew access boundaries pass a production smoke test.
- [ ] Booking, studio/competition contacts, email delivery, uploads and internal
  documents pass a production smoke test.
- [ ] A standard test upload succeeds and an EICAR test file is rejected in an
  isolated production verification using the approved security procedure.
- [ ] Existing competition downloads and concert playback pass desktop and
  mobile playback, seeking and expiry tests.
- [ ] A rollback owner, rollback tag and database-recovery decision are recorded.

## Go/no-go record

The private deployment record should contain only operational metadata:

- Release commit and deployment timestamp
- Approver and operator
- Provider/dashboard references
- Backup and restore-test identifiers
- Alert-test date
- Smoke-test result
- Known accepted risks and follow-up owner

Any unchecked required item is a no-go unless the owner and responsible
developer explicitly record the risk and a time-bounded remediation plan.
