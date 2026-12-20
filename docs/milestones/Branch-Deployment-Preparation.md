# V3 branch deployment preparation

Session: 31 October 2026. Source branch: `management-hub-mobile-api`.

Completed repository changes:

- Owner clarification applied: the supplied newer live updater takes priority
  over the older repository script. Ported its process directly, with unchanged
  permission-normalization and runtime-user Artisan functions; V3-specific
  adaptations cover host values, current runtime, branch, RDS and two workers.
- Replaced the initial same-user adaptation with `dancepro-deploy` for source/
  Composer/builds and `dancepro` for FPM/Artisan/workers/cron. Nginx stays outside
  the private source/runtime group. Updated FPM, units, sudoers, cron, logrotate,
  SSM and setup/recovery documentation together.
- Adopted external deploy-only staging/logs, setgid code ownership, scoped repairs
  after Git/Composer, runtime-owned caches, origin HTTP checks and atomic emergency
  maintenance closure. Protected storage, keys, dotenv and Git metadata are not
  normalized. All host values remain configurable.
- Added branch-only GitHub push/manual checks and disabled-by-default SSM
  delivery to separately configured V3 targets, pinned to the tested SHA.
- Added noninteractive invocation, self-snapshot execution, target staging/build
  before downtime, complete Vite validation and pre-open route/player checks.
- Selected RDS-managed recovery in the production template, removed deployment
  dumps and document cutover, and retained optional logical-backup commands.
- Documented first adoption, host/GitHub configuration, failure recovery and
  provider verification. V2 reference files and the working `.env` were unchanged.

Verification completed locally:

- `./vendor/bin/sail artisan test --compact`: **1,153 passed, 12,335 assertions**.
- `python3 tests/Deployment/test_deploy.py`: **7 passed**, including twelve
  post-maintenance failure stages, five rejected-target/build cases, scheduler
  lock refusal, no-input automation and replacement of the executing tracked script.
- `./vendor/bin/sail exec -T -u root laravel.test bash tests/Deployment/permissions.sh`:
  passed using the actual updater functions with real separate nonroot deploy,
  runtime and Nginx identities. Verified code/vendor repair, setgid inheritance,
  runtime-owned generated files, private/public access and protected-file
  preservation; symlinks, hard links and foreign ownership are refused before
  changes. Fixtures are temporary; no host accounts or sudo rules were changed.
- Permission and Artisan function text comparisons match the supplied updater
  exactly. Read-only inspection found no tracked symlinks or current vendor
  symlinks/hard links conflicting with that permission policy.
- `./vendor/bin/sail node --test tests/JavaScript/*.test.mjs tests/Deployment/*.test.mjs`:
  **13 passed**, including five complete-build validation cases.
- `./vendor/bin/sail npm run build` and
  `./vendor/bin/sail node scripts/validate-vite-build.mjs public/build`: passed.
- `./vendor/bin/sail php scripts/check-deployment.php /var/www/html`: passed
  against the local application, including the adapted concert view. This does
  not establish actual FPM/origin behavior during production maintenance.
- Sail standalone runtime and `composer check-platform-reqs --lock --no-dev`:
  passed; environment inventory check passed, **308 source variables** classified.
- `./vendor/bin/sail artisan route:list --except-vendor`: passed, **710 routes**.
- `./vendor/bin/sail pint --dirty` and deployment-scoped `pint --test`: passed.
  Broader `./vendor/bin/sail pint --test` reports the existing
  `method_argument_space` issue in
  `tests/Feature/Customers/AdminCustomerIntelligenceTest.php`; that unrelated file
  was preserved. CI formatting checks cover deployment code.
- Bash syntax for the updater, permission integration, documented setup and all
  workflow/SSM shell blocks, workflow YAML
  and SSM JSON parsing, documentation links and `git diff --check`: passed.
- `/usr/sbin/visudo -cf deploy/production/dancepro.sudoers`: parsed OK. The local
  host also warns that its unrelated `/etc/sudo.conf` is owned by UID 65534;
  no host configuration was modified. Validate sudoers on the actual server.

