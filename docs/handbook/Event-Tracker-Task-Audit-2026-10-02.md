# Competition tracker process audit

Date: 2 October 2026
Scope: the full competition workflow, from event setup through programme, crew,
capture/upload, customer availability, follow-ups and recorded event revenue.
The owner clarified that this is a process audit, not only a task-page review.
Useful concert fixes found during the initial audit are retained with owner approval.
Verification status: complete locally.

## Task-by-task check

| Task | Page and controls | Status/readiness details |
|---|---|---|
| 1.1 Event details | Existing event editor; days/roles, task bar and seven tabs. | Venue, event code, scheduled days and required roles must be present. Preparation target uses the first scheduled day. |
| 1.2 Programme | Existing programme preparation workspace; source PDF and review tools. | Green only when the latest confirmed revision matches the current draft version. Subsequent draft changes reopen confirmation; routine identities are retained. |
| 2.1 Crew ready | Dedicated event availability page; outstanding names expand into dates, shifts and roles. | Required quantities and shift-specific overrides must be filled; arrival/start/finish recorded; every current assignment published and acknowledged. Drafts remain Pencilled and do not count as waiting for acknowledgement. Morning precedes afternoon. |
| 3.1 Photos | Existing competition photo workspace; section and role readiness. | Every required event-role contribution must be complete/verified or explicitly waived for each section. P1 alone cannot finish a P1/P2 requirement. Missing setup/stale plans remain visible; no second release tick. |
| 3.2 Videos | Existing matching/batch workspace; useful Programme prerequisite page when the confirmed upload plan is missing. | Every applicable routine must have available, verified customer video. Incomplete batches, unverified files, unmatched/failed files, HOLDs and earlier-programme batches prevent false completion. All valid clips in a completed batch are delivered together. |
| 4.1 Follow-ups | Dedicated issue list and open operational task follow-ups, with links to their source tools. | Recorded media exceptions plus Open/Waiting administrative follow-ups. Resolved follow-ups leave the list. Ordinary outstanding uploads remain in Photos/Videos and are not red exceptions. |
| 4.2 Finance | Existing event revenue workspace; GST-inclusive photo/video/mixed sales, refunds, crew costs and entered expenses. | Informational. It does not certify all external costs or payments and does not block operational media readiness. Financial follow-ups stay in Finance. |

Fixed one competition prerequisite message: the video task for a photos-only
event with no programme plan now says **Competition videos are not required**
and links to event details. It no longer incorrectly asks for programme preparation.
The automatic service-exclusion rule itself was already correct.

## Shared details checked

- Exactly one phase-coloured task bar per page, with the correct numbered task
  and event/date context. Seven same-event tabs show the current task; narrow
  layouts scroll the tabs and keep the current tab visible.
- Status remains automatic. Responsibility is distinct from a roster assignment.
  Optional deadlines, responsibility and follow-up notes save in isolated,
  audited competition records. Opening pages does not create metadata.
- Clearing an overridden deadline restores the existing preparation deadline, or
  no deadline for tasks without one. No photo/video delivery deadline is invented.
- Completed on uses a reliable source timestamp when available. Otherwise it
  explicitly says Not recorded instead of inventing a completion date.
- Notes retain their author/date and are escaped. Open operational follow-ups feed
  into 4.1, attention counts and operational completion; Finance stays separate.
- Back to event tracker preserves validated competition filters and matching
  return position; it cannot apply a saved concert return position.
- Scheduling permissions, unknown tasks, cancelled events and cross-type links
  are guarded. Manual status/completion overrides are rejected.

## Verification

Desktop/mobile browser checks passed at 1440px and 390px for all seven bars and
tabs, current-tab visibility, status guidance, dialogs, AJAX saves, navigation and
no page overflow. The pages used real Blade output from rolled-back fictional
fixtures. Existing competition feature coverage also checks metadata isolation,
audit records, deadline restoration, missing plans, service exclusions, P1/P2
readiness, HOLDs and named crew acknowledgements.

The integrated competition tests passed (10 tests / 127 assertions). All 15 Python
programme-reader tests and all 12 native CompetitionFolders tests passed. Scoped
Sail Pint and `git diff --check` passed. The retained concert fixes also passed
all 18 real Blade task-page browser checks at 1440px and 390px. The corrected
photos-only prerequisite page passed separate desktop/mobile browser checks and
visual inspection. Its focused task-bar tests passed (5 tests / 127 assertions).

Final complete Sail regression suite passed: **1,240 tests / 13,736 assertions**
(`./vendor/bin/sail artisan test --compact`). The first audit run exposed a duplicate
role in the new test fixture; the assertion was moved to the intended unprepared
photos-only fixture, its focused tests passed, and the full suite was rerun successfully.
`git diff --check` and the final scoped Pint check passed.

## Full process verification

A new integrated feature test starts with the actual Add competition request and
runs the production actions and routes through the following transitions:

1. Save organiser, venue, media roles and morning/afternoon shifts; 1.1 becomes
   Complete while the unreceived programme and unfilled crew keep the process open.
2. Prepare, save and confirm the programme; retain day/section/routine identities
   and leading-zero numbering, then connect the confirmed upload plan.
