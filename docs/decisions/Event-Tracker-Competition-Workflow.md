# Event tracker and competition workflow

Date: 2 October 2026
Status: Implemented and verified locally

## Decision

Rename the operational entry point to Event tracker and add Concert/Competition.
Keep the existing concert task keys, records, permissions, communications, approval
and publication rules. `/admin/event-tracker` is canonical; the old overview URL
redirects with validated filters. Existing internal concert route names and task
URLs remain compatible. Concert return context is independent of competition
filters so switching types does not alter concert task navigation.

The competition view derives seven outcomes from authoritative source records:
Event details, Programme, Crew ready, Photos, Videos, Follow-ups and Finance.
Reading the tracker never creates manual tasks, uploads, exceptions, waivers,
publications, messages or financial records. No new competition checkbox catalogue
or second media store is introduced. Every status links to its task workspace, retaining the existing authoritative source.

Programme confirmation is current only when the latest confirmed version matches
the draft. Photo sections use CompetitionSectionReadiness with the gallery's actual
upload plan, preserving P1/P2 requirements, verified bytes, explicit completion,
waivers, additions and programme reconciliation. Role identity remains event+role,
not the currently assigned person's identity. Video status uses database references
to completed batches or linked existing Competition Media, never a storage scan.
HOLDs remain routine-wide; there is no separate normal manual video release.

Photos-only/video-only exclusions use configured roles and recorded media. An
unconfigured event is not treated as needing neither service. Ordinary transfers
in progress are not red exceptions. Follow-ups highlight HOLDs, unmatched/failed
files, batches ready for explicit completion and stale programme plans. Historic
unlinked storage objects cannot be inferred from database records; link/reconcile
those in the existing Competition Media workspace.

Event/date/crew preparation targets use the first scheduled day, without borrowing
concert email/upload deadlines. No new media-delivery deadline is invented.
Finance uses the existing GST-inclusive report and retains photo/video/mixed cash,
refunds and recorded cost distinctions. It is informational and excluded from
operational completion/attention totals: recorded costs do not prove every external
expense or payment is complete. Green event names mean Operational work complete,
not financial closure, and automatically reopen when operational sources change.

## Consequences

Competition tasks reuse the concert task bar, with task tabs and the last validated
competition context. Crew and Follow-ups have dedicated pages; other tasks retain
their existing workspaces. Administrative metadata uses the isolated competition
scope described in [Task metadata ADR](ADR-Competition-Tracker-Task-Metadata.md).
Statuses remain source-driven; open operational follow-ups feed into 4.1. Date/Organiser views, phase filters, year selection, Needs
attention, sticky cells,
full screen and heading explanations reuse the concert format. Days & sections
expands source-derived photo readiness. Menu/page/quick-access/back labels use
Event tracker in sentence case. The shared navigation badge includes both types;
its short-lived count cache does not cache the tracker table itself.

External organiser arrangements, physical equipment preparation, unrecorded
customer enquiries and external expenses still need their existing operational
work. They are not automatically certified by the tracker. Existing concert email
controls remain on the Concert view; this change does not send messages or extend
concert communication automation to competitions.

No schema migration or storage mutation is required. Existing legacy galleries,
access checks, price lists, order entitlements and download tracking are unchanged.
