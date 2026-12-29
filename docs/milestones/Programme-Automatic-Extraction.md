# Programme automatic extraction

## 2 October 2026: shared improvisation albums

- Owner clarification: competition improvisation sections do not need competitor
  rows. Extraction creates one item numbered `1`, titled `Improvisation`, within
  each section, and ignores any printed entrant list until the next section.
  Section numbers, days and normal competitor lists remain unchanged.
- The uploader prepares `01 Improvisation` beneath the numbered section folder,
  following the owner's subsequent leading-zero clarification. Stable item
  identities, folder discovery and video filename matching continue using item
  number 1; all single-digit competition folders use the existing two-digit padding.
  Leading-zero follow-up verified: all 112 native tests and 1,231 Sail tests
  (13,529 assertions) passed; the local release uploader was rebuilt and signed.
  No programme reapproval is needed solely for this folder-formatting change.
- EDC426 sample: all 20 improvisation sections have exactly one shared item;
  the event retains 189 sections across three days. Synthetic embedded-text and
  OCR-coordinate coverage includes empty sections, printed entrant lists,
  continuation pages, multiple improvisation styles and the next ordinary section.
- Verification: 15 Python layout tests and 12 Sail ProgrammeExtraction feature
  tests (62 assertions) passed. All 12 native CompetitionFolders tests passed,
  including actual folder creation/discovery and `EDC926_07_01.mp4` matching.
  Full Sail suite passed: 1,231 tests / 13,529 assertions. Full native suite
  passed: 112 tests; release app rebuilt and locally signed. `git diff --check`
  passed. No routes or PHP formatting changed. EDC426's 628 ordinary competitor
  entries are unchanged (section/item numbers, titles and source pages compared).
- Existing saved/approved programmes and capture folders are not rewritten.
  Re-read the PDF and review extracted suggestions before approving a corrected
  revision. For manual entry, add the single `1 Improvisation` row beneath the
  improvisation section. Next: representative layout benchmarks and replacement
  reconciliation remain separately scoped.

## 2 October 2026: competitor/section classification

- Reproduced the owner's EDC426 report against the supplied PDF. The numbered
  category heuristic matched `Over` within `Clover` and `Age` within `Savage`,
  creating false sections and dropping their anchor competitors. Category words
  now require word boundaries; explicit Item/Section headings remain supported.
- Section/competitor tables now use the printed column boundary for section
  numbers and continuing competitor rows, instead of a fixed page percentage.
  Narrow tables cannot turn unnumbered award recipients into numbered sections.
- EDC426 now produces 189 sections and 699 competitors over three programme days,
  compared with 207 sections and 672 competitors before the fix. No duplicate
  section numbers remain. Blank/no-entry pages 28 and 32 still prompt review;
  no missing section numbers or competitors are invented.
- Final parser output is unchanged for the saved EDC626, EDC926, SNS626 and BUN625
  samples (kind, printed number, title and source page compared). BUN625 remains
  unsupported by the current layout parser and produces no entries; this check
  does not claim it is readable.
- Verification: 14 synthetic Python layout tests passed, including embedded-text
  and OCR-coordinate name regressions, multi-column competitors and a narrow
  section table. All 12 ProgrammeExtraction feature tests passed (62 assertions).
  Full `./vendor/bin/sail artisan test` passed: 1,231 tests / 13,529 assertions.
  `git diff --check` passed; no PHP formatting or routes changed.
- Existing drafts and approved identities are not rewritten. Use **Read PDF
  again** and **View extracted suggestions** to correct saved running orders;
  approval remains explicit. Next: continue representative layout benchmarks
  and the separately scoped replacement reconciliation workflow.

## Implemented workflow

- Event programme page begins with PDF upload or reading the existing attachment.
  Manual entry remains an alternative; uploading no longer needs a separate Start.
- A protected progress area polls extraction status. The dedicated queue worker
  reads text with positions, and uses local OCR for scanned pages.
- An unchanged empty draft receives proposed rows automatically. Names, numbers,
  classes and source-page references are editable beside the PDF.
  This includes authorised Studio Hub uploads, not only staff uploads. Studio
  uploaders do not gain permission to edit or approve the staff running order.
- Draft edits autosave after a short pause. Approve programme saves pending edits
  and creates the existing immutable confirmation; extraction never approves.
- Failed/empty extraction leaves the PDF available and manual editing usable.
- Replacement PDFs and concurrent edits preserve the existing running order;
  extraction results appear as suggestions for comparison. Automatic reconciliation
  and a richer replacement review UI remain pending.

