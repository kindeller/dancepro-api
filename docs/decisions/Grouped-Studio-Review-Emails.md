# Grouped studio review emails

Status: accepted (owner direction, 1 October 2026).

## Context

Task 3.5 must send one email for all ready, previously unnotified concert events
of a studio. Events can belong to different bookings and become ready at different
times. Each event keeps its own editing, correction, review and release state.

## Decision

Keep one `ConcertTrackerEmailDelivery` per actual email. Use its existing JSON
`workflow_context` to snapshot included event IDs, current batch UUIDs/IDs, review
revisions and booking fingerprints. Legacy deliveries without an event list remain
single-event receipts. Shared history queries associate grouped deliveries with
all included event tasks without duplicating email records or transmissions.

Serialize selection and queue creation using the studio database row lock. Sent,
queued and scheduled delivery associations exclude events from a new selection.
Freeze the selected list and exact message; reject stale previews and cancel a
queued message if any selected event is no longer current/ready. Do not append
newly ready events to already-reviewed wording. Complete and audit each included
3.5 task only after successful sending. Corrections emails remain event-specific.

## Consequences

No new schema or mail transport is required. Studio timelines contain one actual
message, while each event exposes that same message in its tracker history. Failed
and cancelled messages can be prepared again from current readiness. JSON receipt
queries may later need indexing or a dedicated association table if measured
production volumes warrant it; current per-studio lists are small.
