# Crew acknowledgement change summaries

Decision date: 2 October 2026.

Crew need to know which material details to review before re-acknowledging a
shift. Store a nullable JSON map on the shift assignment, containing only
human-readable field labels and before/after display values. Actions capture
the prior material state and merge pending changes after mutation. Repeated
edits preserve the first old value and latest new value; reverted fields drop
out. Acknowledgement clears the map. This is a bounded pending review summary,
not permanent audit history or a substitute for notification records.

Existing event-wide acknowledgement reset behaviour is preserved. A reminder
without an individual field difference uses its event-wide reason. Legacy
changes have no invented before/after history. Photos/Videos handovers are
excluded. Assignment replacement clears the prior crew member's summary; roster
re-publication retains pending changes until acknowledgement.

Crew-facing views escape all display text and follow existing assignment access
controls. No new routes or general controller query/processing responsibilities
are introduced. The migration adds one nullable column; rolling it back removes
only pending review summaries and retains other scheduling data.
