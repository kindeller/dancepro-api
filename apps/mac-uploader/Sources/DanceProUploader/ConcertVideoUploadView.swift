import AppKit
import CryptoKit
import PreparationCore
import SwiftUI

private struct ConcertUploadFile: Codable, Sendable, Identifiable {
  let id: String
  let path: String
  let name: String
  let size: Int64
  let modified: Date
  let checksum: String
}
private struct ConcertUploadQueue: Codable {
  let id: String
  let files: [ConcertUploadFile]
}
private struct ConcertUploadSummary: Decodable {
  let batchUuid: String
  let queued: Int
  let verified: Int
  let completedAt: String?
}
private struct ConcertUploadAddress: Decodable {
  let verified: Bool
  let upload: Address?
  struct Address: Decodable { let url: String; let headers: [String: String] }
}

@MainActor
final class ConcertVideoUploadModel: ObservableObject {
  @Published var source: URL?
  @Published var names: [String] = []
  @Published var status = "Choose the folder containing every final concert MP4 export. Approved studio uploads are added separately using the 3.4 settings."
  @Published var error: String?
  @Published var busy = false
  @Published var canFinish = false
  @Published var completed = false
  @Published var totalBytes: Int64 = 0
  @Published var uploadedBytes: Int64 = 0
  @Published var verifiedCount = 0
  let mobilePreparation = MobileVideoPreparationModel(
    preparer: MobileVideoPreparer(profile: .concert))
  private var activeFileID: String?
  var percent: Int { completed ? 100 : (totalBytes > 0 ? min(99, Int(100 * Double(uploadedBytes) / Double(totalBytes))) : 0) }
  private let eventUuid: String
  private var sourceAccess = false
  private var queue: ConcertUploadQueue?
  private var sourceKey: String { "concert-video-source-\(eventUuid)" }
  private var queueKey: String { "concert-video-queue-\(eventUuid)" }
  private var endpoint: String { "/api/staff/events/\(eventUuid)/concert-videos/batches" }

  init(eventUuid: String) {
    self.eventUuid = eventUuid
    if let data = UserDefaults.standard.data(forKey: queueKey) {
      queue = try? JSONDecoder().decode(ConcertUploadQueue.self, from: data)
    }
    if let bookmark = UserDefaults.standard.data(forKey: sourceKey) {
      var stale = false
      if let url = try? URL(resolvingBookmarkData: bookmark, options: [.withSecurityScope],
        relativeTo: nil, bookmarkDataIsStale: &stale), !stale {
        sourceAccess = url.startAccessingSecurityScopedResource(); source = url
      }
    }
    scan()
  }

  func chooseSource() async {
    let panel = NSOpenPanel(); panel.canChooseDirectories = true; panel.canChooseFiles = false
    panel.prompt = "Use Final Videos Folder"
    guard await panel.begin() == .OK, let url = panel.url else { return }
    stopAccess(); sourceAccess = url.startAccessingSecurityScopedResource(); source = url
    do { UserDefaults.standard.set(try url.bookmarkData(options: [.withSecurityScope],
      includingResourceValuesForKeys: nil, relativeTo: nil), forKey: sourceKey) }
    catch { self.error = error.localizedDescription }
    scan()
  }

  func stopAccess() { if sourceAccess { source?.stopAccessingSecurityScopedResource() }; sourceAccess = false }

  private func files() throws -> [URL] {
    guard let source, let enumerator = FileManager.default.enumerator(at: source,
      includingPropertiesForKeys: [.isRegularFileKey, .isSymbolicLinkKey],
      options: [.skipsHiddenFiles, .skipsPackageDescendants]) else {
      throw PreparationError.invalid("Choose a readable folder of final concert videos.")
    }
    var found: [URL] = []
    for case let url as URL in enumerator {
      let values = try url.resourceValues(forKeys: [.isRegularFileKey, .isSymbolicLinkKey])
      if values.isSymbolicLink == true { enumerator.skipDescendants(); continue }
      if values.isRegularFile == true, url.pathExtension.lowercased() == "mp4" { found.append(url.resolvingSymlinksInPath()) }
    }
    return found.sorted { $0.path < $1.path }
  }

