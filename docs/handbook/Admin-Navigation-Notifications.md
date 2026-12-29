# Admin navigation notifications

Red badges identify work needing attention. Counts appear at the actionable
queue and roll up to its parent menu, including on the main menu before its section is opened.
Zero counts are hidden. Counts refresh on the next page load; there is no
background polling.

| Queue | What counts | Where the badge appears |
| --- | --- | --- |
| Studio messages | Incoming studio messages not yet read by staff | Studio messages |
| Customer support | Requests with Pending status | Pending tab, Customer support, Customer management |
| Customer follow-ups | Incomplete notes with a follow-up time at or before now | Due now tab, Customer follow-ups, Customer management |
| Pending events | Uncancelled, unscheduled booking items awaiting approval, belonging to a Pending or Approved booking | Pending events tab, Event management, Hub management |
| Exceptions | Exceptions marked as requiring action | Exceptions, Hub management |
| My Hub | The signed-in crew member's existing red shift actions: availability responses, assignment acknowledgements and cover requests | My Hub |

Customer management adds support and follow-up counts. Hub management adds pending events
and action exceptions. Each leaf queue contributes once; an intermediate menu
total is not added again. These counts measure outstanding actions, not unique
customers or studios. Studio messages counts messages rather than conversations.

Pending events includes all years, matching its queue. The Concert tracker badge
remains separate and follows its selected year (current year elsewhere in admin).
My Hub does not include its yellow timesheet/payment or blue chat indicators.

The shared `AdminNavigationIndicators` service calculates the menu and tab values
once per request and respects admin/scheduling access. Pending events shares its
query scope with the queue and tracker; due follow-ups shares the queue query.
Reading messages, resolving support, completing notes or approving/cancelling
events removes the applicable badges after navigation or refresh.

Potential future additions are payment issues, overdue studio invoices and crew
payments awaiting action. Any crew-payment roll-up must avoid counting the same
overdue invoice again when it already appears in Exceptions.

## Admin menu navigation

The five main sections are Hub management, Media management, Website management,
Sales management and Customer management. Opening one slides its links into the
same sidebar, with a section heading and **Back to main menu** at the top. Sales
dashboard is first in Sales management, followed by Orders & refunds and Studio
invoices. Account security and Sign out remain separate utilities.

The selected section is retained while moving between its pages in the same
browser tab. Back returns focus to its main-menu button; Escape returns to the
main menu first and closes the mobile menu on the next press. Offscreen panels
are excluded from keyboard and assistive-technology navigation. Reduced-motion
preferences remove the slide animation. Without JavaScript, native expandable
menus still provide access to the same permission-filtered links and badges.

The mobile header stays compact, with its menu beneath it; desktop navigation
stays in the sidebar. No route, permission or notification-count policy changed.

Section headings use larger cyan text and a divider. Submenu links use normal
case, with a cyan edge marker on the current page. Back is a smaller outlined
button separated from the heading; main categories also use normal case. These
styles distinguish orientation, destinations and returning to the main menu.

## Menu and page title audit — 2 October 2026

Admin labels use sentence case. Proper names (DancePro, My Hub, My Media and
Top Pics), acronyms (TV, QR and FAQ) and user-entered names retain their spelling.
Sidebar landing-page labels, page headings and browser titles were reviewed
together. Detail/edit pages retain their useful entity names and qualifiers.

| Destination | Matching menu and page label |
| --- | --- |
| Crew list | Crew management |
| Booking event list | Event management |
| Website page editor overview | Website pages |
| Public website event selection | Website events |
| Message inbox | Messages |

Website management is the section label, rather than the Pages page heading.
Website tabs use Website pages/Website events too. Quick-access buttons show
Event availability and Concert tracker in full, matching their titles/tooltips;
they wrap cleanly on small screens. TV slideshows uses sentence case while
retaining TV, and Sign out/Account security no longer use forced capitals.
The Add help article form also uses Add in its browser title, rather than Edit.

A regression check compares navigation text, H1 and browser title for the five
corrected landing destinations. Existing detail-page title differences are
intentional where they identify the current studio, customer, file or action.

Quick-access icons use equal-width slots (equal responsive columns on mobile).
Notification badges sit inside each icon frame and attach to its upper-left
corner; a long label no longer changes the badge position or icon spacing.
