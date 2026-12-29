# Automatic released concert access for Studio Hub accounts

Date: 2 October 2026

## Decision

Released concerts automatically appear in My Gallery for every active, verified account with Studio Hub access to that studio. Ordinary customer studio registrations still require the video access code. The owner clarified that automatic access applies to all Studio Hub users, rather than only the person releasing the concert.

Reuse the existing concert access grant with a distinct `studio_hub` source. Synchronise eligible, already released concerts when an account's concert grants are read, so existing releases and users linked later work without a manual backfill or entering the family code. Serialize creation by user and retain existing revoked, expired or soft-deleted automatic grants.

## Permissions and lifetime

- Confirm an active Studio Hub access record, or existing verified membership plus a recognised studio contact, independently of ordinary gallery access.
- Require the current director release and published concert before creating access. Recheck Studio Hub permission when using the grant; revocation stops access.
- Retain concert and code-group expiry and streaming windows.
- Automatic Studio Hub grants belong to the directly linked account and are excluded from inherited family grants. Ordinary family/customer code access is unchanged.
- Read-only support sessions do not create automatic grants.

No schema migration or additional media copy is required. Studio Hub does not display family sharing settings or released video access codes. Families receive the supplied email template and enter their video access code.
