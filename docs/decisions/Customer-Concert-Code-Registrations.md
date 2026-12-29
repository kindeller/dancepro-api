# Customer concert code registrations

Date: 2 October 2026

## Decision

Remember a customer's successfully entered concert code for the verified studio,
independently of the individual concert access grant. Store a salted password
hash, never another plaintext code. A verified active customer opening media
receives available released concerts in later code groups for that same studio
when the existing recoverable group code matches their registration.

New customers entering a reused code receive all currently available matching
releases, including earlier groups. Each group retains its own streaming and
download deadlines; code reuse does not restart those periods. A different studio
using the same text does not confer access without a registration for that studio.

Existing password grants can establish a registration when the original code
can still be verified. Do not infer a replacement code after rotation, or use
revoked/deleted grants as proof. Expired original grants may establish historical
code entry but cannot themselves be revived. Existing grants, including revoked,
deleted or expired grants, prevent automatic replacement for that concert.

Studio Hub grants remain a separate role-based mechanism. Read-only support
sessions do not synchronise grants. Ordinary customer code registration requires
an active account, verified email and a verified association with an active studio.

## Storage and rollback

`customer_concert_code_registrations` belongs to Customers and contains user,
studio, UUID, code hash and optional revocation time. Synchronisation locks the
customer row to avoid duplicate registrations or grants. Removing this table on
rollback loses remembered-code registrations, while existing concert grants and
their deadlines remain. Existing valid grants can be checked again after the
migration is reapplied; codes changed since original entry require re-entry.

## Consequences

Reusing a code for a studio deliberately grants its prior registrants access to
later available releases. Use a different code when a different audience is
intended. Independent 3.5 review groups keep separate approval/email histories
and release clocks even when the code text is identical.
