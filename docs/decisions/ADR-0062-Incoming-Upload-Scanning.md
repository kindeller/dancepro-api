# ADR 0062. GuardDuty for incoming uploads

17 December 2026. Accepted. Opt-in integration added. AWS setup and acceptance pending.

Use automatic GuardDuty Malware Protection for S3 in Sydney for every customer
and studio upload, including programmes, attachments and studio-supplied videos.
Include crew chat, event communications, venue maps, operational documents,
booking programmes, programme sources and title card archives currently covered
by the scanner. Keep DancePro-produced concert media, bulk photography and
backups outside the scan scope. Estimate cost from all incoming bytes and
requests, including replacements and videos.

Use a dedicated private prefix, proposed as `incoming/` in
`dance-pro-v3-production`. GuardDuty matches object key prefixes, so one rule
covers all nested categories. Laravel must assign keys and restrict upload
permissions to prevent clients writing directly to released or excluded paths.
Keep existing authorisation and size limits. Where invitations are used, bind
each short-lived invitation to one authorised submission and enforce single
use in Laravel.

Keep files unavailable for download, preview, OCR or downstream processing
until a trusted clean result matches the exact uploaded version. Release only
that version. Handle duplicate and delayed results safely. Block missing,
failed, skipped or unsafe results. A replacement requires its own scan.

[ADR 0065](ADR-0065-GuardDuty-Only.md) supersedes the initial opt-in rollout.
Keep readiness checks in place. Verify ordinary forms and direct multipart uploads,
including oversized files, failed scans and attempts to bypass intake.

## Compatibility requirement

Preserve existing customer, studio, crew and admin workflows. Require no new
invitation, screen, confirmation or manual move. Keep current API contracts,
attachment associations, final storage conventions, permissions, notifications
and processing rules. Keep intake paths and scanner details private. Run the
existing acceptance logic exactly once for the verified file and keep the
previous approved file available until its replacement passes.

Studio uploads already support background scanning. Customer direct attachments
and ordinary scanned forms currently wait for a result. Test delayed results,
timeouts and retries against existing clients before rollout. Never report
success early or silently change a synchronous response to pending. If existing
timing or error handling cannot be preserved, seek review before rollout.
