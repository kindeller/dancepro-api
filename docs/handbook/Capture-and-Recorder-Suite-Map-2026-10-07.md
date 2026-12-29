# Capture and recorder: independent project map

Date: 7 October 2026

## Owner direction

Keep Photo Capture and Video Recorder as separate, independently operating Xcode
projects. They are critical live-event tools. Do not change, merge or replace them
for the new system until the owner is ready and each change has proper regression
and physical-device testing. The current work is inspection/documentation only.
No runtime dependency on the website, API, uploader or customer app is introduced.

## Source locations

- Photo Capture: `/Users/davidmueller/Documents/Xcode Projects/DancePro Photo Capture/DancePro Photo Capture.xcodeproj`.
- Video Recorder: `/Users/davidmueller/Documents/Xcode Projects/DancePro Video Recorder/DancePro Video Recorder/DancePro Video Recorder.xcodeproj`.
- New uploader: `apps/mac-uploader/Package.swift` in the main repository.

Both transferred projects contain source, not just installed app bundles. Main-repo
working copies and a trial shared workspace were briefly created for inspection,
then removed after the owner clarified the independent-project boundary. The
experimental recorder handoff change existed only in the removed working copy;
the transferred source projects were never edited. No Git actions were performed.

## What each app does

| App | Current job, from inspected source | Output / handoff |
| --- | --- | --- |
| Photo Capture | Canon camera communication through its bundled camera worker/EDSDK; select section/competitor folders; computer-only, card-only or computer-plus-card destinations; photo count, preview and folder navigation. | Keeps camera filenames in the selected competitor folder. Transfers through a hidden `.download` file and publishes the final name after a successful transfer. Existing filenames are blocked rather than overwritten. |
| Video Recorder | Select an available camera/audio input; enter competition, section and competitor numbers; record MP4; monitor sound, duration/storage and recording state; verify nonempty media, video track and positive duration after stopping. | Produces names such as `EDC1126_01_01.mp4` in a chosen save folder. It avoids existing filenames using its existing suffix rules. Its final filename is currently visible while recording; this behaviour was inspected, not changed. |
| Mac uploader | Prepare event/programme folders; photo review, Top Pics, Trash/Undo, contribution comparisons and upload workflows; prepare smaller mobile video copies. | Reads completed captured/recorded files, reconciles event/routine identities and transfers through authorised backend workflows. Paired event-video uploads require the v1 staff endpoint and a private server rehearsal. |
| Main website/API | Manage events/programmes/crew, verify uploads, release media, orders/ownership and customer access. | Makes authorised released media available to customers. It does not control the capture/recording apps' basic operation. |
| Customer web/mobile | Browse, order, view, stream and save available media under account/access rules. | Receives media after the upstream capture, review, upload and release processes. |

## How they link into the suite

```mermaid
flowchart LR
    P[Photo Capture] -->|Completed photos| F[Local event files and folders]
    V[Video Recorder] -->|Completed recordings| F
    U[Mac uploader] -->|Prepared programme folders| F
    F -->|Review and transfer| U
    U -->|Authorised upload| B[Website and API]
    B -->|Release and access rules| C[Customer website and mobile app]
```

The link is primarily **files, names and folders**, not merging the apps into one
application or requiring a live server to capture/record. Preparation can happen
before the event. Capture/recording remain independent; review/upload/release are
later steps. The recorder's competition shorthand identifies media, while customer
access codes and purchase rights remain backend concepts.

## Compatibility details to confirm when ready

- Photo Capture currently expects section folders with competitor folders beneath
  them. For a prepared multi-day competition, select the correct **day** folder
  as its capture root. Selecting a whole multi-day event root would put the day
  folders where the capture app expects sections. Existing flat two-level folders
  remain usable without a new-system migration.
- Its folder creation/navigation and the uploader's preparation/reconciliation
  need a representative one-day, multi-day and Improvisation rehearsal before
  adopting new automation. Do not rename/move existing event media during this audit.
- The recorder's normal numbered filename matches the uploader's competition
  naming convention. Duplicate/retake suffixes, section letters and routine-number
  gaps still need end-to-end matching checks with the actual recorder output.
- The recorder currently writes under its final MP4 name during recording.
  Uploader ingestion must not treat an in-progress file as complete. A future
  completed-file handoff change should be isolated and tested on a working copy;
  it is explicitly deferred. In the meantime only pass stopped, verified recordings
  into review/upload, rather than relying on filename presence alone.
- Both projects currently declare macOS 26.5 deployment targets. The uploader
  declares macOS 14. These are separate compatibility requirements; this inspection
  does not lower/change them.
- Camera/card saving, cancellation, power/disconnection recovery, duplicate handling,
  long recording, low storage, audio synchronisation and event-day keyboard controls
  require physical hardware tests. A successful build does not prove those journeys.

## Verification evidence

Unmodified source working copies of both imported projects built successfully with
Xcode 27.0, Debug, macOS destination and distribution code signing disabled.
Photo Capture's camera worker also built. The temporary workspace listed both
app schemes plus the uploader. Those temporary copies/workspace were removed;
build outputs remain only in `/private/tmp/dancepro-photo-capture-build` and
`/private/tmp/dancepro-video-recorder-build`. No app was launched to access cameras,
no capture/recording was initiated and no user media was modified.

Build logs: `/private/tmp/dancepro-photo-capture-build.log` and
`/private/tmp/dancepro-video-recorder-build.log`. These are build-only checks.
Photo Capture's supplied unit test is a placeholder, not evidence of hardware or
workflow coverage. No independent recording test suite was found in the recorder
Xcode project. Proper hardware/regression rehearsals remain required before changes.

Next: owner reviews this map. When ready, agree a narrowly scoped handoff improvement,
keep a known working build, and test on the actual camera/capture devices before
adopting it for events. Do not change these critical projects merely to make the
new uploader convenient.
