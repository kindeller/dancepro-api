# Competition franchise media codes

Accepted: 3 October 2026, following owner clarification.

A competition franchise uses one media access code regardless of event date.
Express Dance Challenge uses EDC; its internal event references append the month
and two-digit year, giving EDC1126 and EDC127. Customer and guest registration
still identify a specific event, so a shared code does not grant every date at
once.

CompetitionMediaAccessCodes resolves the shared code for customer/guest entry
and sharing-link fingerprints. The initial code is the saved franchise prefix.
Explicit replacements use competition_contacts.media_access_code_hash; that
field is excluded from model serialization. Existing per-event hashes do not
override an attached franchise. A one-off event without a saved competition
contact continues to use its own hashed gallery setting.

Gallery settings edits the franchise code under a contact lock, records the
shared scope in the existing setting audit and detects stale shared-code
fingerprints from the editor. Replacements invalidate old event sharing links
and QR codes across the franchise. Existing verified registrations remain
valid, matching established code-change behavior. The internal prefix, confirmed
programme snapshots and media paths are not renamed by a media-code edit.

The migration adds one nullable hash column. Rolling it back removes that
replacement and returns the resolver to the franchise prefix; this consequence
requires care in an operational rollback.