  func scan() {
    canFinish = false
    completed = false; uploadedBytes = 0; totalBytes = 0; verifiedCount = 0
    guard source != nil else { return }
    do {
      let urls = try files()
      names = urls.map(\.lastPathComponent)
      mobilePreparation.invalidateIfSourcesChanged(urls)
      status = "\(names.count) final MP4 files found."
    }
    catch { self.error = error.localizedDescription }
  }

  @discardableResult
  func prepareMobileVersions() async -> Bool {
    guard !busy, let source else { return false }
    busy = true; error = nil; canFinish = false; completed = false
    defer { busy = false }
    do {
      let urls = try files()
      guard !urls.isEmpty, urls.count <= 500 else {
        throw PreparationError.invalid("Choose between 1 and 500 final concert MP4 exports.")
      }
      guard Set(urls.map { $0.lastPathComponent.lowercased() }).count == urls.count else {
        throw PreparationError.invalid("Two videos have the same filename. Give each final export a unique name.")
      }
      names = urls.map(\.lastPathComponent)
      try await mobilePreparation.prepare(urls, in: source)
      status = mobilePreparation.status
      return true
    } catch {
      self.error = error is CancellationError ? nil : error.localizedDescription
      status = mobilePreparation.status
      return false
    }
  }

  func upload(client: APIClient) async {
    guard await prepareMobileVersions() else { return }
    // Current event upload contracts cannot associate a second rendition. Do not
    // silently transfer originals only or register the mobile MP4 as another item.
    error = MobileVideoPreparationModel.pairedUploadMessage
    status = "Both versions are ready locally. Upload is waiting for paired-video API support."
  }

