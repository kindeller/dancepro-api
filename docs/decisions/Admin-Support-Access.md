# Admin support access

Date: 1 October 2026

## Decision

An active administrator may start a 30-minute, audited support session for another
active account from Customer accounts or the Message Centre. Customer accounts
search also includes studio, crew and admin users. The explanation prompt is hidden by default for the current single-admin workflow.
Set `SUPPORT_ACCESS_REQUIRE_REASON=true` to show and require a short support reason
when additional administrators are introduced. Without it the audit records
"Administrator support access"; actor, target and action auditing remain enabled.
Inactive, anonymised, merged and self targets cannot be selected. Do not reuse the
local test switcher for production support.

The authenticated web session remains the administrator's. Middleware after
session authentication and before route bindings changes only the effective user
for the request, then restores the administrator before session authentication
stores its password hash. Never log in as the target, issue their remember cookie,
read their password, or grant the administrator's permissions to a customer.
Two-factor enforcement continues to check the authenticated administrator.

A support session is bound to its actor. Check the actor's admin permission,
target's active state, expiry and end state on every request. Regenerate the session
ID and CSRF token when entering/leaving. Expired or revoked sessions redirect
without performing the attempted operation. Nested support sessions and the local
test account switcher are blocked. The banner explains that the mode applies to
all tabs sharing the browser session and offers a POST/CSRF-protected exit.

## Restrictions

Use an explicit route allowlist, not just hidden controls or a list of known
payment endpoints. New routes are unavailable until reviewed. Allow account/profile,
family, studio/event, gallery/cart/favourites and message support within the target's
normal permissions. Crew profile and availability corrections are supported.
Admin routes, checkout, order/payment screens, invoices, crew timesheets, payment
operations, account security, password/email changes, contract signing and original
media downloads are unavailable. Payment fields are not rendered in the crew
profile and submitted payment fields are rejected server-side. Ordinary crew
profile saves preserve the encrypted banking fields. Free-text messages and
attachments remain visible as customer-supplied support material.

Concert streaming uses the target's actual access grants rather than inheriting
anonymous concert unlocks previously saved in the administrator's browser session.
Support mode does not grant studio membership, media entitlements or verified status.
Unverified accounts still see their verification page; support cannot verify or
accept terms on someone's behalf.

## Audit and persistence

`support_sessions` records actor, target, reason, start, expiry and end.
`support_session_actions` records attempted mutations and denied requests, including
route, route resource identifiers, response status and time. Form values, passwords,
message contents, access codes and query tokens are not copied into the audit.
Existing feature records still refer to the account whose data was changed; the
support audit identifies the administrator responsible. Recent history is visible
on the Act as page. Ordinary login/activity is not presented as a new target login.

The additive migration creates only these two tables. Rollback drops the action
table before its parent and does not alter accounts, entitlements or payment data.
Rolling back would discard the new support audit history; preserve it first if used.

## Verification

Feature coverage includes real-account profile changes, actor restoration,
privilege and studio boundaries, hidden/preserved crew banking fields, denied
payment/security requests, expiry/revocation, actor-bound sessions, message/account
entry points and isolation from previous concert session unlocks.
