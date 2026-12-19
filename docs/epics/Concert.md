# Concert Epic

## Purpose

Provide a secure customer experience for discovering studios, accessing released
concerts, playing concert media and downloading protected originals.

## Current Status

The customer discovery, access and playback foundation is implemented. Staff
studio and concert creation, editing, approval, release, availability and
access-password management are available in the web admin. The ordered playlist
automatically advances to the next video and has been manually validated on
desktop and mobile across multiple browsers without closing the active player.

The admin pages and public playlist keep shows in collection order. Within each
show the default is **Alphabetical** by title (or original filename when
untitled), ignoring case and comparing numbers naturally so Dance 2 precedes
Dance 10. Asset sort order and ID break ties.

In **Edit Concert → Collections and videos**, select **Manual** for a collection,
drag videos or use the up/down buttons, then choose **Save order** before
editing another collection. The current list is the starting order. To return
to automatic ordering, select **Alphabetical** and save.

The admin form stores the mode in collection metadata (`asset_order`). Manual
positions use `sort_order` starting at 1. New uploads with position 0 follow
ranked videos in creation order. Hidden and unfinished items keep their place
without becoming publicly visible. If membership changes before saving, reload
the page and reorder the updated list.

Local demonstration media is intentionally temporary. Production media delivery
still needs to move from Laravel-proxied responses to authorised, short-lived
S3 or CloudFront delivery. Staff media management and the documented Flutter
desktop ingest API are the next work required to make the existing Concert
experience ready for use.

## Scope

- Public studio browsing, limited to studios with an available concert.
- Published-concert browsing with approval and availability controls.
- Studio and concert cards are clickable across their full area, with keyboard
  navigation and visible focus indicators.
- Password and student-name access with session unlocks and attempt logging.
- Managed video playlist, next-item playback and protected original downloads.
- Optional program and external-gallery links with explicit empty states.
- Read-only public studio and concert API discovery.
- Local demonstration content for workflow testing.
- Staff studio list, creation and editing.
- Staff concert list, creation and editing.
- Staff approval, publication, availability and password controls.
- New concerts default to an availability end of 31 December in the year after
  creation at 23:59 in the application timezone (UTC). Staff can override this
  date; existing concerts are unchanged. Leaving the date blank on creation
  applies the default, while clearing it on edit removes the expiry.
- The concert player displays the saved expiry date with a download reminder
  and archive access fee notice. Concerts without an expiry omit this notice.
  Expired concerts are excluded from public discovery and direct concert/media
  access returns 404, including for previously unlocked sessions. This notice
  does not implement archive billing or automatic archive access.

## Production-Readiness Priorities

Work through these areas before beginning another major product capability:

1. Provision and validate the documented S3 and CloudFront infrastructure for
   the implemented HLS signed-cookie playback flow, then move remaining
   progressive video traffic behind the production delivery boundary.
2. Route protected concert originals through the generic Downloads bounded
   context for consistent tracking, expiry, revocation and signing.
3. Add web staff media collection and asset management for review, publication,
   display names, ordering, visibility and safe archive or replacement.
4. Add the limited Flutter desktop media API for staff discovery, direct
   presigned upload, resumable multipart MP4 upload, legacy MP4 import,
   verification and assignment. The client must not contain AWS credentials.
5. Add program and studio/concert cover-image upload and replacement workflows.
6. Polish playback thumbnails, loading, unavailable-media and end-of-playlist
   states while retaining the validated next-video and fullscreen behavior.
7. Add the staff authorization and customer-access administration needed to
   operate the implemented Concert workflow safely.
8. Complete production configuration, security review, automated coverage and
   deployment smoke tests for the full Concert journey.

## Links to Related Documentation

- [Architecture](../handbook/Architecture.md)
- [Security](../handbook/Security.md)
- [Functional specification](../specifications/DancePro-V2-Functional-Specification.md)
- [Concert/media database specification](../specifications/DancePro-V2-Concerts-Media-Database-Migration-Spec.md)
- [Milestone 03 - Concert Production Readiness](../milestones/Milestone-03-Concert-Production-Readiness.md)
- [AWS](../handbook/AWS.md)
- [Flutter Desktop Media Ingest API](../specifications/Flutter-Desktop-Media-Ingest-API.md)
- [ADR-0003 - Desktop Media Ingest and Assignment](../decisions/ADR-0003-Desktop-Media-Ingest-and-Assignment.md)

## Notes / Future Work

- Desktop ingest now preserves existing competition-token access while requiring
  explicit media abilities, reconciles multipart completion, validates bounded
  HLS VOD packages, restricts upload destinations and isolates legacy prefixes.
  See [ADR-0004](../decisions/ADR-0004-Media-Ingest-Compatibility-and-Verification.md).

- Customer accounts, ordering and payments remain future work and are not
  required to complete the current Concert production-readiness milestone.
- Automatic server-side transcoding, archive restoration and deeper streaming
  optimisation remain future enhancements. Local Flutter conversion and secure
  upload are part of production readiness.

## Staff upload recovery and collection publication

- The concert editor and upload page link to the same deletion confirmation
  screen, including videos stuck in processing. Finishing verification is not
  required to discard a failed upload.
- Deletion previews enumerate current object keys and tracked unfinished uploads.
  Force deletion requires an explicit acknowledgement plus typing `DELETE`.
  Submission rechecks the signed preview, archives/hides affected media, cancels
  tracked pending/failed multipart uploads, closes unfinished upload records and
  removes only the confirmed current files before soft-deleting database records.
  Legacy storage remains excluded.
- Cleanup failures retain hidden, archived records for a new preview and retry.
  An archived collection cannot receive new reservations or be republished.
  No database migration or Flutter upload request change is required.
- Publishing warns about hidden verified videos and can show all available,
  verified videos in the same transaction. Unfinished/unverified videos remain
  hidden. Existing API requests preserve visibility unless they explicitly opt
  into `show_all_verified: true`. Concert approval and release remain separate.
- Stop browser and Flutter transfers before confirming deletion. Already issued
  single PUT links remain usable until expiry, and active transfers can recreate
  files. Review and retry if files change during cleanup. This flow cleans up
  tracked upload IDs, not untracked provider-side uploads. S3 versions/retention
  and existing CloudFront caches are unaffected.