3. Save both shift times together, including automatic arrival/setup calculation.
   Pencil three qualified crew into both shifts, publish, list the three outstanding
   people and acknowledge every assignment through their own account. 2.1 becomes READY.
4. Record each photographer role's completion through FinishPhotoUploads, including
   intentionally empty items. Existing upload/gallery tests separately exercise
   received JPEG bytes, verification failures, duplicates, P1/P2 readiness, waivers,
   day/assignment scope and customer image/cart permissions.
5. Start a video batch from recorded verified uploads, complete it using the actual
   service and assert customer-visible media. Completion is withheld before that
   action. HOLD hides the routine and reopens the process; unholding restores both.
   Existing video-upload coverage separately verifies receipt, multiple clips,
   held routines and pending order fulfilment.
6. Open a photo-task follow-up via the actual task-bar save route. It appears in
   4.1 and blocks operational completion. Resolve it and completion returns.
7. Open Event revenue; GST-inclusive photo/video/mixed cash, refunds, fractional
   event days, frozen/estimated crew costs and entered expenses retain their existing
   reporting tests. Finance remains informational and does not certify settlement.
8. Save a later programme draft. Confirmation reopens and the event stops being
   operationally complete. Separate regression coverage checks that reapproval with
   a newer plan requires reconciliation instead of silently reassigning old uploads.

Scheduling regression coverage also checks consecutive-shift cautions across roles
while pencilling (hidden after publication), team-leader profile eligibility and
exclusive crowns, material-change re-acknowledgements, equipment-only media
changes that preserve acknowledgement, chronological shifts, focus filters and
pre-start checks only on the first competition shift of each day.

Programme-reader coordinate tests cover competitor/section discrimination and one
shared Improvisation item per section. Existing customer tests cover code registration,
ready-media access, recommendations and order catalogue isolation. These remain
part of the regression suite, rather than duplicating their implementation here.

A read-only check of local recorded data resolved all seven task details for all
17 active competitions (119 task details). Twelve video tasks had no usable confirmed
plan; required-video tasks retain their Programme prerequisite page. This check did
not repair, reapprove or release historical events automatically.

## Retained shared/concert corrections

- A confirmed programme with a later unconfirmed draft shows Changes to confirm.
- Shared roster readiness checks quantities and shift-specific role overrides.
- 3.5 completes only from a successfully sent initial approval email, consistent
  with the existing studio review/release gate. Old manual overrides do not certify it.
- Task instructions describe studio videos as separately ordered concert files,
  automatic concert upload completion and the grouped family handover email.
- Shared back labels use Back to event tracker and review guidance uses Studio Hub.

## Practical limits

This checks application behaviour and recorded evidence. It does not certify
physical footage quality, old unlinked storage objects or unrecorded expenses.
No real messages, invoices, payments, media releases or storage changes were
performed during this audit.

## Concert compatibility review — 3 October 2026

Initial status: recommendations only. The owner approved these changes on
3 October 2026; implementation and verification are recorded below.
Evidence: current shared task bar, CompetitionTrackerBar, BookingTrackerBar,
concert task guide, booking task tabs, concert upload/release/email workspaces and
integrated product-plan owner decisions. This is a source/document comparison,
not another end-to-end verification run. The previous 1,240-test result applies
to the audited implementation, not to these proposed improvements.

### Shared improvements

| Proposal | Competition application | Concert application | Recommendation |
|---|---|---|---|
| Next action and visible blockers | Missing setup, programme confirmation, crew, unmatched media and follow-ups. | Booking/venue decisions, due communications, editing, quality checks, uploads, studio review/corrections and release. | Shared presentation with workflow-specific decisions. Account for due dates, permissions and parallel photo/video work; do not assume task-number order is a mandatory sequence. |
| Compact task bar | Automatic status, responsibility, optional deadlines and notes. | Same controls, plus legitimate manual editor/receipt decisions and selected email-not-required approvals. | Change shared styling together. Automatic status is read-only with a Why link; manual tasks retain a clearly labelled update action. Keep current phase colours. |
| Task navigation | Seven event task tabs already exist. | Booking tabs plus separate event task pages; no universal set of concert task tabs. | Shared phase/task navigation. Seven competition tasks can remain visible; concerts show tasks within the selected phase. Retain task numbers, URLs and booking scope. |
| Context and return | Organiser/event/day/section and tracker filters. | Studio/booking/review-email group/event, plus programme/file context. | Preserve filters and location. Explicitly label booking-wide and grouped actions with included event names; do not let changing event silently imply a different group. |
| Crew workspace | Schedule, assignments and acknowledgements. | Same scheduling/roster capability for concert events. | Shared tabs and save/publish/acknowledgement actions. Competition-only morning/afternoon cautions and first-shift checks stay conditional. |
| Photo workspace | Progress, gallery and customer preview; readiness drives availability. | Role uploads/progress, gallery and separate 4.1 release/announcements. | Shared layout and direct links. Show Uploaded/verified separately from Available to customers. Keep concert release and its selected-event scope intact. |
| Video workspace | Match routines, verify batches, complete a batch and manage HOLDs. | Upload final files, approve/order separate studio files, edit/check, email studio, corrections and release. | Shared file/status presentation and blocker links; workflow-specific controls. Competition batch completion must not be copied as an automatic concert release action. |
| Follow-up inbox | Existing 4.1 task combines media issues and administrative notes. | Follow-up metadata and existing alerts across many tasks; no equivalent numbered task. | Shared issue/follow-up view without adding or renumbering concert tasks. Resolve at source and link to exact work. Keep notification history/read state separate. |
| Finance | Informational event revenue and recorded expenses. | 4.2 Invoice & payment is an operational settlement task; event revenue exists separately. | Keep invoice preparation, sending and confirmed settlement. Link Event revenue from that page and use the same revenue layout; do not replace invoice completion with a sales summary. |

