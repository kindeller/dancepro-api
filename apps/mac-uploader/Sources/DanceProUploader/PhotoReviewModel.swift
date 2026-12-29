import AppKit
import Combine
import PhotoReviewCore
import PreparationCore

enum ReviewUndoAction { case trash, move }

@MainActor
final class PhotoReviewModel: ObservableObject {
  @Published var local: LocalEvent
  @Published var photographerSelection: PhotographerSelection?
  @Published private(set) var confirmedConcertRole: String?
  var isConcert: Bool { local.manifest.programme.eventType == "concert" }
  var isPortraitSession: Bool { local.manifest.programme.isPortraitSession }
  var roleConfirmed: Bool {
    !isConcert || (confirmedConcertRole != nil && confirmedConcertRole == photographerSelection?.selected?.roleUuid)
  }
  var canStartPhotoUpload: Bool {
    !busy && roleConfirmed && photographerSelection?.selected != nil
      && photographerSelection?.selected?.isVideo != true
      && (isConcert ? (photos.contains(where: { !$0.uploaded }) || needsConcertCompletion) : (!queuedIDs.isEmpty || needsSectionCompletion))
  }
  func beginVisit() {
    if isConcert { confirmedConcertRole = nil }
  }
  @Published var loadingPhotographers = false
  @Published var photographerError: String?
  @Published var serverProgress: PhotoUploadProgress?
  @Published var loadingProgress = false
  @Published var progressError: String?
  @Published var syncReceipt: ProgrammeSyncReceipt?
  @Published var isUploading = false
  @Published var uploadPaused = false
  @Published var uploadStatus = ""
  @Published var lockedItemIDs = Set<String>()
  private var uploadTask: Task<Void, Never>?
  @Published var queuedIDs = Set<String>()
  private let library: PhotoLibrary
  @Published var pendingTopPicCount = 0
  @Published var syncingTopPics = false
  @Published var topPicSyncError: String?
  private var nextTopPicAttempt = Date.distantPast
  private var topPicFailures = 0
  private var checkingTopPics = false

  var topPicSyncStatus: String {
    if syncingTopPics { return "Syncing Top Pics…" }
    if pendingTopPicCount > 0 { return "Top Pics: \(pendingTopPicCount) changes pending" }
    return "Top Pics: all uploaded changes synced"
  }

  func syncTopPics(client: APIClient?, retryNow: Bool = false, now: Date = Date()) async {
    guard !checkingTopPics else { return }
    checkingTopPics = true
    defer { checkingTopPics = false }
    let changes = await library.pendingTopPicChanges()
    pendingTopPicCount = changes.count
    guard !changes.isEmpty else {
      topPicSyncError = nil
      topPicFailures = 0
      nextTopPicAttempt = .distantPast
      return
    }
    guard let client else {
      topPicSyncError = "Sign in to sync. Changes are saved on this Mac."
      return
    }
    guard retryNow || now >= nextTopPicAttempt else { return }
    syncingTopPics = true
    defer { syncingTopPics = false }
    do {
      let batch = Array(changes.prefix(100))
      try await client.syncTopPics(manifest: local.manifest, changes: batch)
      try await library.acknowledgeTopPicChanges(batch)
      pendingTopPicCount = await library.pendingTopPicChanges().count
      topPicSyncError = nil
      topPicFailures = 0
      nextTopPicAttempt = .distantPast
    } catch {
      // Keep the durable queue intact on network errors, expiry or a bad receipt.
      topPicFailures += 1
      nextTopPicAttempt = now.addingTimeInterval(min(60, 5 * pow(2, Double(min(topPicFailures - 1, 4)))))
      topPicSyncError = error.localizedDescription + " Changes are saved; retrying automatically."
    }
  }
  @Published var movingPhotos = false
  @Published var moveSelection = Set<String>()
  private let dragSession = UUID().uuidString
  @Published var photos: [ReviewPhoto] = []
  @Published var pending: [String: Int] = [:]
  @Published var folderID: String
  @Published var photoID: String?
  @Published var image: NSImage?
  @Published var error: String?
  @Published var canUndo = false
  @Published var canUndoMove = false
  @Published var busy = false
  @Published var loading = false
  @Published var notice: String?
  @Published var noticeUndo: ReviewUndoAction?
  private var noticeTask: Task<Void, Never>?
  private var previewTask: Task<Void, Never>?
  private var previewKey: String?
  private var refreshing = false

