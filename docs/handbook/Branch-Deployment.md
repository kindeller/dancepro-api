# V3 branch deployment

## Scope and activation

During private testing, [deploy-v3.yml](../../.github/workflows/deploy-v3.yml)
runs checks on pushes to **`management-hub-mobile-api` only** and retains
manual dispatch for that branch. Keep V2 running independently. Neither
`master` nor another branch may deploy to V3. Switching to reviewed PRs into
`master` for V3 production is a future cutover requiring a coordinated update
to branch guards, infrastructure targets and full launch validation.

It tests the event SHA, then sends that exact SHA through SSM. CI keeps the
Sail programme worker on its own application database, separate from PHPUnit's
`testing` database. Server-side checks
require a clean checkout of this branch, the expected origin URL, membership of
the target in the fetched branch history and a fast-forward from the installed
release. Stale/out-of-order runs cannot roll back a newer deployed release.

Before the first push, verify the repository variable `V3_DEPLOY_ENABLED`
is unset or false. This allows CI without sending a command to AWS.
Set it to `true` **only after a successful manual private host deployment**
and verification of the V3 environment, role and updated SSM document.
Once enabled, every passing branch push can deploy and run pending migrations.
Set it back to false to suspend future delivery while retaining CI. The condition uses
a repository variable because environment variables are unavailable when GitHub
evaluates a job-level `if`.

Create GitHub environment `v3`, restrict its deployment branch policy to
`management-hub-mobile-api`, and supply these environment variables:

| Variable | Value to obtain for the new environment |
| --- | --- |
| `V3_AWS_REGION` | Actual new EC2/SSM region |
| `V3_INSTANCE_ID` | Separate V3 SSM-managed instance ID |
| `V3_SSM_DOCUMENT` | Dedicated V3 command document name |
| `V3_AWS_DEPLOY_ROLE_ARN` | Dedicated GitHub OIDC deployment role ARN |

These are identifiers, not static AWS credentials. The job obtains short-lived
AWS access through OIDC. Scope its trust to the exact repository and environment:
`aud=sts.amazonaws.com`, `sub=repo:OWNER/REPOSITORY:environment:v3`.
Environment branch restrictions are necessary because that subject identifies
the environment rather than the branch. Restrict `ssm:SendCommand` to the exact
V3 instance and document ARNs; allow `ssm:GetCommandInvocation` for polling as
supported by IAM. Do not grant this role access to V2 deployment targets, general
shell documents, RDS administration, S3 deletion or IAM changes. The server's
runtime instance role separately supplies application S3/SES access.

