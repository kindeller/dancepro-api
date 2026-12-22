# ADR 0064 - Separate V3 schema migration access

Accepted 21 December 2026 for Amazon Linux 2023. Host acceptance is pending.

## Context

The application account needs ordinary data access. The release process also
needs schema changes. Putting a second connection in shared configuration
would give PHP-FPM and workers access to its credentials through Laravel's
configuration cache.

## Decision

Run migrations as the existing trusted release owner, `dancepro-deploy`.
Boot a separate Laravel CLI process using an administrator-provisioned
deployment profile and private bootstrap caches. Use the normal MySQL
connection as that process's default so framework migrations, models and
data updates use the same identity. Keep the runtime environment unchanged.

Before maintenance and immediately before migration, compare the MySQL
server UUID and schema reported by both TLS sessions and verify their
authenticated users. Stop on a mismatch. A successful comparison establishes
agreement between connections. An operator must still verify the V3 endpoint
independently and rehearse recovery.

## Consequences

The trusted deployment user can read the migration profile between releases.
Only approved release code and dependencies should run as that user. Keep
the profile outside the checkout, excluded from runtime access and logs.
Future migrations that depend on application-specific configuration require
explicit review. A failover between checks may require a fresh run.
No new sudo privileges, database clients or changes to the web account are
required. See the [operator procedure](../handbook/Amazon-Linux-2023.md#migration-access).