  init(local: LocalEvent, quietInterval: TimeInterval = 2) throws {
    self.local = LocalEvent(
      url: local.url, manifest: try ConcertLayout.load(root: local.url, base: local.manifest))
    self.library = try PhotoLibrary(
      root: local.url, manifest: local.manifest, quietInterval: quietInterval)
    syncReceipt = ProgrammeSyncReceipt.read(root: local.url)
    photographerSelection = PhotographerSelection.read(
      root: local.url, manifest: local.manifest)
    folderID = local.manifest.folders.first?.itemUuid ?? "top-pics"
    competitionProgress = CompetitionFolderProgress.read(root: local.url, manifest: local.manifest)
  }
  @Published var competitionProgress: CompetitionFolderProgress?
  @Published var competitionProgressError: String?
  @Published var checkingCompetitionFolders = false
  var competitionTag: String {
    if competitionFolders?.videos.contains(where: { $0.itemUuid == nil }) == true { return "Video filenames to check" }
    if competitionFolders?.issues.isEmpty == false || competitionProgress?.hasDifferences == true { return "Folder differences to check" }
    if competitionProgressError != nil { return "Check needed" }
    guard let progress = competitionProgress else { return "Folders not checked" }
    return progress.items.contains { $0.roles.contains { $0.status == "not_checked" } } ? "Awaiting folder checks" : "Folders match"
  }
  func checkCompetitionFolders(client: APIClient) async {
    guard local.manifest.programme.eventType == "competition", !busy, !checkingCompetitionFolders else { return }
    checkingCompetitionFolders = true
    defer { checkingCompetitionFolders = false }
    do {
      applySnapshot(try await library.scan())
      let defaults = UserDefaults.standard
      let key = "competitionUploaderDeviceUUID"
      let stored = defaults.string(forKey: key)
      let device = stored.flatMap { UUID(uuidString: $0)?.uuidString } ?? UUID().uuidString
      if stored != device { defaults.set(device, forKey: key) }
      let reportedFolders = competitionFolders
      let sharedNames = Dictionary(uniqueKeysWithValues: (competitionProgress?.items ?? []).map { ($0.uuid, $0.title) })
      let progress = try await client.competitionFolders(local.manifest,
        discovery: reportedFolders, role: photographerSelection?.selected, deviceUuid: device, sharedTitles: sharedNames)
      competitionProgress = progress
      try progress.save(root: local.url)
      guard !busy, photographerSelection?.selected != nil else { return } // Report the selected role before changing its folders.
      let ownRole = photographerSelection?.selected?.roleUuid
      let titles = Dictionary(uniqueKeysWithValues: progress.items.filter { row in
        !row.roles.contains { $0.roleUuid == ownRole && $0.status == "name_difference" }
      }.map { ($0.uuid, $0.title) })
      let expected = reportedFolders.map { Dictionary(uniqueKeysWithValues: $0.observed.map { ($0.nodeUuid, $0.title) }) }
      applySnapshot(try await library.applyCompetitionTitles(titles, expectedLocalTitles: expected))
      competitionProgressError = nil
    } catch { competitionProgressError = error.localizedDescription }
  }

  @Published var sharedProgramme: SharedConcertProgramme?
  @Published var sharedProgrammeError: String?
  @Published var checkingProgramme = false

  var sharedProgrammeMatches: Bool {
    guard let remote = try? sharedProgramme?.localProgramme(for: local.manifest) else { return false }
    return (try? SharedConcertProgramme.sameLayout(local.manifest.programme, remote)) == true
  }
  var programmeTag: String {
    if sharedProgrammeError != nil { return "Check needed" }
    if sharedProgrammeMatches { return "Confirmed" }
    if let plan = sharedProgramme?.plan {
      return syncReceipt?.plan.uuid == plan.uuid ? "Local changes" : "Update available"
    }
    return checkingProgramme ? "Checking…" : "Not confirmed"
  }
  var canShareProgramme: Bool {
    !busy && !checkingProgramme && sharedProgrammeError == nil && sharedProgramme != nil
      && (sharedProgramme?.plan == nil || syncReceipt?.plan.uuid == sharedProgramme?.plan?.uuid)
      && !sharedProgrammeMatches
  }
  func refreshSharedProgramme(client: APIClient) async {
    guard local.manifest.programme.eventType == "concert", !checkingProgramme, !busy else { return }
    checkingProgramme = true
    defer { checkingProgramme = false }
    do {
      sharedProgramme = try await client.sharedConcertProgramme(local.manifest)
      sharedProgrammeError = nil
    } catch { sharedProgrammeError = error.localizedDescription }
  }
  func loadSharedProgramme(client: APIClient) async {
    guard !busy else { return }
    busy = true
    error = nil
    defer { busy = false }
    do {
      let latest = try await client.sharedConcertProgramme(local.manifest)
      guard let programme = try latest.localProgramme(for: local.manifest), let plan = latest.plan else {
        throw PreparationError.invalid("Nobody has confirmed a shared programme yet.")
      }
      // Validate against the current local identities before moving any media.
      // Locally added items absent online require review; they are never discarded.
      guard Set(local.manifest.programme.nodes.map(\.uuid)).isSubset(of: Set(programme.nodes.map(\.uuid))) else {
        throw PreparationError.invalid("This Mac has additional local items. Match them to the shared programme before loading; your folders and photos have been kept.")
      }
      if !(try SharedConcertProgramme.sameLayout(local.manifest.programme, programme)) {
        let manifest = try await library.saveConcertEdits(programme)
        local = LocalEvent(url: local.url, manifest: manifest)
      }
      let receipt = ProgrammeSyncReceipt(server: local.manifest.server,
        localDigest: try ProgrammeSyncReceipt.fingerprint(local.manifest.programme), plan: plan, syncedAt: Date())
      // Preserve upload acknowledgements when loading the same plan again.
      if syncReceipt?.matches(local.manifest) != true || syncReceipt?.plan.uuid != plan.uuid {
        try receipt.save(root: local.url)
        syncReceipt = receipt
      }
      sharedProgramme = latest
      sharedProgrammeError = nil
      applySnapshot(try await library.scan())
      if !local.manifest.folders.contains(where: { $0.itemUuid == folderID }) {
        selectFolder(local.manifest.folders.first?.itemUuid ?? "top-pics")
      }
      showNotice("Shared programme loaded · Confirmed")
    } catch { self.error = error.localizedDescription }
  }
  func shareProgramme(client: APIClient) async {
    guard canShareProgramme else { return }
    busy = true
    error = nil
    do {
      let receipt = try await client.syncProgramme(local.manifest, basePlanUuid: syncReceipt?.plan.uuid)
      try receipt.save(root: local.url)
      syncReceipt = receipt
      showNotice("Programme confirmed · crew notified")
    } catch { self.error = error.localizedDescription }
    busy = false
    await refreshSharedProgramme(client: client)
  }

