# ADR-0060: Branch deployment and RDS-managed recovery

Date: 31 October 2026. Status: accepted for the requested V3 deployment preparation.

## Context

The owner requested adapting the live application's GitHub deployment work for
this application on a separate EC2-style server, RDS MySQL and S3. The existing
V3 updater targets `master`, prompts interactively and requires application
logical backups despite RDS-managed recovery being the selected approach.

## Decision

Deploy only tested, exact commits from `management-hub-mobile-api`, using GitHub
Actions OIDC and a dedicated SSM command document/instance. Per the owner's
clarification, use the supplied newer live updater as the process baseline,
including separate deploy/runtime identities, scoped permission repair, private
staging/logs and origin checks. Adapt its host settings to V3's prepared Ubuntu
runtime (`dancepro-deploy` / `dancepro`), with the two V3 workers and scheduler lock.
The earlier same-user adaptation is superseded. Keep AWS delivery
disabled until separate-host acceptance. `master` remains the integration branch.

Make database recovery ownership explicit: `DATABASE_BACKUP_PROVIDER=rds` with
application dumps disabled for this deployment. Preserve application-managed
logical backups as an alternative provider. Neither code updates nor Laravel
configuration validate or configure RDS retention/PITR. Deployments do not take
database dumps, trigger snapshots or prune backups. Manual snapshot automation
is deferred as requested.

## Consequences

Target branch membership and fast-forward checks guard both manual and automated
updates. Production values and infrastructure identities must be provisioned
separately. Operators must verify actual RDS recovery and schema compatibility
before migration; a rollback tag only restores a code reference. S3 recovery and
key custody remain separate. Data cutover is an explicit operation rather than
an automatic step on every deployment. Multi-host/zero-downtime release design
remains outside this single-host preparation.