GitHub Actions and actual EC2/Nginx/FPM/systemd/SSM/RDS/S3/provider operation were
not exercised. Actionlint and ShellCheck are not installed locally; parsing and
Bash syntax checks are not substitutes for the first real workflow/host run.

Open deployment inputs: actual V3 instance/region/document/role, public domain,
RDS endpoint and recovery policy, S3/CDN configuration and provider settings.
No infrastructure was provisioned, settings changed, branch switched, commit
created, push performed or deployment executed.

Next action: provision/bootstrap the separate
host, rehearse manual deployment and recovery, configure the dedicated OIDC/SSM
target and enable `V3_DEPLOY_ENABLED` only after host acceptance.

## 16 December 2026. Amazon Linux 2023

The owner confirmed x86_64 AL2023, PHP 8.5 CLI, Node 24, Poppler paths, base
packages and ownership of the three top-level directories. FPM was still using
the packaged apache pool. RDS connectivity, effective S3 paths, OCR and live
services remain unverified. No AWS or GitHub changes were made in this session.

Prepared the [Amazon Linux runbook](../handbook/Amazon-Linux-2023.md),
administrator bootstrap and layout, exact-SHA first build, SSH origin support,
doctor, Nginx/FPM, sudoers, workers and systemd timer. See
[ADR 0061](../decisions/ADR-0061-Amazon-Linux-Runtime.md). The existing cron file
is historical and must not be installed on this host.

Local checks passed through Sail. Laravel ran 1,153 tests with 12,335 assertions.
All 12 deployment tests, 5 Vite checks, multi-user permission and fresh layout
tests, scoped Pint and systemd unit verification passed. Host systemd verification
lacked /usr/bin/php, so the units were verified inside Sail. Bash syntax, workflow
YAML, SSM JSON, sudoers parsing and git diff checks passed. The local visudo
warned about unrelated host /etc/sudo.conf ownership. Verify again on EC2.

Next, review and publish the changes through the owner-approved Git workflow.
Resolve English OCR availability and server memory/disk headroom, then run
the administrator preparation and commission a pinned checkout with ingress
closed. Verify local TLS, dependencies, RDS recovery, S3 isolation, worker load
and scheduler reboot behaviour before a manual update and recovery rehearsal.
Keep automated delivery disabled until acceptance.

## V3 SSM document synchronisation

Replaced the JSON command document with the owner-supplied AWS YAML. The workflow
still passes only TargetCommit. Local checks parsed the YAML and exercised the
shell with a temporary working directory and a sudo stub. Four missing or invalid
inputs failed and a valid SHA reached the expected deployment arguments.

The CLI identity lacked SSM read access, so comparison with the live default
version remains open. Confirm the document name and default version, EC2 role,
host capacity and SSM Agent compatibility before deployment. Keep delivery disabled.

## Production email deferred

Server preflight can continue. Email setup remains open and is required before
[enabling V3 delivery](../handbook/Branch-Deployment.md). The Sydney SES console
showed first-time setup. No provider has been selected for V3.

- [ ] Choose Amazon SES or the existing SMTP provider and confirm the sender address.
- [ ] For SES, verify the sending identity in ap-southeast-2, restrict the EC2
      role to the approved sender and confirm production access. For SMTP,
      confirm the provider permits application sending from that address.
- [ ] Configure Laravel mail and confirm a queued test message reaches a controlled
      inbox with the expected sender before enabling delivery.

## EC2 preflight and upload scanning

Operator output confirms 40 GiB XFS root, 4 GiB active swap and SSM Agent
3.3.5700.0. Reboot persistence and workload capacity remain untested. English
OCR and scanner readiness remain open.

[ADR 0062](../decisions/ADR-0062-Incoming-Upload-Scanning.md) covers all
customer and studio uploads, including studio videos, and the existing internal
scanner workflows. DancePro-produced media and backups remain outside scope.
AWS commissioning remains pending. Keep the existing scanner available until
acceptance passes.

Acceptance requires unchanged customer and staff workflows and final file
destinations. Verify synchronous attachment and form behaviour under delayed
results as well as existing asynchronous studio acceptance. See ADR 0062.

## 17 December 2026. GuardDuty integration