  func refreshPhotographers(client: APIClient) async {
    guard !loadingPhotographers else { return }
    loadingPhotographers = true
    photographerError = nil
    defer { loadingPhotographers = false }
    do {
      let roster = try await client.photographers(for: local.manifest)
      var saved =
        photographerSelection
        ?? PhotographerSelection(
          server: local.manifest.server,
          roster: roster, selectedId: nil)
      try saved.refresh(roster)
      // Apply the refreshed roster even if this Mac cannot persist it: a removed
      // assignment must not remain selected after a successful server refresh.
      photographerSelection = saved
      try saved.save(root: local.url)
    } catch { photographerError = error.localizedDescription }
  }

  func refreshProgress(client: APIClient) async {
    guard !loadingProgress else { return }
    serverProgress = nil
    progressError = nil
    guard let receipt = syncReceipt, receipt.matches(local.manifest) else {
      progressError = "Upload from this working programme first to connect its server progress."
      return
    }
    loadingProgress = true
    defer { loadingProgress = false }
    do {
      let result = try await client.photoProgress(manifest: local.manifest, receipt: receipt)
      guard receipt.matches(local.manifest), syncReceipt?.plan.uuid == receipt.plan.uuid else { return }
      serverProgress = result
    } catch { progressError = error.localizedDescription }
  }

  func selectPhotographer(_ id: String?) {
    guard !busy, !loadingPhotographers, var saved = photographerSelection else { return }
    guard saved.selectedId == nil || id == saved.selectedId || queuedIDs.isEmpty else {
      photographerError = "Upload or clear queued photos before changing this event’s role."
      return
    }
    guard id == nil || saved.roster.photographers.contains(where: { $0.id == id }) else { return }
    if local.manifest.isVideoPreparation,
      saved.roster.photographers.first(where: { $0.id == id })?.isVideo != true {
      photographerError = "This folder is prepared for video. Prepare photo folders from the event list for P1 or P2."
      return
    }
    saved.selectedId = id
    do {
      try saved.save(root: local.url)
      photographerSelection = saved
      if isConcert { confirmedConcertRole = saved.selected?.roleUuid }
      photographerError = nil
    } catch { photographerError = error.localizedDescription }
  }

  var programmeSynced: Bool { syncReceipt?.matches(local.manifest) == true }

  var completionRecorded: Bool {
    guard let receipt = syncReceipt, receipt.matches(local.manifest),
      let photographer = photographerSelection?.selected,
      let completion = receipt.photoCompletion else { return false }
    return completion.matches(receipt: receipt, photographer: photographer)
      && photos.allSatisfy(\.uploaded) && queuedIDs.isEmpty && pending.values.allSatisfy { $0 == 0 }
  }

  private var completionSummary: String {
    let waived = syncReceipt?.photoCompletion?.waivedItemCount ?? 0
    return waived > 0 ? "Completion recorded · \(waived) items waived · gallery private" : (isConcert ? "Upload complete · tracker updated · gallery private" : "Finish recorded · gallery private")
  }

  var canFinishUploads: Bool {
    competitionFolders?.issues.isEmpty != false && !busy && roleConfirmed && photographerSelection?.selected != nil && photographerSelection?.selected?.isVideo != true && queuedIDs.isEmpty
      && photos.allSatisfy(\.uploaded) && pending.values.allSatisfy { $0 == 0 }
  }