### Structural priorities and safeguards

1. Improve the existing shared task bar first: one compact event/task context,
   automatic versus manual status, visible blocker with a direct source link,
   consistent responsibility/deadline/follow-up controls and restrained buttons.
   Avoid repeating full headings and large navigation controls inside the sticky bar.
2. Add shared phase/task navigation and contextual primary actions. Concerts must
   retain booking tabs, editor-only permissions, group-aware emails and real preview/
   send actions. Expose financial reminders when relevant even though invoice &
   payment is numbered 4.2. Multiple branches may remain actionable simultaneously.
3. Reorganise shared crew/photo workspaces. Combine related views, not completion
   rules. Keep explicit Save all times, Publish roster, Confirm programme, Video
   titles ready, quality checks, studio file approvals, release and email sends.
4. Improve video-specific workspaces using the same visual conventions. Concert
   studio-file review (2.5) and delivery names/order (3.4) can share a Files area with
   linked subviews, but keep their separate meanings and audited actions. Preserve
   separately ordered studio files rather than requiring inclusion within one edit.
5. Add the common follow-up view and direct links to revenue. Reuse recorded issues
   and notes; do not introduce a second source of task completion or an expense
   checklist that falsely certifies financial closure.

### Release and communication boundaries

- Competition readiness and HOLDs continue controlling customer availability.
- Concert photo uploads do not imply photo release or sent announcements.
- Concert uploads do not imply editing/quality completion, successful 3.5 delivery,
  studio approval or final release. Review downloads remain disabled before release.
- The initial 3.5 message must be successfully sent; invoice warnings remain
  non-blocking. Grouped ready/unsent events and access-code rules remain intact.
- Updated corrections links and successful corrections delivery remain authoritative.
- Family handover remains one email after every event in the frozen 3.5 group is
  released. UI refreshes and follow-up changes must not duplicate sends.
- Dress rehearsals, photos-only/video-only bookings and disabled approval retain
  their existing Not required/service-specific behaviour.

Owner-approved next action: implement shared task-bar/navigation and workspaces
for both tracker types together. No task
renumbering, database redesign or change to release authority is recommended.

## Approved implementation — 3 October 2026

Implemented the shared task bar, phase/task navigation, overview next actions,
visible current progress and direct issue links. Crew has shared Schedule,
Assignments and Acknowledgements tabs. Programme exposes version context and a
primary Confirm programme action. Photos defaults to progress with linked gallery/
preview/video views; competition day/section context follows those links.

Competition video filters, collapsed completed batches/history, secondary HOLD
controls and audited admin completion reuse the existing delivery service. The
new completion endpoint blocks stale plans, foreign batches, missing verification
and unmatched routines. Concert upload readiness links its blockers to editing,
quality and studio-file review. Studio review (2.5) and delivery naming/order (3.4)
remain distinct with two-way links, as clarified by the owner.

Both types have an Issues & follow-ups inbox. Administrative reminder resolution
is audited and leaves media/readiness status untouched. Finance summaries expose
recorded profit and cost qualifications; concert invoice pages link to the actual
concert's revenue UUID, retaining invoice settlement. Source refresh changes the
tracker controls without replacing the workspace form.

No tasks were renumbered, schemas changed, real communications sent, customer
media released or historical records automatically repaired for verification.
The handbook describes the final controls and their limits.

Final verification: **1,249 Sail tests / 13,819 assertions passed**. Desktop and
phone checks passed for all seven competition and 18 concert task pages, crew tabs,
video batch states and both compact overviews. Scoped Pint, frontend build,
742 registered routes and diff checks passed. A read-only check resolved 119 task
details for the 17 recorded active competitions. Full details are recorded in the
active Event tracker milestone.

## Competition communications addendum — 3 October 2026

The owner added **4.3 Media-ready messages** after this process audit. It follows
an admin review/send decision after the event ends and all required customer media
is ready; it does not add a manual section release. The tracker now has eight
competition tasks. Guest first-section emails, visibility-based recommendation
badges, earlier-section cautions and private organiser QR/Top Pics handover are
recorded in the [release communications decision](../decisions/Competition-Release-Communications.md).
Final checks passed: 1,265 tests / 14,015 assertions, 750 registered routes,
scoped Pint, frontend build, diff checks and desktop/mobile browser checks. No real
emails were sent during QA. Promo artwork and real provider/S3 pilot checks remain
separate work.