See [ADR-0012](../decisions/ADR-0012-Local-Programme-Extraction.md).

## September 29 extraction repair verification

The full Sail suite passed: 1,075 tests, 11,396 assertions. This includes 12
synthetic Python layout cases and the studio-upload regression proving that
extraction fills the draft, staff can save corrections, customers cannot use
staff editing endpoints, and extraction does not approve the programme.
Pint and `git diff --check` passed. Desktop (1500 px) and mobile (390 px)
browser checks loaded both repaired booking workspaces, verified all rows,
edited a title and checked autosave feedback with intercepted saves. Local
draft repairs used the normal extraction job with source/version/empty-draft
guards; neither repair approved a programme or replaced manual edits.

## Sample benchmark

All source files remain outside version control. These are observed parser outputs,
not a complete line-by-line accuracy audit:

- S24: 33 numbered items, two acts; inspected title/class pairing and wrapped titles.
- DPA J: 35 numbered items plus interval after OCR/background normalization.
  Printed weekly class times stay as class details, including wrapped schedules.
  Oversized footer dates are excluded before row grouping so the final routine
  and finale remain separate. Constrained OCR time repairs handle `12pm-tpm`
  and `10-1lam`; other OCR spelling still needs review. All 36 entries were
  checked against the rendered source during the September 29 Energy repair.
- SDA: 32 paired unnumbered title/class entries plus interval and presentations.
- EDC June: category/entrant columns extracted; the conflicting 6.30am/pm session
  times are flagged without changing scheduling records.
- EDC September and BUN: category headings recognised using text and indentation;
  day dates use the event year when the PDF omits it, with an explicit review note.
- SNS: sections continue across page boundaries; award categories with no section
  number are excluded and reported, rather than assigned invented section numbers.
- HYPE: 39 items on page 3 (20 in Act 1, 19 in Act 2), read down each
  side-by-side act. Wrapped class lists stay attached to their routine; the
  numeric song title `5,6,7,8` stays a title. Covers, sponsors and cast lists
  on pages 1, 2 and 4 are excluded. All 39 title/class pairs were checked
  against the rendered source during the September 29 repair.
- Narrative ballet, other multi-panel concert layouts and full coverage of every supplied
  programme are not yet established. Warnings require checking source pages.

## Verification

Final Sail verification: 460 PHP tests passed (3,870 assertions), including the
five Python layout cases invoked by the feature suite. `sail artisan route:list`,
formatting, `sail npm run build` and `git diff --check` passed. Migration up/down/up
succeeded before local sample records were created. The local Supervisor worker
was verified running on the dedicated queue.

Browser verification is pending: automatic approval review denied the browser
connector access to localhost because it exposes authenticated local state. User
permission was requested. The earlier manual-editor browser check does not count
as verification of this new upload/progress/autosave flow.

A clearly labelled local Studio 24 sample event is available at
`/admin/scheduling-events/77dc78a2-9e97-494f-a334-9fbba0020761/programme`.
Its PDF is attached; use Read attached programme to exercise the full workflow.
It has not been automatically approved. Temporary benchmark copies and extracted
performer data were removed from the workspace.
Synthetic fixtures test column ordering, duos, gaps, section continuation, excluded
awards, unnumbered lists, dates and conflicting session times. PHP workflow tests
cover authorization, upload-to-extraction, no automatic approval, concurrent edits,
cancelled events, failure retention and a real synthetic PDF through Poppler.

## Runtime

`docker/programmes` includes the local tools and Supervisor worker. Rebuild with
`sail build laravel.test` and `sail up -d` on a new checkout/container. For a managed
production worker use `sail artisan queue:work programmes --queue=programmes
--timeout=180 --tries=1` in the appropriate service/container configuration.
No deployment was performed. Do not run a second worker against the same queue
without respecting the connection's 210-second reservation.

## Next

Verify the browser flow when localhost access is permitted; benchmark the remaining
layouts, improve omitted/unmatched rows and build explicit replacement reconciliation.
Do not claim full PDF understanding or skip human approval.

## Concert editor simplification

Owner feedback: concerts use one compact running-order list. Item number, title,
move and remove controls share a line; class/type/source-page fields stay under
More. Repeated item/field captions and act/group controls are removed. Legacy
draft groups are flattened in displayed order when saving or approving, retaining
item UUIDs and printed numbering restarts. Earlier confirmed snapshots remain intact.
Competition day/section structure remains available, with compact item rows.