  private func sectionUploads(in receipt: ProgrammeSyncReceipt) -> [SectionUploadBatch] {
    if let pending = receipt.pendingSectionUploads { return pending }
    guard !isConcert, let files = receipt.photoFiles else { return [] }
    // Recover verified sections from receipts saved by older uploader versions.
    return SectionUploadBatch.make(programme: local.manifest.programme, roleUuid: files.roleUuid,
      fileItems: Dictionary(uniqueKeysWithValues: files.files.map { ($0.uuid, $0.itemUuid) }),
      blockedItems: Set(photos.filter { !$0.uploaded }.map(\.itemID)))
  }

  var needsSectionCompletion: Bool {
    guard !isConcert, let receipt = syncReceipt, receipt.matches(local.manifest),
      let role = photographerSelection?.selected?.roleUuid else { return false }
    return sectionUploads(in: receipt).contains {
      $0.roleUuid == role && $0.isLocallyVerified(programme: local.manifest.programme,
        unuploadedItems: Set(photos.filter { !$0.uploaded }.map(\.itemID)))
    }
  }

  private func completeVerifiedSections(client: APIClient, photographer: EventPhotographer) async throws -> Int {
    guard needsSectionCompletion, var receipt = syncReceipt, receipt.matches(local.manifest) else { return 0 }
    var completed = 0
    receipt.pendingSectionUploads = sectionUploads(in: receipt)
    try receipt.save(root: local.url)
    syncReceipt = receipt
    for batch in receipt.pendingSectionUploads ?? [] {
      guard batch.roleUuid == photographer.roleUuid,
        batch.isLocallyVerified(programme: local.manifest.programme,
          unuploadedItems: Set(photos.filter { !$0.uploaded }.map(\.itemID))) else { continue }
      uploadStatus = "Photos verified · completing section…"
      try await client.finishSectionUploads(manifest: local.manifest, receipt: receipt,
        photographer: photographer, batch: batch)
      receipt.pendingSectionUploads?.removeAll { $0.sectionUuid == batch.sectionUuid && $0.roleUuid == batch.roleUuid }
      try receipt.save(root: local.url)
      syncReceipt = receipt
      completed += 1
    }
    return completed
  }

  var needsConcertCompletion: Bool {
    guard isConcert, let receipt = syncReceipt, receipt.matches(local.manifest),
      let role = photographerSelection?.selected?.roleUuid,
      receipt.photoContributions?.roleUuid.lowercased() == role.lowercased() else { return false }
    return !photos.isEmpty && photos.allSatisfy(\.uploaded)
      && queuedIDs.isEmpty && pending.values.allSatisfy { $0 == 0 } && !completionRecorded
  }

  func finishUploads(client: APIClient) async {
    guard !busy, roleConfirmed, let photographer = photographerSelection?.selected else { return }
    guard !photographer.isVideo else {
      error = "Select a photo role (P1 or P2) before confirming photo uploads."
      return
    }
    busy = true
    error = nil
    defer { busy = false }
    do {
      try await recordUploadCompletion(client: client, photographer: photographer)
    } catch { self.error = error.localizedDescription }
  }

  private func recordUploadCompletion(client: APIClient, photographer: EventPhotographer) async throws {
    applySnapshot(try await library.scan())
    guard competitionFolders?.issues.isEmpty != false else {
      throw PreparationError.invalid("Check the unmatched or unsafe competition folders in Programme before marking Upload Complete. Other uploads can continue.")
    }
    guard queuedIDs.isEmpty, photos.allSatisfy(\.uploaded), pending.values.allSatisfy({ $0 == 0 }) else {
      throw PreparationError.invalid(isConcert ? "Upload the remaining photos before finishing." : "Mark the remaining photos Ready and upload them before finishing.")
    }
    var receipt = try await client.syncProgramme(local.manifest)
    receipt.photoCompletion = try await client.finishPhotoUploads(
      manifest: local.manifest, receipt: receipt, photographer: photographer)
    try receipt.save(root: local.url)
    syncReceipt = receipt
    applySnapshot(try await library.scan())
    uploadStatus = completionRecorded
      ? completionSummary
      : (isConcert ? "Completion recorded · new photos need Upload" : "Completion recorded · new photos need Ready and Upload")
  }

  func startUploads(client: APIClient) {
    guard !busy, !isUploading else { return }
    guard roleConfirmed else {
      error = "Choose your role for this concert before uploading."
      return
    }
    guard let photographer = photographerSelection?.selected else {
      error = "Choose this event’s role beneath the event name before uploading."
      return
    }
    guard !photographer.isVideo else {
      error = "Select a photo role (P1 or P2) before uploading JPEGs."
      return
    }
    isUploading = true
    busy = true
    uploadPaused = false
    error = nil
    uploadTask = Task { await runUploads(client: client, photographer: photographer) }
  }