Added opt-in versioned intake, EventBridge/SQS result consumption, database
receipts and release to existing destinations. Covered shared direct uploads,
studio background jobs, ordinary operations storage and message attachments.
ClamAV remains the default. No AWS setup or deployment performed.

Local Sail migration applied, rollback guard reviewed. All 1,162 tests passed
with 12,370 assertions, including nine GuardDuty tests using AWS doubles.
Scoped Pint, 724-route listing, 311-variable production audit and diff checks passed.

Next, follow the [intake runbook](../handbook/V3-S3-Uploads.md#guardduty-intake-and-release)
with the owner. Confirm bucket versioning and exact prefix, commission the plan,
restricted queue and supervised consumer, then rehearse browser timing, delayed
and rejected scans, large studio videos, replacements and downstream OCR. Verify
all relevant entry points before production activation. Retention for intake
copies remains a separate decision. Email and English OCR remain open.

## 17 December 2026. AWS delivery and OCR preflight

The owner confirmed versioning, the incoming/ plan, both queues and the role
attachments. A real clean scan reached SQS. Local replay through the Laravel
handler accepted the exact version, deduplicated delivery and blocked a different
version. Live consumer access, final queue restrictions and release remain unverified.

V3 host output confirms SPAL Tesseract 5.5.1, Leptonica 1.85.0, English data,
required Python imports and GD capabilities. Root has 34 GiB available. Swap
was idle. Synthetic English OCR passed in Sail and under the dancepro account
on EC2. All seven expected words matched. Next, review OS updates and service
health. Rehearse PDF extraction and load after installation.
Email remains deferred. Keep deployment disabled.

Post-reboot host report confirms AL2023 2023.12.20261215, kernel
6.18.65-133.195, SSM Agent 3.3.5828.0, PHP CLI 8.5.13, Node 24.24.0 and
Tesseract 5.5.1 with English data. The 4 GiB swap file persisted, root had
33 GiB available and systemd reported no failed units. DNF listed no remaining
security advisories in the queried metadata. Next, verify bootstrap accounts,
permissions, the runtime lock and service states before checkout.

Post-reboot inspection confirmed expected account groups, shells, directory
owners and modes. The checkout directory is empty. Nginx and PHP-FPM are
inactive and disabled. Git 2.50.1 and Composer 2.11.3 are available. Both
/etc/tmpfiles.d/dancepro.conf and the runtime deployment lock were missing.
Apply the bootstrap tmpfiles rule and verify both identities can lock the
same file before checkout. Boot-time recreation remains unverified.

The operator applied the tmpfiles rule. The lock is mode 0660 under
dancepro-deploy:dancepro and /var/lock resolves to /run/lock. Exclusive and
shared acquisition succeeded separately. Confirm automatic recreation at the
next reboot. Nginx 1.30.8 and PHP-FPM 8.5.13 passed package configuration
checks. V3 templates remain uninstalled. SELinux reported permissive. Check
read-only repository access and establish the intended V3 hostname before
TLS configuration. Keep services stopped.

## Test domain deferred

The registrar hold blocked the proposed test DNS record. The owner deferred
domain work indefinitely. Leave existing DNS, V1 and V2 unchanged.
The owner corrected the Elastic IP. The console screenshot shows an association
in Sydney and the AWS regional range and bootstrap syntax checks passed. The
CLI could not independently verify the attached instance. For private testing
prefer SSH forwarding with web ingress closed. Keep HTTPS for public access.

The public GitHub branch was readable at e6c382485cbb888a033b0769dcadc97dc86ace09.
This revision predates the local GuardDuty and IP changes. Keep first-build
preparation separate from activation. Confirm the release and bootstrap bundle
before enabling services. TLS issuance and renewal, checkout, environment,
database commissioning and live checks remain pending.

Local bootstrap accepts a public IPv4 address and checks the TLS chain and
IP identity before installing the web templates. Nginx includes the HTTP-01
renewal path. Bash syntax, 13 deployment tests, 1,162 Laravel tests (12,370
assertions), local IPv4 curl loopback routing and diff checks passed. The
updated Nginx configuration and live IP certificate still need host testing.
