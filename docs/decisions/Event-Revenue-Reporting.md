# Event revenue reporting

Decision date: 2 October 2026.

## Direction

Event revenue supports Competition and Concert views. The owner confirmed that
Actual includes customer media sales and confirmed studio invoice payments;
figures and the default $2,000/day target include GST. Historical competition
figures can use fractional days and manually entered wages/routine counts.

## Financial definitions

- Events use existing media identities: SchedulingEvent UUID for competitions,
  Concert UUID for concerts, including legacy concerts. Native concerts resolve
  their linked scheduling event for programme, roster and crew costs.
- Customer revenue uses `OrderFinancials` item cash after discounts/account
  credit. Completed item refunds reduce Actual. Complimentary grants are not
  revenue. Orders from multiple events are allocated item by item.
- Photo and video cash are separate. Packages without an explicit component
  price allocation remain in Mixed/other; the report does not invent a split.
  Refunds remain a separate visible column, deducted once from Actual.
- Confirmed studio payments include part payments. Submitted, processing,
  unknown, failed and reversed payments are excluded. Outstanding invoice
  shares remain visible separately and never increase Actual.
- A booking invoice is allocated evenly across its recipient events, including
  cent remainders exactly once, before report date/type filtering. Video-only
  invoices exclude dress rehearsals. An event without a Concert record retains
  an unallocated share rather than shifting that money to other concerts.
  This is a reporting allocation estimate, not a change to the invoice ledger.
  Existing cancelled recipients are retained for historical allocation.
- Archived/soft-deleted concerts remain in the financial catalogue and invoice
  allocations, retaining their receipts and shares without restoring public access.
- Invoices without linked events and unmatched customer cash/refund allocations
  are disclosed as unallocated, not silently attributed to an arbitrary event.
- Event date filters select events; each row contains lifetime recorded receipts
  for that event. Customer/order search does not narrow a whole-event profit
  calculation. Sales Overview instead uses order payment dates, with Today,
  This week (Monday start), This month and This year calendar columns.

## Costs and profit

Default event days come from distinct roster dates, then the concert date range,
then one day. Confirmed programme item counts provide routines where available.
Explicit overrides support historical and partial-day events.

Frozen crew invoice lines take precedence over recalculated pay rates. Remaining
published assignments use the established payment preview calculator and are
labelled estimates/incomplete where applicable. An entered historical wage total
can override that automatic total. Allowances already in wages should not be
entered again as an expense.

Accommodation, travel, equipment and other expense entries store GST-inclusive
integer cents. Settings and expense additions/voids record an actor and change
snapshot; voids retain original entries. No customer or studio financial ledger
is modified by these reporting inputs.

Profit is Actual minus recorded crew wages and expenses. It is labelled an
estimate and incomplete costs do not receive a green profit status. It does not
claim to include unrecorded overhead, merchant fees, superannuation or tax
adjustments. Target variance remains independent of cost completeness.

## Interface and verification

The Sales dashboard includes Event revenue and an event settings/cost screen,
plus a CSV export. Staff permissions and private/no-store responses match the
existing reporting authorization. Exported event/studio text is protected against
spreadsheet formula interpretation.

Tests cover mixed event orders, refunds, fractional days, grouped invoice cent
allocation, pending/reversed payments, cost edits/void scope, frozen crew costs,
calendar columns, report rendering, customer denial and CSV delivery.

## Limits and next work

No historical spreadsheet data is imported. Merchant configuration, production
ledger completeness and bank reconciliation remain separate work. Shared invoice
allocation is inferred from the invoice type and current booking recipients;
explicit immutable event-level invoice allocation can replace this estimate if
unequal pricing or later booking revisions require it.
