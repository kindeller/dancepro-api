# Competition release communications

Date: 3 October 2026
Status: Implemented and verified locally; 1,265 tests / 14,015 assertions passed

## Decision

Competition sections continue to become customer-available from the existing
P1/P2 contribution readiness rules. There is no extra release checkbox. A guest
who requested an event update receives the existing once-only notification when
the first ready section contains a verified photo. Programme additions use the same readiness/photo scope as prepared routines. An all-empty or all-waived
section alone does not announce uploads. Existing accounts do not receive this
opening email, including guests who created accounts before a queued opening
message is processed. Concert notifications retain their existing rules.

Account recommendations use individual engagement records with action
`recommendation_seen`. Counts deduplicate dancer/studio matches and include only
ready routines with verified photos or available verified video. The red routine
dot is on the image; event, My Events and My Media badges count unseen routines.
IntersectionObserver submits visible cards, not the whole event. Server validation
limits writes to the authenticated account's currently recommended routines for
an accessible competition. Support Act as sessions preserve read state. This
reuses engagement storage instead of creating a second notification ledger.

## Final messages

The owner chose review/send after all required media is ready. Competition task
**4.3 Media-ready messages** follows the existing preparation, crew, photos,
videos, follow-ups and informational finance outcomes. Completion derives from
recorded message delivery, while other source work can reopen independently.

Sending requires the competition to have concluded, the current programme to be
confirmed, every required photo section and video routine to be complete or not
required, actual customer media to be available, and an event sharing link to be configured.
An entirely empty/waived photo-only event cannot announce that media is ready to order. Unknown finish times fall
back to the end of the last recorded competition day. Queued jobs recheck readiness.

The first send freezes the recipient group, event wording and sharing link in
`competition_media_deliveries`. A preview digest rejects changed readiness or
recipient lists. The group contains verified account registrations, consented
unsubscribed-filtered guest registrations and the organiser contact. Guests whose
email belongs to an account receive the account version; duplicate guest/account
registration records do not create duplicate account messages. Organiser delivery
is deliberately separate from a customer message if that contact is also a customer.

Each job claims one queued delivery before sending. Sent, skipped and currently
sending deliveries are not requeued by repeat clicks. Failed deliveries can be
reviewed and retried with the reviewed event wording and current sharing link.
Readiness digests and jobs also check that the event sharing link has not changed. Account email preferences are rechecked at delivery time;
an account inbox notification is still recorded when that email is disabled.
A guest who unsubscribes after review is marked skipped. A transport failure
between remote mail acceptance and local status recording cannot guarantee
exactly-once mail; retries require admin review. Later registrations do not reopen
a completed historical recipient group or receive an unsolicited final resend.

## Organiser access

The organiser receives the established event/account sharing link, a QR PNG,
editable share wording and an event-only Top Pics album. Private signed links
expire after three months. Album, individual original downloads and ZIP requests
check the organiser delivery and restrict files to verified, non-duplicate Top
Pics in that event's current gallery plan. No other event's files are accessible. Album media and ZIP throttles use separate
keys, so browsing a hundred thumbnails does not exhaust the ZIP allowance.
Photo and album download requests record counts, last request time and file count
on the organiser delivery, retaining Laravel as the public tracking endpoint.
The ZIP streams originals through their configured storage disk into temporary
local files, includes a licence README and cleans local preparation files. This
uses the storage abstraction without requesting AWS credentials or deleting S3
objects. Large/remote albums can take longer than local ones; a background archive
worker remains a future optimisation for this organiser-only endpoint.

Copyright remains with DancePro. Promotional rights are limited by the existing
booking/licence agreement; the email and album do not invent an unrestricted
commercial licence. They include attribution, performer privacy and Help/licence
links. Promo artwork is explicitly deferred, and Top Pics selected later appear
in the same event-only album while its link remains valid.

## Compatibility

Entering a competition code still saves the event in My Events and opens the
full day/section/competitor gallery, regardless of whether profile names match.
Competition packages can still be ordered while their videos are pending. An
earlier incomplete section (ordered by day/date and natural section number,
including added sections) followed by ready sections produces an orange caution
with missing role counts and an upload-progress link; it clears at its source.
No additional email is required for every section or photographer upload.

## Operations

Run the normal Laravel scheduler for the existing minute-by-minute guest opening
notification scan, and a queue worker consuming the configured default queue for
notifications/final messages. A newly requested local Mailpit final send uses the
existing rehearsal guard to run only those new deliveries after commit; it never
drains old queued mail. Account email changes suppress delivery to the old address
while retaining the account notification. Local previews/tests fake mail and queues. No emails
were sent for QA, and production scheduler/provider/storage checks remain deployment
work. Migration rollback removes only the new competition delivery table.
