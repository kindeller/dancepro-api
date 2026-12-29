# Mac Uploader sign-in

Accepted 29 December 2026.

## Decision

The crew-only Mac Uploader uses an email and password without a second
factor. A dedicated login checks the active account and crew profile.
Administrators must meet the same requirement. The regular staff, mobile
and website sign-ins keep their two-factor rules.

The server grants a single `mac-uploader` ability. The programme middleware
accepts it only on the event preparation and upload routes and checks
crew access on every request. Existing event permissions still apply,
including the wider event visibility of administrators with crew profiles.
Other tokens continue through the existing explicit staff ability check.

## Consequences

Private distribution of the Mac app does not make its login endpoint
private. Anyone able to reach the API with valid crew credentials could
use those Uploader permissions. Login throttling, token expiry, logout
and event checks still apply. A client-supplied device name cannot select
the authentication policy or grant extra permissions.

Deploy the API change before using Uploader 0.2.5 against a remote server.
The app ignores saved general staff sessions and requests a fresh sign-in.
It never retries against the general staff login. Existing staff tokens
retain their normal server lifetime unless revoked.
