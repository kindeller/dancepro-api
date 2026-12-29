# ADR-0060: Shared competition folder names

Status: accepted by owner, 5 October 2026; implemented locally.

## Decision

Finder corrections to numbered competition sections and competitors become shared
programme names for the customer gallery and connected P1/P2/V laptops. This
supersedes the name-comparison-only and no-automatic-rename portions of ADR-0025.
Approved revisions and upload-plan snapshots remain immutable. Routine numbering,
hierarchy, UUIDs, photo identities and media references do not change.

A programme/node title registry stores the current correction, previous names and
actor. Effective competition nodes apply these titles across the gallery, tracker
and media workspaces. Existing editable draft titles and routine catalogue names
are updated; saved invoices/order snapshots are preserved. Administrator draft
name edits also update an existing correction.

Folder inventory reports share genuine local name changes under the existing
event/role access checks and event transaction lock. First reports from stale
laptops cannot replace an established correction. Known previous names return
shared_name rather than a mismatch; unrelated competing names still need review.

Connected uploaders refresh every 30 seconds when idle, or immediately through
Check folders. They cache shared display names for offline reopening and safely
rename recognised local folders while preserving numbers and immutable manifests.
Moves run through the photo-library actor, preflight destinations and links, preserve
queued/uploaded photo IDs and Top Pics, and roll back completed moves on failure.
A conflict keeps the existing media. Changes are deferred while upload is active.

## Migration and recovery

The new title table contains naming metadata only. Rolling it down removes the
shared correction history but leaves routine IDs, plans and media untouched. A
backup is required if those corrections must be retained. No populated table was
rolled back during this change.

Updated stations distinguish adopted shared names from deliberate Finder edits
using the optional shared_title baseline in folder observations. A follower cannot
undo a newer correction by re-reporting a previous server response. Local Finder
edits made while a request is in flight are preserved for the next report. Folder
moves also require a selected event role, so an unconfigured station cannot erase
a correction before it has reported its own names.
