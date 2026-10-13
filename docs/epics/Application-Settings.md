# Application settings

Status: planned, not implemented. Added 3 October 2026 at the owner's request.

Create a permission-controlled administration feature for configurable application
settings. Store validated values centrally, record actor/time/before/after audit
history, and invalidate cached settings consistently across web and workers.
Keep infrastructure values and secrets in deployment configuration. Do not expose
AWS credentials, bucket policy editing or security-service credentials in the UI.

The first upload-policy settings should include:

- AV scanning for external studio submissions, enabled for production by default.
- A separate option to scan internal staff/crew uploads, default off initially.
- An all-files policy covering web, mobile, laptop and generated/imported content;
  define trusted generated content and legacy migration treatment explicitly.
- Purpose-specific size allowances, scan ceilings, retry behaviour and safe
  customer/admin status messages. Upload allowance and scan capability are separate.

Use the direct-upload and studio scan records for deferred processing, quarantine,
retries and monitoring. Internal/all-file policies must capture the effective
policy when an upload starts so later settings edits cannot silently release a
pending or rejected file. Limit scanner concurrency and prevent duplicate jobs.
Changing a switch must not mark unscanned historical files clean or publish
blocked content. Any
bypass/release operation needs separate permissions and auditing, not an implicit
consequence of disabling scanning.

Acceptance: all supported clients obey the same policy; owner/target binding and
scan gates remain enforced; processing survives retries/restarts; changing settings
is audited; infected, oversized and unavailable-scanner cases remain visible.

This session adds only this planned feature. No settings screen, settings table
or internal/all-files AV toggle is implemented. See
[current S3 upload behaviour](../handbook/V3-S3-Uploads.md).
