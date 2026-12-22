# V3 branch deployment

Prepared 31 October 2026 for the separate V3 server. This is repository preparation,
not an installed or verified AWS deployment. Existing V2 production files supplied
for comparison were read only. No AWS or GitHub settings were changed.

## Scope and activation

The deployment source is **`management-hub-mobile-api` only**. `master` stays the
integration branch and cannot trigger this deployment. The workflow at
[deploy-v3.yml](../../.github/workflows/deploy-v3.yml) runs only by manual dispatch.
Select `management-hub-mobile-api` when starting a run. Pushes skip both CI and deployment.
It tests the event SHA, then sends that exact SHA through SSM. CI keeps the
Sail programme worker on its own application database, separate from PHPUnit's
`testing` database. Server-side checks
require a clean checkout of this branch, the expected origin URL, membership of
the target in the fetched branch history and a fast-forward from the installed
release. Stale/out-of-order runs cannot roll back a newer deployed release.

AWS delivery is initially skipped. Set repository variable `V3_DEPLOY_ENABLED`
to `true` **only after a successful manual host deployment**. The condition uses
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
default branch. Until the workflow reaches the default branch through review,
run checks locally using Sail. For the first deployment follow the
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
only input is a validated 40-character SHA. It invokes the installed script as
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
5. Provision real mail, Maps, mobile push, support/privacy URLs and the [upload scanner](V3-S3-Uploads.md). Those
   remain required by current production checks, including legacy media/signing
   access; this change does not introduce feature-scoped validation bypasses.
6. Prove both workers consume jobs, minute scheduling, reboot recovery, upload
   finalisation, media delivery, outbound mail and database/object recovery.
   `/up` alone is insufficient.

## Manual adoption and normal updates

The server must first contain this reviewed updater and its validation helpers.
The workflow builds this repository's PHP 8.5 Sail image to bootstrap Composer,
then runs Laravel checks through Sail.

The older updater is hard-coded to `master`; do not invoke it for this branch.
For a new server, bootstrap the reviewed commit directly using the runtime guide.
On an already prepared V3 server, use the approved Git process to adopt this
updater while holding the deployment lock, in maintenance with workers stopped;
reconcile dependencies, schema/assets and caches before returning to service.

Run subsequent updates as `dancepro-deploy` with the exact tested branch SHA:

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
maintenance **as the runtime user**, verifies origin HTTP 503 and drains both
workers. It tags the old code locally, updates Git, repairs code, installs locked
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
against this instance's loopback origin, and starts/checks both workers. Finally
it writes the private current-deployment record. No deployment PHP runs as root.

Deployment performs no logical dump, S3 backup upload/pruning or automatic
`operations:secure-documents --apply` data cutover. Review document/public-file
migrations separately. Build-only Node packages stay in private staging instead
of being installed/pruned in the live root. Logs identify retained staging and
previous assets for recovery; operators should remove reviewed obsolete local
staging directories after the recovery retention period to avoid disk exhaustion.

If the build fails before maintenance, the old release stays online. Failure
after maintenance requests closure and stops both workers, including failures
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