GitHub's manual Run workflow UI requires the workflow file on the repository's
default branch. Push checks can run on the V3 branch while manual dispatch is unavailable. For the first deployment follow the
[commissioning instructions](Amazon-Linux-2023.md#commissioning). Reserve the
manual updater for a healthy running server. This does not permit deploying `master`.

References: [GitHub environments](https://docs.github.com/en/actions/concepts/workflows-and-actions/deployment-environments),
[AWS OIDC setup](https://docs.github.com/en/actions/how-tos/secure-your-work/security-harden-deployments/oidc-in-aws),
[manual workflow requirements](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow).

## Host prerequisites

The supplied newer live deployment script is the operational baseline. The
[permission guide](Deployment-Permissions.md) records its ported identity model,
permission scopes and V3-specific adaptations. The earlier same-user updater is
superseded. Use the [EC2 runtime guide](Amazon-Linux-2023.md) for the prepared
Amazon Linux 2023/PHP 8.5 host: `dancepro-deploy` owns Git/Composer/builds; `dancepro`
runs FPM, Artisan, workers and the scheduler; Nginx stays outside their private group.
All identities and host paths remain configurable in the updater. Translate
FPM, service, timer, sudoers and SSM settings together for another OS/layout.
Use `git@github.com:kindeller/dancepro-api.git` or `https://github.com/kindeller/dancepro-api.git`;
if V3 uses another repository, review/update that guard and OIDC trust together.
For a private repository, provision noninteractive read-only Git access for
`dancepro-deploy` through the approved server credential process. Git prompting is
disabled; do not embed access tokens in the origin URL or deployment arguments.

Install a current SSM Agent with environment-variable interpolation support,
and establish its instance role and outbound SSM connectivity. Register the
[V3 command document](../../deploy/production/ssm-deploy-v3.yaml) separately. Its
inputs are the validated 40-character SHA and `ValidationMode`. The branch
workflow explicitly sends `private-test`. Direct SSM calls default to
`production`. The document accepts only those two values. Update the V3
document and verify its active version before enabling delivery. The old
document lacks this parameter. It invokes the installed script as
`dancepro-deploy`, with a 1,800-second execution timeout. GitHub polls for up to 2,100
seconds and reports SSM output. An Actions timeout/cancellation does not prove
the remote command stopped: inspect SSM status and the host log before retrying.
The exclusive server lock prevents overlapping deployment mutations. A busy
scheduler/deployment causes a noninteractive refusal; retry after it finishes.

The document uses [SSM `ENV_VAR` interpolation](https://docs.aws.amazon.com/systems-manager/latest/userguide/documents-syntax-data-elements-parameters.html)
and refuses to run when the agent does not supply the validated variable.
It does not accept arbitrary command text, branches, server paths or users.

Before enabling delivery:

1. Bootstrap the new host and a compatible V3 database using the runtime guide;
   use `--prepare-first` only on the fresh checkout. Do not import V2 tables and assume
   V3 migrations are an automatic schema/data conversion. Do not seed demo data.
2. Provision the real server `.env` and file-based signing keys outside Git.
   Use [the production inventory](Production-Environment.md); retain the existing
   key custody process. Never put production values in Actions artifacts.
3. Configure private RDS MySQL, network access and TLS using the RDS CA. Set
   `DATABASE_BACKUP_PROVIDER=rds` and `DATABASE_BACKUP_ENABLED=false`. Configure
   RDS backup retention/PITR and rehearse an isolated restore. Laravel's provider
   declaration does not check AWS recovery settings. MySQL CLI/dump tools and an
   S3 backup bucket are optional for this deployment.
4. Configure required private/public S3 disks, instance-role permissions, upload
   CORS and CloudFront signing/delivery. Existing database file references still
   need an explicit copy/verification cutover; configuration does not move files.
5. Follow the [restricted trial configuration](Amazon-Linux-2023.md#restricted-v3-test-before-launch).
   Verify the network restriction separately. Keep scanning, TLS, signing and
   recovery checks enabled. Only the restricted trial permits an explicit pause
   of both 2FA settings for account testing. Private validation requires in-memory
   mail and the specified empty Maps, push and cookie settings.
6. Verify both Laravel queues and GuardDuty result consumption, minute scheduling, reboot recovery,
   upload finalisation, signed media delivery and database/object recovery.
   Before public launch, restore both 2FA settings and real providers, verify email and cookie
   delivery, and run both production checks without `--private-test`.

## Manual adoption and normal updates

The server must first contain this reviewed updater and its validation helpers.
The workflow builds this repository's PHP 8.5 Sail image to bootstrap Composer,
then runs Laravel checks through Sail.

The older updater is hard-coded to `master`; do not invoke it for this branch.
For a new server, bootstrap the reviewed commit directly using the runtime guide.
On an already prepared V3 server, use the approved Git process to adopt this
updater while holding the deployment lock, in maintenance with workers stopped;
reconcile dependencies, schema/assets and caches before returning to service.

The running updater snapshots itself before the checkout changes. The first
push cannot upgrade an older installed updater and use the new flags in the
same invocation. Adopt the reviewed code under lock first, including the
[migration profile and scripts](Amazon-Linux-2023.md#migration-access).

On an existing Amazon Linux host, follow the [worker upgrade procedure](Amazon-Linux-2023.md#existing-host-guardduty-consumer)
before the first dry run. Verify the new SSM document accepts
`ValidationMode` before enabling GitHub delivery.

For the restricted trial run these as `dancepro-deploy` with the tested SHA:

```bash
cd /var/www/dancepro-api
bash scripts/dancepro-deploy.sh --private-test --dry-run FULL_BRANCH_COMMIT_SHA
bash scripts/dancepro-deploy.sh --private-test FULL_BRANCH_COMMIT_SHA
```

The dry run checks the installed configuration before maintenance. The
release revalidates after clearing caches and checks dependencies in the
same mode. A failed check never triggers a fallback to another mode.

Full launch checks remain the default for manual updates:

```bash
cd /var/www/dancepro-api
bash scripts/dancepro-deploy.sh --dry-run FULL_BRANCH_COMMIT_SHA
bash scripts/dancepro-deploy.sh FULL_BRANCH_COMMIT_SHA
# Optional compatibility flag; both forms authorise pending migrations:
bash scripts/dancepro-deploy.sh --non-interactive FULL_BRANCH_COMMIT_SHA
```

As in the supplied script, specifying an exact SHA authorises migrations without
terminal prompts. A dry run also takes the lock, fetches/logs and performs runtime,
configuration, database and local-origin health reads.
It does not build, enter maintenance, change checkout/schema/caches or stop/start
services. It does not guarantee that the target build or provider smoke tests pass.

The live updater snapshots itself, takes the exclusive scheduler/deployment lock,
validates the clean branch/origin/runtime/services/configuration and previews the
pinned target. It archives only tracked inputs into private deployment-owned staging outside application storage,
checks target platform requirements and builds/validates all eight Vite entries,
their imported chunks and assets **before maintenance**. Tailwind receives the
installed Laravel pagination templates; rebuild/review styling if an update
changes those framework templates. No production `.env`, keys or uploads enter
staging. Composer installs locked production packages after activation.

Before maintenance, it repairs tracked code/vendor access and only deploy-owned
cache/view/maintenance leftovers using the supplied permission scopes. It enters
maintenance **as the runtime user**, verifies origin HTTP 503 and stops the two Laravel workers
and the GuardDuty results consumer. It tags the old code locally, updates Git, repairs code, installs locked
Composer dependencies with scripts disabled, repairs source access, runs package discovery as the runtime user, then repairs generated
leftovers again. The runtime account cannot overwrite source.

Provision [migration access](Amazon-Linux-2023.md#migration-access) before
the first run. The updater checks both database identities before maintenance,
including during dry runs. After publishing assets, it clears caches and
validates as the runtime user. The deployment user rechecks the target and
runs migrations with a private profile. The runtime user checks for pending
migrations and rebuilds caches.
It reloads FPM, checks dependencies, runs the CLI route/player checker under that
same runtime identity, verifies the served player bytes and confirms maintenance
remains active. It then reopens, verifies `/up`, home, login and the public API
against this instance's loopback origin, and starts/checks all three workers. Finally
it writes the private current-deployment record. No deployment PHP runs as root.

Deployment performs no logical dump, S3 backup upload/pruning or automatic
`operations:secure-documents --apply` data cutover. Review document/public-file
migrations separately. Build-only Node packages stay in private staging instead
of being installed/pruned in the live root. Logs identify retained staging and
previous assets for recovery; operators should remove reviewed obsolete local
staging directories after the recovery retention period to avoid disk exhaustion.

If the build fails before maintenance, the old release stays online. Failure
after maintenance requests closure and stops all three workers, including failures
after reopening. A bootstrap-independent maintenance fallback handles broken
Composer/application bootstrap, preserving the supplied atomic maintenance-file
replacement and verifying HTTP 503. Inspect warnings and block ingress if closure
cannot be established. There is no automatic code or schema rollback. Follow
[the recovery procedure](Amazon-Linux-2023.md#recovery), accounting for RDS
recovery and S3 object history separately.

This remains a single-host in-place deployment. Drain long-running HTTP requests
at ingress when necessary; maintenance does not terminate requests already
admitted. Multi-host rolling releases and zero-downtime deployment are outside
this preparation.

## Verification

Local verification and remaining live acceptance are recorded in
[the deployment milestone](../milestones/Branch-Deployment-Preparation.md).
