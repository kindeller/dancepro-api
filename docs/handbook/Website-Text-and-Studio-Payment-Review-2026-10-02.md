# Website text and studio payment review

2 October 2026. Reviewed the 19 locally published website pages, 36 published Help articles, the website refresh/help source files, current customer and Studio Hub templates, and invoice/payment code. This is a copy and product review of the local rebuild, not verification of the live public site's current content or merchant configuration. The owner requested completion of these recommendations on 2 October 2026. The copy and payment-interface changes below are now implemented and applied locally; production deployment is separate.

## Completed changes

| Priority | Location / previous wording | Implemented wording or action |
|---|---|---|
| High | Published Help `guide-media-account-guide` and `guide-download-history` still say “My Purchases” and describe only Photos/Videos filters, although the refreshed source files say My Gallery. | Published the refreshed instructions: “My Media → My Gallery”, All/Photos/Videos at gallery level, studio/event or competition/routine albums, and the released concert stream/download action. Updating the JSON source alone has not updated these persisted published articles. |
| High | Published `/book`, “Photo release & video review”: “When the corrected version is ready, review it again…” | “If corrections are needed, send them through the review page. We’ll email the updated concert link when it’s ready for you to release.” This matches the agreed 3.6 email and avoids inviting another general review. |
| High | Same section describes an access code ready for the studio to send after each release. | “Once every concert in your review email is released, we’ll send you a message to forward to your dancers and families. It includes access codes, account instructions and streaming and download deadlines.” Codes are also documented in Studio Hub event actions. |
| High | Published `/book`, supplied-file instructions: clips “help us prepare… the finished concert.” | “Upload each opening video or slideshow to its event. These are supplied as separate videos in the concert’s file order. Tell us its intended position—for example, after item 18—if it should appear within the programme.” Avoid implying files must be edited into another video. |
| High | Published `/privacy` mentions failed access attempts only generally. | Added: “For media-access support, authorised staff can see unsuccessful media codes entered by signed-in customers, together with the account, date and error. These records are encrypted and retained for 90 days. Account passwords and login verification codes are not included.” Published locally at the owner’s request; describes the implemented encrypted 90-day support records. |
| Medium | Home: “Add your dance studio or competition in My Media.” | “Add your studio in My Profile, then use My Media → My Events to add a competition or released concert video.” Distinguish studio membership, gallery codes and video access codes. |
| Medium | Home/body and service pages use broad “account”, “purchases” or “media” without naming destinations. | Now uses **My Events** for galleries added to the account; **My Gallery** for purchased/authorised media; **My Orders** for receipts and order status; **My Messages** for notifications/support. “Purchases” remains appropriate as an ordinary noun. |
| Medium | Concert access/download help says to enter the supplied code, with no case guidance. | Added guidance that current media codes ignore case, with year/studio checks and separate account-password/login-code rules. |
| Medium | Download guides describe readiness generally and video downloads in detail. | Added “For larger photo orders, choose Prepare photo ZIP. You can leave the page; we’ll add a notification when it’s ready, and email you if media emails are enabled.” Describe ZIP parts separately from concert videos, which remain separate files. |
| Medium | Several pages use “expiry” without making streaming/download windows distinct. | General guidance now says “Check the streaming and download deadlines shown for this concert.” Display actual dates on each event and in its family handover message; avoid copying a single duration into every page. |
| Medium | Family help covers both My Family membership and concert guest invitations. | Added two clearly named explanations: “My Family: linked accounts and permissions” and “Share this concert with relatives: limited invitations.” Do not imply the same permissions or deadlines apply to both. |
| Medium | Gallery text refers to watermarked previews and purchased resolution. | “Gallery previews may contain a watermark. Your purchased full-resolution photos do not.” Album-cover branding can remain. Explain that downloading a preview is not the purchased-file download. |
| Low | Service, booking and help pages repeat long technical delivery descriptions. | Simplified the concert service-page access overview and linked Help for download instructions. Download pages retain adjacent Help links; preparation actions remain in Studio Hub. |
| Medium | Published About content contains “Photographer — placeholder bio”, “Videographer — placeholder bio” and “Team leader — placeholder bio”. | Hidden sample cards were replaced by fourteen supplied crew cards, with unknown text blank and explicit linking to real profiles when added. |
| Low | `/pose` and `/shootme` currently share the same description, section names and session copy. | Pose now describes personal dance portraits; Shoot Me describes short mini shoots on selected dates. Introductions, headings and session guidance distinguish them. |
| Low | Portfolio, posing, personalised shoots, studio portraits and promotional services use several labels for contacting/bookings. | Standardised enquiry links to “Enquire about this service” and concert booking to “Book through Studio Hub”, with service-specific descriptions. |