Compact-editor verification: Sail build, view formatting and all 460 PHP tests
(3,870 assertions) passed. Browser visual verification remains unperformed under
the earlier localhost connector restriction. The owner confirmed the preceding
automatic extraction workflow works before requesting this layout refinement.

## Continuous concert folder numbering

Concert rows now display automatic folder numbers with two digits minimum (01 to
99, then 100). Move/add/remove/type changes immediately update the displayed
sequence. Printed numbers remain editable under More. Breaks do not consume a
folder number. Approval calculates the authoritative `folder_number` on the server;
old confirmed snapshots are never rewritten. Reapproval upgrades a legacy concert
by creating a new revision. Competition numbers retain their existing behaviour.

Numbering verification: all 463 Sail tests passed (3,904 assertions), including
reorder/add/remove, skipped breaks, repeated printed numbers, legacy group order,
99-to-100 formatting and immutable historical snapshots. Vite build, changed-file
Pint checks and `git diff --check` passed. No routes or migrations changed.

## Folder punctuation cleanup

Owner corrected the initial preference: clean folder names only. Editor/display
and video title-card titles must keep their punctuation. A separate derived
`folder_title` replaces slashes with spaces, removes other punctuation/symbols,
collapses spaces and preserves accented letters and numbers. More shows a preview.
Approval stores the cleaned title alongside the folder sequence; old snapshots
are unchanged. Blank cleaned titles require correction before approval.

Folder-title verification: all 474 Sail tests passed (3,941 assertions). Coverage
includes punctuation/slashes, whitespace, accents, raw title preservation in drafts
and snapshots, competition compatibility, blank cleaned titles and reapproval of
older numbered snapshots. Build, Pint and `git diff --check` passed. Browser visual
verification remains subject to the previously documented connector restriction.

## Reader reliability and scanned columns — 27 September 2026

A local runtime audit found no dedicated programme worker in the running container,
leaving two reads queued. The configured programme image was rebuilt and activated;
Poppler, Tesseract and the Supervisor worker were verified after recreation. Compose
now mounts the repository Supervisor configuration so the worker configuration stays
in sync. Other environments must rebuild this image and run the dedicated worker too.

The reader reports page-by-page text/OCR progress. Polling queries only the current
source extraction instead of loading the full editor and all revisions, and retries
transient connection failures automatically. Queued jobs distinguish waiting from
reading; a processing record with no update for four minutes is recoverable as failed
(the job timeout is three minutes). An atomic claim prevents duplicate job execution.
Original PDFs, concurrent edits, retained suggestions and explicit approval remain protected.

Scanned concert rows now use vertical overlap as well as top coordinates, supporting
mixed title/class font sizes and oversized PDF pages. Repeated dance-class columns
can identify an unnumbered list when a decorative Act label is unreadable. Isolated
credit lines are excluded, and class prefixes prevent wide title spacing from splitting
a title into the class column. Inferred layouts and OCR still carry review warnings.

Observed local comparison across five retained PDF sources (not a general benchmark):
three text PDFs retained 32, 33 and 29 entries in 0.05–0.06 seconds. Two uploads of the
same two-page scan previously returned zero entries; both now return 38 in about
1.7 seconds. The scan's 36 title/class pairs, interval and finale were compared against
both rendered pages. OCR still leaves a stray symbol beside one title, so spelling and
punctuation need human review. The two stuck live drafts recovered with 38 and 32
entries; neither was approved. No external AI provider or network OCR was introduced.

Browser polling was exercised through a failed response and verified to resume with
page progress. Synthetic fixtures cover mixed font sizes, heading-free pairs, credits
and title/class spacing in addition to the existing competition and concert layouts.

Verification: the final full Sail suite passed 856 tests / 8,262 assertions, including
nine synthetic Python layout cases and real PDF extraction with progress reporting.
Scoped Sail Pint, Vite build and whitespace checks passed. Browser checks verified
progress recovery after a failed request and the tracker audit display. No routes or
migrations changed; no live emails were sent and no programme was approved.


## Optional competition dates — 5 October 2026

Standalone weekday and Day 1 / Day 2 headings now create separate programme days
without dates. Supported printed dates remain normalised; no unreadable date is
invented. Sections without readable day headings propose Day 1 with a grouping
review warning. Confirmation accepts undated days. See the Programme Preparation
specification and Mac Uploader milestone for upload permission/readiness details.
Synthetic layout checks are included in the full passing Sail suite: **1,274 tests /
14,072 assertions**. Real programmes still require review of proposed grouping.