  // Existing original transport is retained for the backend integration step;
  // the new customer-mobile workflow does not call it.
  func uploadOriginals(client: APIClient) async {
    guard !busy else { return }
    busy = true; canFinish = false; completed = false; error = nil
    uploadedBytes = 0; totalBytes = 0; verifiedCount = 0
    defer { busy = false; activeFileID = nil }
    do {
      let urls = try files()
      names = urls.map(\.lastPathComponent)
      guard !urls.isEmpty else { throw PreparationError.invalid("No MP4 files found.") }
      guard Set(urls.map { $0.lastPathComponent.lowercased() }).count == urls.count else {
        throw PreparationError.invalid("Two videos have the same filename. Give each final export a unique name.")
      }
      var entries: [ConcertUploadFile] = []
      for (index, url) in urls.enumerated() {
        status = "Checking \(index + 1) of \(urls.count): \(url.lastPathComponent)"
        let before = try url.resourceValues(forKeys: [.fileSizeKey, .contentModificationDateKey])
        guard let size = before.fileSize, size > 0, Int64(size) <= 5_368_709_120,
          let modified = before.contentModificationDate, modified.timeIntervalSinceNow < -120 else {
          throw PreparationError.invalid("\(url.lastPathComponent) is empty, still changing, or over the 5 GB single-file upload limit. Wait for export to finish; larger files need the multipart uploader.")
        }
        let checksum = try await Task.detached(priority: .utility) {
          let handle = try FileHandle(forReadingFrom: url); defer { try? handle.close() }
          var hash = SHA256()
          while let chunk = try handle.read(upToCount: 4 * 1024 * 1024), !chunk.isEmpty { hash.update(data: chunk) }
          return hash.finalize().map { String(format: "%02x", $0) }.joined()
        }.value
        let after = try url.resourceValues(forKeys: [.fileSizeKey, .contentModificationDateKey])
        guard before.fileSize == after.fileSize, before.contentModificationDate == after.contentModificationDate else {
          throw PreparationError.invalid("\(url.lastPathComponent) changed while being read. Wait for export to finish.")
        }
        let previous = queue?.files.first { URL(fileURLWithPath: $0.path).resolvingSymlinksInPath().path == url.path && $0.checksum == checksum && $0.size == Int64(size) }
        entries.append(ConcertUploadFile(id: previous?.id ?? UUID().uuidString.lowercased(), path: url.path,
          name: url.lastPathComponent, size: Int64(size), modified: modified, checksum: checksum))
      }
      let same = queue?.files.map(\.id) == entries.map(\.id)
      if !same {
        entries = entries.map { ConcertUploadFile(id: UUID().uuidString.lowercased(), path: $0.path,
          name: $0.name, size: $0.size, modified: $0.modified, checksum: $0.checksum) }
      }
      let next = ConcertUploadQueue(id: same ? queue!.id : UUID().uuidString.lowercased(), files: entries)
      queue = next
      totalBytes = entries.reduce(0) { $0 + $1.size }
      UserDefaults.standard.set(try JSONEncoder().encode(next), forKey: queueKey)
      let body: [String: Any] = ["batch_uuid": next.id, "files": entries.map {
        ["file_uuid": $0.id, "file_name": $0.name, "byte_count": $0.size, "sha256": $0.checksum] as [String: Any]
      }]
      // A changed queue uses fresh identities; completed files are re-used by the server checksum.
      let data = try await client.request(endpoint, jsonBody: JSONSerialization.data(withJSONObject: body))
      let summary = try ProgrammeCoding.decoder().decode(APIEnvelope<ConcertUploadSummary>.self, from: data).data
      guard summary.batchUuid == next.id, summary.queued == entries.count,
        summary.verified >= 0, summary.verified <= entries.count else {
        throw PreparationError.invalid("The server upload summary does not match this concert queue.")
      }
      if summary.completedAt != nil {
        completed = true; uploadedBytes = totalBytes; verifiedCount = entries.count
        status = "Upload complete — all \(entries.count) videos verified. Tracker updated; videos stay private for studio review."
        return
      }
      var acknowledgedBytes: Int64 = 0
      for (index, file) in entries.enumerated() {
        activeFileID = file.id
        let address = try await client.decode(ConcertUploadAddress.self,
          path: "\(endpoint)/\(next.id)/files/\(file.id)/address", body: [:]).data
        if !address.verified {
          guard let upload = address.upload else { throw PreparationError.invalid("Missing upload address.") }
          status = "Uploading \(index + 1) of \(entries.count): \(file.name)"
          let previousBytes = acknowledgedBytes
          try await client.uploadPresigned(upload.url, headers: upload.headers, from: URL(fileURLWithPath: file.path)) { [weak self] sent, _ in
            Task { @MainActor in
              guard let self, self.busy, !self.completed, self.activeFileID == file.id else { return }
              self.uploadedBytes = max(self.uploadedBytes, previousBytes + min(sent, file.size))
            }
          }
          status = "Verifying \(index + 1) of \(entries.count): \(file.name)"
          _ = try await client.request("\(endpoint)/\(next.id)/files/\(file.id)/verify", body: [:])
        }
        acknowledgedBytes += file.size
        uploadedBytes = acknowledgedBytes; verifiedCount = index + 1
        status = "\(index + 1) of \(entries.count) videos verified."
      }
      canFinish = true
      status = "All videos verified. Recording automatic completion…"
      try await completeQueue(client: client)
    } catch {
      self.error = error.localizedDescription
      status = canFinish ? "Videos verified, but completion needs retrying. No files need retransferring." : "Upload paused. Click Upload / Resume to retry safely."
    }
  }

  func finish(client: APIClient) async {
    guard !busy, canFinish, queue != nil else { return }
    busy = true; error = nil; defer { busy = false }
    do {
      try await completeQueue(client: client)
    } catch { self.error = error.localizedDescription }
  }

  private func completeQueue(client: APIClient) async throws {
      guard let queue else { throw PreparationError.invalid("Upload the concert queue first.") }
      let urls = try files()
      guard urls.map(\.path) == queue.files.map(\.path) else {
        canFinish = false; throw PreparationError.invalid("The folder contents changed. Upload the current queue before finishing.")
      }
      for file in queue.files {
        let values = try URL(fileURLWithPath: file.path).resourceValues(forKeys: [.fileSizeKey, .contentModificationDateKey])
        guard Int64(values.fileSize ?? 0) == file.size, values.contentModificationDate == file.modified else {
          canFinish = false; throw PreparationError.invalid("A video changed. Upload the current queue before finishing.")
        }
      }
      _ = try await client.request("\(endpoint)/\(queue.id)/complete", body: ["all_items_included": "1"])
      canFinish = false
      completed = true; uploadedBytes = totalBytes; verifiedCount = queue.files.count
      status = "Upload complete — all \(queue.files.count) videos verified. Tracker updated; videos stay private for studio review."
  }
}

