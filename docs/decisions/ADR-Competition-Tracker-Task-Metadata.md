# Competition tracker task metadata

Date: 2 October 2026
Status: Accepted

## Context

Competition task statuses already derive from event, programme, crew and media
records. The owner requested the existing concert task bar on each individual
competition task page, splitting tasks into pages/tabs where useful. Maintaining
another completion checklist would duplicate authoritative source state.

## Decision

Reuse the shared concert task bar and existing task/note/audit persistence. Store
administrative records with `scope_type = competition`, the scheduling event ID
and a catalogued competition task key. Existing concert scopes remain isolated;
the historical model/table name does not change. No migration is needed.

Read requests never create records. The competition update action permits only
optional due-date overrides, responsible staff/crew, follow-up state/date and notes.
Form Requests reject manual statuses and completion fields. Existing audited save
logic records changes and note authors. The source status always wins.

Load metadata in one batch for the overview and only the selected event for task
pages. Operational Open/Waiting follow-ups join existing media issues in 4.1 and
prevent false operational completion. Financial follow-ups stay informational.
Invalidate the short-lived competition attention cache when administrative fields
change. A cleared deadline restores the existing source deadline; media tasks do
not acquire invented delivery deadlines.

Crew and Follow-ups use dedicated, authorised task pages. Other tasks redirect
to their existing source workspaces, with the shared bar and same-event task tabs.
Video tasks without a valid confirmed competition plan show a prerequisite page.
Task/source access requires scheduling management permission. Return navigation
keeps competition filters and never applies a saved concert return position.

Completion dates use reliable source timestamps when available. A timestamp is
not generated just because a page was opened or the source is already complete.

## Consequences

The same controls and behaviour serve both tracker types without duplicating
photo/video workflows. Task ownership is distinct from roster assignment. Existing
concert completion, communications and approval rules are unchanged. Scope and
status restrictions are covered by feature tests; the shared concert bar is also
included in regression checks.