The About/team copy, service distinctions and current explicit pending-payment/download-request explanations are useful. Keep them. Pricing and consumer/privacy policy wording should be reviewed separately from ordinary navigation copy; this review does not propose changing prices, licences or legal rights.

## Bank transfer: starting point

Before this review, the shared studio invoice details showed **Direct transfer (preferred)**, BSB/account fields with working Copy buttons, invoice number as the reference, and the explanation that payment appears after it is received and recorded. These details are also used in the Studio Hub invoice page. Card payment is a separate section below the invoice. The ledger can record and reverse confirmed bank payments; there is no automatic bank-feed reconciliation in the inspected payment path.

## Bank transfer: implemented layout

1. Added two clear choices directly below **Balance due**: **Bank transfer (preferred)** and **Card**. Bank transfer opens expanded, preserving the invoice and PDF below/alongside.
2. Repeated the exact **amount due**, **account name**, **BSB**, **account number** and **payment reference** in that panel. Added Copy buttons for amount, account name and reference alongside BSB/account. The payee account name is explicit.
3. Uses “Pay by bank transfer” consistently in the page, invoice PDF and email. “Direct transfer” is less familiar wording.
4. Shows “Waiting for payment to be received and recorded” after a customer reports transferring. A self-reported transfer must not mark the invoice paid or unlock payment-gated release. Do not encourage a second payment while a card attempt is pending.
5. The payment reference is short and exact: the invoice number used by the existing reconciliation/recording workflow. The payment instructions retain a link to that invoice.
6. If the business has a configured PayID, it could be added as another copyable field. Do not invent a PayID or QR payment destination. Automatic bank reconciliation is a separate integration, not a presentation change.

The default bank-transfer panel and all five Copy controls are implemented. The owner confirmed **DancePro Photo & Video** as the account holder name. The legacy `bank_name` setting is explicitly labelled Bank account name in the admin editor; it stores the payee name, not the bank institution. This value was corrected locally on the setting and unpaid invoices using the same configured BSB/account, with an invoice audit event. BSB/account numbers, invoice amounts and ledger entries were preserved. No payment provider was activated.

## Completion and verification

- Refreshed persisted Help as well as source content; My Gallery instructions
  include All/Photos/Videos only at gallery level, event/routine albums and concert
  stream/download actions. All targeted local copy fields matched the update.
- Updated concert review/correction/release handover and separate studio-file
  ordering instructions. Actual concert deadlines remain event-specific.
- Home distinguishes My Profile studio membership, My Events galleries, My Gallery
  media, My Orders receipts and My Messages notifications/support.
- Help covers ZIP-ready notices, case-insensitive current media codes, purchased
  original watermarks, distinct linked-family accounts and concert guest invites.
- Added the factual failed-code privacy disclosure. Prices, media licences,
  consumer rights and onboarding consent versions were not changed.
- About sample biographies were already replaced by the supplied crew cards.
  Pose describes personal portrait sessions; Shoot Me describes mini sessions.
  Enquiry service links use Enquire about this service, while concert booking uses
  Book through Studio Hub. Long browser instructions are linked through Help.
- Recaptured navigation, Add media and My Gallery filter Help images from current
  Blade views with fictional data; captions and dimensions were updated.
- Unpaid invoices show bank transfer expanded and Card collapsed directly beneath
  Balance due. Copy amount/account name/BSB/account/reference are available. Card
  setup is deferred until opened. Pending card payments hide transfer/payment
  choices; reported transfers hide card payment and show the waiting state.
- A transfer report creates an invoice audit event, never a received-payment
  ledger entry. Confirmation remains administrator-recorded; partial confirmations
  keep the report pending until the reported amount is received. Reporting the
  same transfer again is idempotent. An authorised studio user can withdraw an
  incomplete transfer report; it does not reverse a recorded payment.
- PDF and future invoice email instructions use Pay by bank transfer, exact
  amount/account/reference and the invoice link. Test invoices warn against real
  transfers; pending payments do not encourage another payment. Existing sent
  emails are historical records and are not rewritten or resent.
- PayID was conditional on a configured destination. None was supplied, so no
  PayID or payment QR destination was invented. The existing PDF QR opens the
  authenticated invoice; it does not initiate a bank transfer. Automated bank
  reconciliation remains a separate integration.

Verification: **66 focused website/invoice tests passed**. Chromium confirmed
all five Copy controls, default/exclusive choices, deferred card setup and no
page overflow at 1440px and 390px. The application-generated sample invoice PDF
was rendered and visually inspected as one clean A4 page. All **733 routes**
registered. Scoped Pint and `git diff --check` passed. **1,187 full Laravel tests / 13,027 assertions passed**.
Final booking-label follow-up: all 29 targeted page fields matched; **36 website tests / 532 assertions passed** after the last copy change.
No real payment, customer email, commit, push or production deployment was made.