struct ConcertVideoUploadView: View {
  @StateObject private var video: ConcertVideoUploadModel
  let eventName: String
  let studioName: String?
  let eventDate: String?
  let close: () -> Void
  let upload: (ConcertVideoUploadModel) async -> Void
  let finish: (ConcertVideoUploadModel) async -> Void

  init(eventUuid: String, eventName: String, studioName: String? = nil, eventDate: String? = nil, close: @escaping () -> Void,
       upload: @escaping (ConcertVideoUploadModel) async -> Void,
       finish: @escaping (ConcertVideoUploadModel) async -> Void) {
    _video = StateObject(wrappedValue: ConcertVideoUploadModel(eventUuid: eventUuid))
    self.eventName = eventName; self.studioName = studioName; self.eventDate = eventDate
    self.close = close; self.upload = upload; self.finish = finish
  }
  var body: some View {
    VStack(alignment: .leading, spacing: 16) {
      HStack { Button("Back", action: close).disabled(video.busy); Text(eventName).font(.title2.bold()); Spacer() }
      Text("Edited concert videos").font(.title.bold())
      VStack(alignment: .leading, spacing: 6) {
        Text(studioName ?? "Studio details unavailable — refresh the event list online").font(.headline)
        Text(eventName).font(.title2.bold())
        if let eventDate { Text(eventDate).foregroundStyle(.secondary) }
      }.padding(14).frame(maxWidth: .infinity, alignment: .leading)
        .background(Color.blue.opacity(0.08), in: RoundedRectangle(cornerRadius: 10))
      Text("Upload the complete set of final MP4 exports. Approved studio videos/slideshows are added separately using the 3.4 settings. Admin or the assigned editor can upload. The app prepares a separate 720p mobile MP4 locally. Uploading both versions needs the paired-video API update; originals are not transferred alone. Preparation does not release the concert.").foregroundStyle(.secondary)
      HStack {
        Text(video.source?.path ?? "Choose a final exports folder").lineLimit(2); Spacer()
        Button("Choose Folder…") { Task { await video.chooseSource() } }.disabled(video.busy)
        Button("Refresh") { video.scan() }.disabled(video.busy || video.source == nil)
      }
      MobileVideoPreparationPanel(model: video.mobilePreparation, busy: video.busy,
        hasSource: video.source != nil, prepare: { await video.prepareMobileVersions() })
      List(video.names, id: \.self) { Text($0) }
      if video.totalBytes > 0 {
        ProgressView(value: Double(video.percent), total: 100)
        Text("\(video.percent)% overall · \(video.verifiedCount) of \(video.names.count) videos verified").monospacedDigit()
      }
      if video.completed {
        Label(video.status, systemImage: "checkmark.circle.fill").font(.headline).foregroundStyle(.green)
          .padding(14).frame(maxWidth: .infinity, alignment: .leading)
          .background(Color.green.opacity(0.1), in: RoundedRectangle(cornerRadius: 10))
      } else { Text(video.status).textSelection(.enabled) }
      if let error = video.error { Text(error).foregroundStyle(.red).textSelection(.enabled) }
      HStack {
        if video.busy { ProgressView() }
        Spacer()
        if video.canFinish {
          Button("Retry completion") { Task { await finish(video) } }.disabled(video.busy)
        }
        Button("Prepare & Upload Both") { Task { await upload(video) } }.disabled(video.busy || video.names.isEmpty || video.completed)
        Button("Done", action: close).buttonStyle(.borderedProminent).disabled(video.busy || !video.completed)
      }
    }.padding(24)
    .onDisappear { video.stopAccess() }
  }
}
