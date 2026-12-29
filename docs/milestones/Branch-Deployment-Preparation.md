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
The original rollout was opt-in. No AWS setup or deployment performed.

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

## First release preflight

Local HEAD and the GitHub management-hub-mobile-api branch matched
`4246224359357be443507c10f8540c7ccb46df0f`. The administrator bundle built
with the following command had SHA-256
`9bcfedd50670b4665c039aba416e044741bfa3dc2f161625c8b9bde854f05382`.

```bash
git archive --format=tar -o bootstrap.tar 4246224359357be443507c10f8540c7ccb46df0f scripts/dancepro-bootstrap.sh scripts/dancepro-layout.sh deploy/production
```

Shell syntax, commit diff checks, 13 updater tests, five asset tests and
Sail permission and first-install layout checks passed.
The Sail Laravel suite passed all 1,162 tests with 12,370 assertions.

AWS sign-in succeeded after renewal. IAM denied ec2:DescribeInstances and
ssm:DescribeInstanceInformation. No server changes made.
Next, verify the Sydney V3 instance and Elastic IP, management access,
stopped services, shared lock and empty checkout. Follow the
[Amazon Linux first checkout](../handbook/Amazon-Linux-2023.md#first-checkout)
at the verified revision through `--prepare-first`. Leave activation pending
TLS, environment, RDS and live dependency checks. DNS and email remain deferred.

Operator SSH output subsequently confirmed the expected V3 private hostname,
empty checkout, staging/log ownership and lock mode, inactive Nginx and PHP-FPM,
active SSM agent and zero failed units. Public HTTPS Git access as dancepro-deploy
returned the pinned SHA. PHP 8.5.13, Node 24.24.0 and Composer 2.11.3 were present.
Root had 33 GiB free, RAM 589 MiB available and 4 GiB swap unused. Verify the
instance ID on the host before checkout. First build and load remain unverified.

Operator confirmed a clean HTTPS checkout at the full pinned SHA on V3.
The layout script SHA-256 matched the committed file. Next, verify host
identity, apply a checksum-verified administrator copy of the layout,
then run the doctor and first build as dancepro-deploy with services stopped.

The operator reached BUILD COMPLETE after the hostname guard, administrator
layout checksum, layout application, doctor and --prepare-first. Post-build
root had 33 GiB free, RAM 522 MiB available and swap 7 MiB used. Peak usage
and live capacity remain unknown. Do not repeat the first build. Next verify
runtime file access, instance and Elastic IP association, TLS tooling,
packaged web configuration and competing schedules before host configuration.
No activation or migrations reported.

V3 DMI instance ID matched the operator's prior record. Runtime reads of
vendor/autoload.php and public/build/manifest.json passed and the public
storage link target matched. No web listeners or Laravel cron matches reported.
Stock HTTP vhost, PHP include and www pool remain. Only Certbot 2.6.0 was
offered by the OS repository. Next verify the Elastic IP and install an
isolated compatible Certbot before HTTP-01 testing. Inspect default.d before
enabling Nginx. No certificate, renewal or ingress verification yet.

Operator verified isolated Certbot 5.12.1 with IP and profile flags.
The packaged default.d/php.conf exists and the stock php-fpm upstream
references www.sock. Keep Nginx stopped during standalone validation.
Next confirm the Elastic IP association and effective TCP 80 ingress, then
test HTTP-01 against staging before issuance. Webroot renewal remains pending.

Operator reported successful standalone IP certificate issuance with expiry
2026-12-26 16:13:17 UTC. Next test standalone renewal and schedule checks
while Nginx is stopped. Switch to webroot and verify renewal and reload
before relying on Nginx. Live HTTPS and application startup remain pending.

Operator confirmed the certificate links, successful OpenSSL chain/IP check
and ACME directory preparation. Standalone dry-run output was not supplied.
Next install verified pinned templates with services stopped and inspect
effective Nginx handlers before webroot testing and renewal scheduling.

V3 instance guard, pinned administrator bundle checksum, certificate,
sudoers, Nginx and PHP-FPM tests passed on the host. Bootstrap installed
the worker and scheduler units without enabling or starting them. The
systemd warning referenced the packaged acpid.socket. The stock Nginx
default vhost still includes a PHP handler for the retired www pool.
Next isolate ACME validation from the application, verify webroot renewal,
schedule renewal with reload and review the default vhost before activation.

Operator confirmed the standalone Certbot renewal dry run passed. Webroot
renewal and automatic scheduling still require verification.

Owner elected to automate short-lived IP certificate renewal. Plan twice-daily
checks using standalone while Nginx is stopped and the ACME webroot when
active. Verify the timer and both modes, including reload, before sign-off.

Operator verified the renewal wrapper's standalone simulation and enabled
dancepro-cert-renew.timer. The first check was scheduled for 20 December
2026 at 12:06 UTC. Scheduled execution, webroot validation and reload are
unverified. Next inventory RDS client, trust bundle and runtime configuration
before database commissioning. Keep application services stopped.

Operator console shows dancepro-db-v3 available (MySQL Community, db.t4g.micro,
ap-southeast-2b). PHP has pdo_mysql. The SSH account could not enumerate
migrations. The pinned Git tree contains 219 PHP files under database/migrations.
Recheck as dancepro-deploy. MySQL CLI absent, RDS CA and environment presence
unconfirmed. Verify endpoint, port, security groups, database name, TLS and
recovery settings before any migrations.

Operator confirmed both environment templates and 219 migration files.
The installed global RDS bundle contained 114 certificate markers and its
first certificate parsed. No production .env yet. PHP has pdo_mysql, so
defer CLI package selection. Next obtain the exact V3 endpoint and port,
verify TLS from EC2 and review RDS access and recovery before migrations.

RDS screenshots confirm the expected V3 EC2 association, paired security
groups, MySQL 8.4.11 and 20 GiB encrypted gp2 storage. Single AZ, deletion
protection disabled. DB name shows a dash. Existing schemas remain unknown.
Next obtain endpoint, port and public accessibility for network/TLS checks,
then verify recovery settings and schema state before migrations.

Connectivity screenshot confirms private IPv4 RDS access on port 3306,
active RDS security group and rds-ca-rsa2048-g1. Use the console copy button
for the wrapped endpoint. EC2 DNS, MySQL TLS identity, backup retention and
latest restorable time remain unverified.

Operator confirmed private MySQL TLS verification OK with hostname checking.
RDS console shows one day of automated backups and latest restore time
20 December 2026 09:16 Perth. An OS update was available without an apply
date. No maintenance or backup settings changed. Review retention and rehearse
isolated restore before migration. Authenticated schema inspection is pending.

Owner reported changing database protections. Verify effective retention and
deletion protection after changes settle. EC2 has AWS CLI 2.38.0 and mysqlnd
8.5.13 via PDO. No mysql, mariadb or asm-exec found on the SSH user's PATH.
The required aws-secrets-manager skill was unavailable in the workspace.
Check approved tooling availability before authenticated schema inspection.
No database login or migrations attempted.

After protection changes the operator repeated the MySQL TLS check over
SSH. Verified peer name matched the V3 RDS endpoint. PDO MySQL is available
and no production .env exists. No authenticated Laravel connection yet.

V3 Workbench inspection confirmed an authenticated MySQL 8.4.11 session
with TLS_AES_128_GCM_SHA256. Only the four system schemas were visible.
Next create and verify the empty dancepro schema using the pinned template's
utf8mb4 and utf8mb4_unicode_ci defaults. Application access, Laravel login
and isolated recovery rehearsal remain pending before migrations.

Workbench now lists dancepro alongside the four system schemas. Verify the
new schema's default character set, collation and table count. Application
access and Laravel connectivity remain unverified.

Workbench confirmed dancepro defaults utf8mb4 / utf8mb4_unicode_ci and
zero tables, matching release 4246224. No further schema setup needed
before account provisioning. Resolve missing aws-secrets-manager skill and
asm-exec before handling credentials. Verify effective RDS protections and
isolated restore, then review migrations before execution.

Located and read the official aws-secrets-manager skill in AWS's
agent-toolkit-for-aws repository. The local skill catalogue lacked it.
asm-exec remains uninstalled on the checked paths. Next identify the V3
EC2 instance role and decide where to resolve the application secret
during provisioning. No secrets retrieved or IAM settings changed.

Owner will enter production secrets directly. Defer additional agent tooling
and secret infrastructure for the Laravel deployment. Keep existing RDS
administrator management unchanged. Next check the Workbench tunnel source
and existing dancepro_app accounts, then scope application access to the
V3 schema. Keep migration privileges separate from routine application use.

Operator confirmed Workbench's SSH tunnel originates from the V3 private
address and the account lookup returned no dancepro_app rows. Account
creation, TLS enforcement and schema-scoped grants await verification.

Workbench SHOW GRANTS confirmed dancepro_app at the V3 private address
has SELECT, INSERT, UPDATE and DELETE on dancepro.* and global USAGE.
Check TLS enforcement and a fresh application login before configuring
Laravel. The account lacks schema migration privileges. Review the existing
updater's migration step before activation.

Operator confirmed TLS required and account unlocked, nano available,
runtime identity dancepro, production template present and no .env.
Prepare an inactive private draft outside the checkout. Verify fresh
dancepro_app access before activation. No Laravel login confirmed yet.

Operator confirmed the pinned environment template checksum and creation
of /etc/dancepro-v3.env.draft as dancepro:dancepro 0600. Displayed production
URL, database endpoint, TLS CA and runtime settings matched the plan. The
draft remains inactive. Password entry and fresh application-account login
are unconfirmed. Verify both without sharing credentials or draft contents.

Owner confirmed manual DB_PASSWORD entry in the inactive draft. No secret
values inspected. Verify a fresh dancepro_app session separately. Draft
parsing and Laravel authentication remain untested. Arrange APP_KEY custody
and independent encrypted recovery before activation.

Owner deferred new Secrets Manager entries for V3. Existing RDS admin
management remains unchanged. Offline encrypted storage is under consideration.
Before generating APP_KEY, establish protected primary storage and an
independent encrypted recovery copy. Do not regenerate the key when moving
it to another store.

Owner confirmed V3 is a fresh deployment independent of legacy encrypted
records. Proceed with a new V3-only APP_KEY and independent encrypted recovery
copy. Key creation and draft update remain unconfirmed.

Owner confirmed V3 key entry in the inactive draft and backup. No key
material inspected. Pinned template defaults for sessions, cache and queues
match the database-backed plan and worker timeouts. Verify the draft and
map storage next. Live authentication and migrations remain pending.

Operator confirmed database-backed session, cache and queue draft settings
including secure encrypted sessions and 960-second job retry. S3 names are
placeholders and GuardDuty is off. Sydney bucket inventory confirmed the
previously selected V3 application bucket. Local IAM denied bucket settings,
prefix listing and GuardDuty plan discovery. Next set only the application
bucket with empty root, verify EC2 access and plan coverage, and confirm
isolated media and asset mappings before activation. No AWS changes made.

Owner prefers the existing single V3 production bucket for new media.
EC2 identity matched dancepro-v3-role. Versioning enabled, incoming/ listed,
GetBucketPublicAccessBlock denied. Confirm protection via the S3 console.
Keep operations root empty for incoming/. Proposed separate managed media
and browser asset prefixes need delivery and isolation checks. Legacy
concerts deferred. Pinned release still probes the legacy disk unconditionally
and rejects shared managed/legacy buckets. Keep legacy unmapped and GuardDuty
off in the inactive draft pending acceptance. No AWS changes performed.

Owner clarified that V3 must use only the existing V3 production bucket.
No historical bucket mappings or access are intended. Release 4246224
inherits AWS_BUCKET for omitted competition and managed concert overrides
only. Blank overrides do not inherit. Public uploads need an explicit V3
mapping and the unconditional legacy probe remains a deployment blocker.

Owner wants representative legacy concert and competition copies first,
preserving relative object keys inside isolated V3 prefixes. Later redirect
historical reads only to the original locations without bulk migration.
Keep V2 operational. Inspect V1 concert bucket ownership, writers, delivery,
lifecycle and replication before any archive-wide restriction. V3 currently
rejects same-bucket managed/legacy concerts and has no distinct historical
competition browser disk. No copies or permission changes performed.

## Shared V3 media bucket

[ADR 0063](../decisions/ADR-0063-Shared-V3-Media-Bucket.md) keeps independent
disk settings and uses dotenv references in the production example. The
competition browser now requests the configured physical prefix and returns
relative keys. Managed uploads and deployment validation reject overlapping
media roots. See [the mapping and acceptance checks](../handbook/V3-S3-Uploads.md#v3-media-disk-mapping).
The sample competition disk is also the writable competition target.
Do not switch it to historical storage while new uploads rely on it.

The stopped server still has 4246224 and a separate inactive environment
draft. Update only the matching draft lines and keep the application key.
After owner approval and publication, verify the precise fast-forward diff
before updating the stopped checkout as dancepro-deploy under the deployment
lock. Confirm the runtime can load the new class, run the host doctor and
validate the reviewed configuration before commissioning. This change has
no new dependencies, migrations, routes or frontend build inputs. Re-evaluate
if the published diff includes other changes. The first-build script refuses
existing vendor/assets and the live updater requires an active healthy origin.
Do not use either as a shortcut for this intermediate state.

Live prefix permissions, legacy read-only enforcement, CloudFront path
mapping, sample playback, upload scanning and delivery remain unverified.
No server, bucket, policy, object or Git publication changes made.

Local verification passed via Sail. All 1,177 tests passed with 12,484
assertions, including 15 shared-bucket tests with simulated S3. Targeted Pint
and the 311-variable environment audit passed. Git diff whitespace check passed.

## Read-only AWS review, 20 December 2026

Confirmed the V3 Elastic IP association, restricted SSH/HTTPS, HTTP open for
ACME, private encrypted RDS, seven-day backup retention and deletion protection.
The database security group permits MySQL from the EC2 connection group.
Restore rehearsal is still outstanding. S3 versioning, SSE-S3 and all four
Block Public Access controls were enabled. No bucket policy or CORS rules
were present. GuardDuty was active for incoming/. EventBridge matched the
expected plan, account, bucket and prefix. The results queue restricted
senders to that rule. Consumer receipt and acknowledgement still need testing.

No V3 CloudFront origin exists. The existing managed media distributions
use signed viewers and always-signed OAC. Their managed cache policy omits
query parameters. Configure V3 independently with restricted media, separate
public assets, v and response-content-disposition support. Resolve HLS cookie
domain before use. Review older unsigned distribution dependencies privately.
Next add exact-origin S3 upload CORS and prepare dedicated V3 signing and
CloudFront settings. No AWS resources or permissions changed by this review.

Owner created the dedicated V3 distribution. Read-only review showed
deployment in progress, the Sydney V3 S3 origin with empty path, HTTPS-only
GET/HEAD and no trusted viewer keys or OAC yet. All four bucket public
access blocks remain on. Bucket policy and upload CORS are absent.
Configure OAC and viewer signing before granting scoped S3 access.

Read-only AWS verification confirmed one V3 S3 origin, empty origin path
and the dedicated OAC set to always sign using SigV4. Distribution update
is now deployed. The HTTPS-only default behavior trusts the dedicated V3
key group with one public key. All four S3 public
access blocks remain enabled. Read-only checks confirmed a non-public
bucket policy granting the V3 distribution read access to the four intended
prefixes and upload CORS limited to the test application origin. The only
additional behavior, unsigned HTTPS GET/HEAD for `public-assets/*`, is deployed.
Owner ran a standalone PDO check as the runtime user with the inactive draft.
The application account connected over TLS to the intended database and saw
zero tables. The local signing key passed the OpenSSL check. Laravel startup,
migrations and signed delivery remain unverified. Next resolve placeholder
URLs, mail, Maps, push and the concert cookie domain requirement for IP testing.
Verify public assets, signed media delivery and rejection of unsigned private
requests end to end.

## Private commissioning checks, 21 December 2026

Both production commands now accept opt-in `--private-test` checks for the
[restricted IP trial](../handbook/Amazon-Linux-2023.md#restricted-v3-test-before-launch).
Default launch checks remain unchanged. Sail passed 1,180 tests with 12,511
assertions, listed 724 routes and passed Pint on all six changed PHP files.
Local Sail services were running after restart. No live checks were performed.

Next obtain commit and separate push approvals. Recheck the server revision
and service state before applying the reviewed fast-forward under lock.
Follow the restricted trial settings and validate before seeking migration
approval. Live delivery and the final cookie domain remain outstanding.

## Manual V3 workflow, 21 December 2026

Private testing changes are committed locally at `1f1a68a`. Removed the push
trigger locally. Parsed YAML comparison confirmed manual dispatch is the
only trigger and all jobs and safeguards are unchanged. Sail passed all
1,180 tests with 12,511 assertions. No GitHub run was initiated.

Include this workflow change in the next commit before pushing. The local
`origin/master` snapshot lacks the workflow, so plan on local Sail checks
and manual commissioning until dispatch is available. Verify server state
before updating the checkout.

## V3 host and Laravel connection, 21 December 2026

Operator confirmed the stopped checkout advanced from 4246224 to 9fa6ac4,
host doctor passed, and both new classes loaded. Draft and installed private
validation passed. The installed environment matched the draft with runtime
ownership and mode 0600. Package discovery succeeded. Operator confirmed
GuardDuty configuration. Live scan results remain untested.

Laravel connected as dancepro_app to dancepro on MySQL 8.4.11 using
TLS_AES_256_GCM_SHA384 and saw zero tables. This does not independently
identify the RDS instance. The CLI profile was denied DescribeDBInstances.
Compare the effective host with the V3 endpoint, verify retention and latest
restorable time, and rehearse an isolated restore. Initial static review of
219 migration files found a forward table drop and data deletions. Review
the migration identity and test on an isolated copy before seeking approval
for V3 migrations. No migrations or service starts reported.

## Private V3 branch automation, 22 December 2026

Restored push checks for management-hub-mobile-api and retained manual
dispatch. Delivery requires passing checks and V3_DEPLOY_ENABLED=true. The
workflow requests private-test through the V3 SSM document. The updater
checks the installed configuration before maintenance and applies the same
mode to release validation and dependency checks. Manual updates still
default to full validation. V2 and master remain separate until cutover.

Local verification passed 1,186 Sail tests (12,555 assertions), 16 deployment
tests, shell syntax, permission fixtures, platform requirements, Pint and
the production inventory. JavaScript tests and an isolated Vite build passed
on local Node 22 with installed dependencies. The workflow uses Node 24.
The workflow and SSM shell handoff passed local simulations only.

Next verify the GitHub delivery gate is off, then inspect the V3 host revision,
restricted ingress, migration profile and V3-only AWS targets. Follow the
[adoption procedure](../handbook/Branch-Deployment.md#manual-adoption-and-normal-updates)
before enabling delivery. Verify the installed document version, rehearse
recovery and prove a manual private release. No live deployment was run.

## V3 GuardDuty results consumer, 29 December 2026

Added the systemd service for the existing SQS consumer, included it in the
updater and host checks, and aligned the exact sudoers grants. The release
still requires the consumer and existing dependency checks. No host changes
were made. All 16 deployment tests and 1,187 Sail tests passed (12,545
assertions). Shell syntax, sudoers parsing and systemd verification in Sail
passed. Live acceptance remains pending.

Next confirm GitHub delivery is disabled before the CI-only push. Verify the
installed scanner settings, active protection plan and any existing consumer.
Follow the [host upgrade procedure](../handbook/Amazon-Linux-2023.md#existing-host-guardduty-consumer)
and provision migration access under the commissioning plan. Verify the new
SSM document and a controlled private deployment before enabling delivery.

Deferred resilience change: distinguish scanner availability failures from
invalid deployment configuration. After a healthy release, report a degraded
scanner as a failed GitHub run with the deployed SHA and site status while
leaving the site online. Keep unverified uploads blocked. Test that this path
cannot trigger the maintenance failure handler or hide critical failures.