  func pauseUploads() {
    uploadStatus = "Pausing…"
    uploadTask?.cancel()
  }

  private func runUploads(client: APIClient, photographer: EventPhotographer) async {
    var completed = 0
    let photoPreparer = PhotoVariantPreparer()
    var watermarkArtwork: [String: Data] = [:]
    var completedSections = 0
    var failures = 0
    defer {
      isUploading = false
      busy = false
      uploadTask = nil
    }
    if isConcert {
      do {
        applySnapshot(try await library.queueConcertPhotos())
      } catch {
        self.error = error.localizedDescription
        uploadStatus = "Photos kept on this Mac"
        return
      }
    }
    while !Task.isCancelled {
      do {
        uploadStatus = "Preparing queued photos…"
        let prepared = try await library.queuedUploadPhotos()
        let refreshed = try await library.scan()
        applySnapshot(refreshed)
        completedSections += try await completeVerifiedSections(client: client, photographer: photographer)
        if prepared.isEmpty && !refreshed.queuedIDs.isEmpty { continue }
        guard !prepared.isEmpty else {
          try Task.checkCancellation()
          if needsConcertCompletion {
            uploadStatus = "Photos uploaded · updating tracker…"
            try await recordUploadCompletion(client: client, photographer: photographer)
          } else {
            uploadStatus =
              completedSections > 0 ? "\(completedSections) section\(completedSections == 1 ? "" : "s") complete for \(photographer.roleName)"
                : (completed > 0 ? "\(completed) photos uploaded · gallery private" : "No photos queued")
            if isConcert && !completionRecorded && (!photos.isEmpty || !pending.isEmpty) {
              uploadStatus = "More photos found · click Upload when they are ready"
            }
          }
          uploadPaused = false
          return
        }
        var receipt = try await client.syncProgramme(local.manifest)
        receipt.photoContributions = try await client.registerContributions(
          manifest: local.manifest,
          receipt: receipt, photographer: photographer, itemIDs: Set(prepared.map(\.itemUuid)))
        receipt.photoFiles = try await client.reservePhotos(
          manifest: local.manifest,
          receipt: receipt, photographer: photographer, photos: prepared)
        if let version = receipt.photoFiles?.processingVersion, version != 1 {
          throw PreparationError.invalid("This server requires a newer photo-processing protocol. Update the uploader before transferring media.")
        }
        if !isConcert {
          let previous = syncReceipt.flatMap { $0.plan.uuid == receipt.plan.uuid ? sectionUploads(in: $0) : nil } ?? []
          let batches = SectionUploadBatch.make(programme: local.manifest.programme, roleUuid: photographer.roleUuid,
            fileItems: Dictionary(uniqueKeysWithValues: receipt.photoFiles!.files.map { ($0.uuid, $0.itemUuid) }),
            blockedItems: Set(photos.filter { !$0.uploaded && !queuedIDs.contains($0.id) }.map(\.itemID)))
          var pending = previous
          for batch in batches {
            if let index = pending.firstIndex(where: { $0.sectionUuid == batch.sectionUuid && $0.roleUuid == batch.roleUuid }) {
              pending[index].fileUuids = Array(Set(pending[index].fileUuids + batch.fileUuids)).sorted()
            } else { pending.append(batch) }
          }
          receipt.pendingSectionUploads = pending
        }
        try receipt.save(root: local.url)
        syncReceipt = receipt
        let reservations = Dictionary(
          uniqueKeysWithValues: receipt.photoFiles!.files.map { ($0.photoUuid.lowercased(), $0) })
        for (index, photo) in prepared.enumerated() {
          try Task.checkCancellation()
          uploadStatus = "Uploading \(index + 1) of \(prepared.count)…"
          let staged = try await library.stageUpload(photo)
          defer { try? FileManager.default.removeItem(at: staged.deletingLastPathComponent()) }
          let reservation = reservations[photo.photoUuid.lowercased()]!
          var package: LocalPhotoPackage?
          if receipt.photoFiles?.processingVersion == 1 {
            uploadStatus = "Preparing photo versions \(index + 1) of \(prepared.count)…"
            let profile = try await client.photoProcessingProfile(eventUuid: local.manifest.programme.eventUuid,
              reservation: reservation, roleUuid: photographer.roleUuid)
            if watermarkArtwork[profile.watermark.artworkSha256] == nil {
              watermarkArtwork[profile.watermark.artworkSha256] = try await client.photoWatermark(profile.watermark)
            }
            let cover = profile.canPrepareCover && (profile.requiredCover ?? photo.isTopPic)
            if cover && watermarkArtwork[profile.coverWatermark.artworkSha256] == nil {
              watermarkArtwork[profile.coverWatermark.artworkSha256] = try await client.photoWatermark(profile.coverWatermark)
            }
            package = try await photoPreparer.prepare(original: staged.resolvingSymlinksInPath(),
              cacheRoot: local.url.appendingPathComponent(".dancepro-photo-variants"),
              sha256: photo.sha256, byteCount: photo.byteCount, profile: profile,
              watermark: watermarkArtwork[profile.watermark.artworkSha256]!,
              coverWatermark: cover ? watermarkArtwork[profile.coverWatermark.artworkSha256] : nil, includeCover: cover)
            uploadStatus = "Uploading photo versions \(index + 1) of \(prepared.count)…"
            try await client.transferPhotoPackage(eventUuid: local.manifest.programme.eventUuid,
              reservation: reservation, package: package!)
          }
          let verified = try await client.transferPhoto(
            manifest: local.manifest, receipt: receipt,
            reservation: reservation, stagedFile: staged, package: package?.descriptor)
          // Record a received acknowledgement even if Pause was pressed just after
          // the response. Otherwise a lost response is safely replayed on Resume.
          try await library.acknowledgeUpload(photo, serverFileUuid: verified.uuid)
          if let package {
            do {
              let receipts = local.url.appendingPathComponent("photo-processing-receipts")
              guard receipts.standardizedFileURL == receipts.resolvingSymlinksInPath() else {
                throw PreparationError.invalid("The receipt directory contains a symbolic link.")
              }
              try FileManager.default.createDirectory(at: receipts, withIntermediateDirectories: true,
                attributes: [.posixPermissions: 0o700])
              let saved = receipts.appendingPathComponent(verified.uuid + "-" + package.descriptor.profile + ".json")
              guard (try? saved.resourceValues(forKeys: [.isSymbolicLinkKey]).isSymbolicLink) != true else {
                throw PreparationError.invalid("The receipt is a symbolic link.")
              }
              try ProgrammeCoding.encoder().encode(verified).write(to: saved, options: .atomic)
              try await photoPreparer.removeVerified(package)
            } catch {
              self.error = "Photo uploaded. Generated copies were kept on this Mac: " + error.localizedDescription
            }
          }
          completed += 1
          failures = 0
          applySnapshot(try await library.scan())
          completedSections += try await completeVerifiedSections(client: client, photographer: photographer)
        }
        // Ready actions during this session join the next batch.
      } catch {
        if Task.isCancelled { break }
        if PhotoUploadRetry.isTransient(error) {
          failures += 1
          uploadStatus = "Connection interrupted · retrying…"
          do { try await Task.sleep(for: .seconds(min(30, 2 * failures))) } catch { break }
          continue
        }
        self.error = error.localizedDescription
        uploadStatus = needsSectionCompletion ? "Photos uploaded · section update failed · retry completion" : needsConcertCompletion ? "Photos uploaded · tracker update failed · retry completion" : "Upload paused · photos kept on this Mac"
        uploadPaused = true
        return
      }
    }
    uploadPaused = !queuedIDs.isEmpty || needsConcertCompletion || needsSectionCompletion
    uploadStatus = uploadPaused ? "Upload paused" : "Uploads verified · gallery private"
  }

  @Published var competitionFolders: CompetitionFolderDiscovery?
  private func applySnapshot(_ snapshot: ReviewSnapshot) {
    if let competition = snapshot.competition {
      competitionFolders = competition
      local = LocalEvent(url: local.url, manifest: competition.manifest)
    }
    photos = snapshot.photos
    pending = snapshot.pending
    canUndo = snapshot.canUndo
    canUndoMove = snapshot.canUndoMove
    queuedIDs = snapshot.queuedIDs
    lockedItemIDs = snapshot.lockedItemIDs
    if !isUploading, let receipt = syncReceipt, receipt.matches(local.manifest),
      let person = photographerSelection?.selected,
      receipt.photoCompletion?.matches(receipt: receipt, photographer: person) == true {
      uploadStatus = completionRecorded
        ? completionSummary
        : (isConcert ? "New photos · click Upload to update completion" : "New photos · Ready and Upload, then finish again")
    }
    reconcileSelection()
  }

  var visiblePhotos: [ReviewPhoto] {
    photos.filter { folderID == "top-pics" ? $0.isTopPic : $0.itemID == folderID }
  }
  var selected: ReviewPhoto? { visiblePhotos.first { $0.id == photoID } }
  var position: Int { visiblePhotos.firstIndex { $0.id == photoID } ?? 0 }
  var folderTitle: String {
    if folderID == "top-pics" { return "Top Pics" }
    guard let node = local.manifest.programme.nodes.first(where: { $0.uuid == folderID }) else { return "Photos" }
    return displayTitle(node)
  }

  func displayTitle(_ node: ProgrammeNode) -> String {
    competitionProgress?.items.first { $0.uuid == node.uuid }?.title ?? node.title
  }
  func watch() async {
    while !Task.isCancelled {
      await refresh()
      do { try await Task.sleep(for: .seconds(2)) } catch { return }
    }
  }
  func importConcertPhotos(_ plan: ConcertImportPlan) async throws -> ConcertImportResult {
    guard !busy, !isUploading else { throw PreparationError.invalid("Pause uploading before importing photos.") }
    busy = true
    defer { busy = false }
    let result = try await library.importConcertPhotos(plan)
    busy = false
    await refresh()
    return result
  }

  func refresh() async {
    guard !refreshing, !busy else { return }
    refreshing = true
    defer { refreshing = false }
    do {
      let snapshot = try await library.scan()
      pendingTopPicCount = await library.pendingTopPicChanges().count
      guard !Task.isCancelled else { return }
      applySnapshot(snapshot)
    } catch {
      self.error = error.localizedDescription
      photos = []
      queuedIDs = []
      image = nil
      previewKey = nil
    }
  }
  func selectFolder(_ id: String) {
    moveSelection.removeAll()
    folderID = id
    photoID = nil
    reconcileSelection()
  }
  var previousItemID: String? {
    let items = local.manifest.programme.nodes.filter {
      $0.isActiveItem
    }
    guard let index = items.firstIndex(where: { $0.uuid == folderID }), index > 0 else {
      return nil
    }
    return items[index - 1].uuid
  }
  func previousItem() {
    if let previousItemID { selectFolder(previousItemID) }
  }
  var nextItemID: String? {
    let items = local.manifest.programme.nodes.filter {
      $0.isActiveItem
    }
    if folderID == "top-pics" { return items.first?.uuid }
    guard let index = items.firstIndex(where: { $0.uuid == folderID }), index + 1 < items.count
    else { return nil }
    return items[index + 1].uuid
  }
  func nextItem() {
    if let nextItemID { selectFolder(nextItemID) }
  }
  func step(_ offset: Int) {
    guard !visiblePhotos.isEmpty else { return }
    photoID = visiblePhotos[min(max(0, position + offset), visiblePhotos.count - 1)].id
    loadPreview()
  }
  var uploadListPhotos: [ReviewPhoto] { isConcert ? photos.filter { !$0.uploaded } : queuedPhotos }
  var queuedPhotos: [ReviewPhoto] { photos.filter { queuedIDs.contains($0.id) } }
  func itemIDs(in groupID: String) -> Set<String> {
    let nodes = local.manifest.programme.nodes
    if nodes.first(where: { $0.uuid == groupID })?.kind == "section" {
      return Set(
        nodes.filter { $0.parentUuid == groupID && $0.isActiveItem }
          .map(\.uuid))
    }
    return [groupID]
  }
  func readyCount(_ groupID: String) -> Int {
    let items = itemIDs(in: groupID)
    return photos.filter { items.contains($0.itemID) && !$0.uploaded && !queuedIDs.contains($0.id) }
      .count
  }
  func markReady(_ groupID: String) async {
    let items = itemIDs(in: groupID)
    if isUploading {
      do {
        _ = try await library.scan()
        try await library.markReady(itemIDs: items)
        applySnapshot(try await library.scan())
      } catch { self.error = error.localizedDescription }
      return
    }
    await mutate {
      try await self.library.markReady(itemIDs: items)
      self.showNotice("Photos queued on this Mac")
    }
  }
  func unqueue(_ ids: Set<String>) async {
    await mutate { try await self.library.removeFromQueue(ids) }
  }
  func saveConcertLayout(_ programme: Programme) async -> Bool {
    guard !busy else { return false }
    var saved = false
    await mutate {
      let manifest = try await self.library.saveConcertEdits(programme)
      self.local = LocalEvent(url: self.local.url, manifest: manifest)
      self.moveSelection.removeAll()
      if let target = manifest.programme.nodes.first(where: { $0.uuid == self.folderID })?
        .mergedIntoUuid
      {
        self.selectFolder(target)
      }
      self.showNotice("Concert folders updated")
      saved = true
    }
    return saved
  }
  func splitSelection(title: String) async -> Bool {
    guard !busy, !moveSelection.isEmpty else { return false }
    let ids = moveSelection.sorted()
    let sourceItemID = folderID
    var created = false
    await mutate {
      let result = try await self.library.splitPhotos(ids, from: sourceItemID, title: title)
      self.local = LocalEvent(url: self.local.url, manifest: result.manifest)
      self.moveSelection.removeAll()
      created = true
      if let error = result.moveError { throw PreparationError.invalid(error) }
      self.selectFolder(result.itemID)
      self.showNotice(
        "Moved \(ids.count) photo\(ids.count == 1 ? "" : "s") to \(title.trimmingCharacters(in: .whitespacesAndNewlines))",
        undo: .move)
    }
    return created
  }
  func toggleMoveSelection(_ id: String) {
    guard !busy, visiblePhotos.contains(where: { $0.id == id && !$0.uploaded }) else { return }
    if !moveSelection.insert(id).inserted { moveSelection.remove(id) }
  }
  func dragPayload(for id: String) -> String {
    let ids = moveSelection.contains(id) ? moveSelection.sorted() : [id]
    return ([dragSession] + ids).joined(separator: "\n")
  }
  func canAcceptMove(_ text: String, to itemID: String) -> Bool {
    guard movingPhotos, !isTopPics, !busy, itemID != folderID,
      !lockedItemIDs.contains(folderID), !lockedItemIDs.contains(itemID),
      local.manifest.folders.contains(where: { $0.itemUuid == itemID })
    else { return false }
    let parts = text.components(separatedBy: "\n")
    guard parts.first == dragSession, parts.count > 1 else { return false }
    let ids = Array(parts.dropFirst())
    return Set(ids).count == ids.count
      && ids.allSatisfy { id in
        visiblePhotos.contains { $0.id == id && !$0.uploaded }
      }
  }
  func acceptMove(_ payloads: [String], to itemID: String) -> Bool {
    guard payloads.count == 1, canAcceptMove(payloads[0], to: itemID) else { return false }
    let ids = Array(payloads[0].components(separatedBy: "\n").dropFirst())
    Task { await movePhotos(ids, to: itemID) }
    return true
  }
  func movePhotos(_ ids: [String], to itemID: String) async {
    await mutate {
      try await self.library.move(ids, to: itemID)
      self.moveSelection.subtract(ids)
      self.showNotice("Moved \(ids.count) photo\(ids.count == 1 ? "" : "s")", undo: .move)
    }
  }
  func thumbnail(_ id: String) async throws -> NSImage? {
    let data = try await library.preview(id, maxPixelSize: 360)
    return NSImage(data: data)
  }
  func toggleTopPic() async {
    guard let selected else { return }
    await mutate { try await self.library.toggleTopPic(selected.id) }
  }
  var isTopPics: Bool { folderID == "top-pics" }
  var canRemoveSelected: Bool {
    selected != nil && !busy
      && (isTopPics || (selected?.uploaded != true && !lockedItemIDs.contains(folderID)))
  }
  func trash() async {
    guard let selected, canRemoveSelected else { return }
    // Capture the selected collection before any asynchronous work. Top Pics
    // removal must never fall through to a filesystem delete, even if navigation changes.
    let removingTopPic = isTopPics
    let originalFolder = folderID
    let oldPosition = position
    await mutate {
      if removingTopPic {
        try await self.library.setTopPic(selected.id, selected: false)
        self.showNotice("Removed \(selected.name) from Top Pics — original kept")
      } else {
        try await self.library.trash(selected.id)
        self.showNotice("Moved \(selected.name) to Trash", undo: .trash)
        self.photos.removeAll { $0.id == selected.id }
        if self.folderID == originalFolder {
          self.photoID =
            self.visiblePhotos.isEmpty
            ? nil : self.visiblePhotos[min(oldPosition, self.visiblePhotos.count - 1)].id
        }
      }
    }
  }
  func undo() async {
    guard canUndo else { return }
    await mutate {
      try await self.library.undoTrash()
      self.showNotice("Photo restored")
    }
  }
  func undoMove() async {
    guard canUndoMove else { return }
    await mutate {
      try await self.library.undoMove()
      self.showNotice("Photos returned to their original folders")
    }
  }
  func undoNotice() async {
    switch noticeUndo {
    case .move: await undoMove()
    case .trash: await undo()
    case nil: break
    }
  }
  private func showNotice(_ message: String, undo: ReviewUndoAction? = nil) {
    noticeTask?.cancel()
    notice = message
    noticeUndo = undo
    noticeTask = Task { [weak self] in
      do { try await Task.sleep(for: .seconds(5)) } catch { return }
      guard !Task.isCancelled else { return }
      self?.notice = nil
    }
  }
  private func mutate(_ work: () async throws -> Void) async {
    guard !busy else { return }
    busy = true
    error = nil
    do { try await work() } catch {
      noticeTask?.cancel()
      notice = nil
      self.error = error.localizedDescription
    }
    busy = false
    await refresh()
  }
  private func reconcileSelection() {
    moveSelection.formIntersection(visiblePhotos.filter { !$0.uploaded }.map(\.id))
    if !visiblePhotos.contains(where: { $0.id == photoID }) { photoID = visiblePhotos.first?.id }
    loadPreview()
  }
  private func loadPreview() {
    let key = selected.map { $0.id + $0.signature }
    guard key != previewKey else { return }
    previewKey = key
    previewTask?.cancel()
    image = nil
    guard let selected else {
      loading = false
      return
    }
    loading = true
    previewTask = Task { [weak self, library] in
      do {
        let data = try await library.preview(selected.id)
        guard !Task.isCancelled, let self, self.previewKey == key else { return }
        self.image = NSImage(data: data)
        self.loading = false
      } catch {
        guard !Task.isCancelled, let self, self.previewKey == key else { return }
        self.loading = false
        self.error = error.localizedDescription
      }
    }
  }
}
