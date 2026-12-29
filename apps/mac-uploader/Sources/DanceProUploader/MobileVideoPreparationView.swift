import AVKit
import AppKit
import PreparationCore
import SwiftUI

@MainActor
final class MobileVideoPreparationModel: ObservableObject {
  static let pairedUploadMessage =
    "The server upload API currently accepts originals only. Paired original/mobile uploads must be enabled in the backend project. The prepared mobile files and originals are safe on this Mac; neither has been uploaded by this action."
  @Published private(set) var prepared: [PreparedMobileVideo] = []
  @Published private(set) var progress: Double = 0
  let profile: MobileVideoEncodingProfile
  @Published private(set) var status: String
  @Published private(set) var busy = false
  @Published private(set) var error: String?
  private let preparer: MobileVideoPreparer
  private var task: Task<Void, Error>?
  private var generation = UUID()
  private var currentIndex = 0

  init(preparer: MobileVideoPreparer = MobileVideoPreparer()) {
    self.preparer = preparer
    self.profile = preparer.profile
    self.status = preparer.profile.instructions
  }

  func prepare(_ files: [URL], in folder: URL) async throws {
    guard !busy else { return }
    guard !files.isEmpty else {
      throw PreparationError.invalid("Choose a folder containing finished videos first.")
    }
    busy = true
    prepared = []
    progress = 0
    error = nil
    generation = UUID()
    let operation = generation
    let count = files.count
    task = Task { [self] in
      for (index, file) in files.enumerated() {
        try Task.checkCancellation()
        currentIndex = index
        status = "Checking \(index + 1) of \(count): \(file.lastPathComponent)"
        let ready = try await preparer.prepare(file, in: folder) { [weak self] phase in
          Task { @MainActor in
            guard let self, self.busy, self.generation == operation, self.currentIndex == index
            else { return }
            let part: Double
            switch phase {
            case .checking:
              part = 0
              self.status = "Checking \(index + 1) of \(count): \(file.lastPathComponent)"
            case .converting(let value):
              part = 0.1 + 0.8 * value
              self.status =
                "Preparing mobile video \(index + 1) of \(count): \(file.lastPathComponent) · \(Int(value * 100))%"
            case .verifying:
              part = 0.95
              self.status =
                "Verifying mobile video \(index + 1) of \(count): \(file.lastPathComponent)"
            case .ready: part = 1
            }
            self.progress = max(self.progress, (Double(index) + part) / Double(count))
          }
        }
        prepared.append(ready)
        progress = Double(index + 1) / Double(count)
      }
    }
    defer {
      busy = false
      task = nil
    }
    do {
      try await withTaskCancellationHandler {
        try await task!.value
      } onCancel: {
        Task { @MainActor [weak self] in self?.cancel() }
      }
      generation = UUID()  // invalidate any late progress callbacks
      status =
        "\(prepared.count) mobile video\(prepared.count == 1 ? "" : "s") verified and ready locally. Repeating preparation reuses unchanged files."
    } catch {
      generation = UUID()
      if error is CancellationError {
        status =
          "Preparation cancelled. Originals are unchanged; completed mobile versions are retained."
      } else {
        self.error = error.localizedDescription
        status =
          "Preparation stopped. Fix the issue and prepare again; completed mobile versions will be reused."
      }
      throw error
    }
  }

  func cancel() {
    status = "Cancelling preparation…"
    task?.cancel()
  }

  func invalidateIfSourcesChanged(_ sources: [URL]) {
    guard !busy, !prepared.isEmpty else { return }
    let samePaths = prepared.map { $0.original.localPath }.sorted() == sources.map(\.path).sorted()
    let sameFiles = prepared.allSatisfy { item in
      guard
        let values = try? URL(fileURLWithPath: item.original.localPath).resourceValues(forKeys: [
          .fileSizeKey, .contentModificationDateKey,
        ])
      else { return false }
      return Int64(values.fileSize ?? 0) == item.original.sizeBytes
        && values.contentModificationDate == item.sourceModified
    }
    if !samePaths || !sameFiles {
      prepared = []
      progress = 0
      error = nil
      status =
        "Source files changed. Prepare the current videos; unchanged mobile versions will be reused."
    }
  }
}

struct MobileVideoPreparationPanel: View {
  @ObservedObject var model: MobileVideoPreparationModel
  let busy: Bool
  let hasSource: Bool
  let prepare: () async -> Void
  @State private var preview: PreparedMobileVideo?

  var body: some View {
    VStack(alignment: .leading, spacing: 10) {
      HStack {
        Label("Mobile video versions", systemImage: "iphone.and.arrow.forward").font(.headline)
        Spacer()
        if model.busy {
          Button("Cancel preparation") { model.cancel() }
        } else {
          Button("Prepare Mobile Versions") { Task { await prepare() } }
            .disabled(busy || !hasSource)
        }
      }
      Text(model.status).font(.callout).foregroundStyle(.secondary).textSelection(.enabled)
      if model.busy { ProgressView(value: model.progress) }
      if !model.prepared.isEmpty {
        let originals = model.prepared.reduce(Int64(0)) { $0 + $1.original.sizeBytes }
        let mobiles = model.prepared.reduce(Int64(0)) { $0 + $1.mobile.sizeBytes }
        HStack {
          Text("Originals \(size(originals)) · Mobile \(size(mobiles))").font(.callout)
            .monospacedDigit()
          Spacer()
          Menu("Preview Mobile Video") {
            ForEach(model.prepared) { item in Button(item.original.fileName) { preview = item } }
          }.fixedSize()
          Button("Show Files") {
            NSWorkspace.shared.activateFileViewerSelecting(model.prepared.map(\.folderURL))
          }
        }
        let saving = Int((1 - Double(mobiles) / Double(originals)) * 100)
        Text("\(saving)% smaller · \(model.profile.detailLabel) · source frame rate retained")
          .font(.caption).foregroundStyle(.secondary)
        Text(model.profile.reviewNote)
          .font(.caption).foregroundStyle(.secondary)
      }
      if let error = model.error { Text(error).foregroundStyle(.red).textSelection(.enabled) }
      Text(
        "Both-version uploads need the paired-video API update. Preparation works offline; a mobile file is never uploaded as an extra performance."
      )
      .font(.caption).foregroundStyle(.secondary)
    }
    .padding(14)
    .background(Color.blue.opacity(0.06), in: RoundedRectangle(cornerRadius: 10))
    .sheet(item: $preview) { MobileVideoPreview(item: $0) }
  }

  private func size(_ value: Int64) -> String {
    ByteCountFormatter.string(fromByteCount: value, countStyle: .file)
  }
}

private struct MobileVideoPreview: View {
  let item: PreparedMobileVideo
  @State private var player: AVPlayer
  @Environment(\.dismiss) private var dismiss

  init(item: PreparedMobileVideo) {
    self.item = item
    _player = State(initialValue: AVPlayer(url: item.mobileURL))
  }

  var body: some View {
    VStack(alignment: .leading, spacing: 12) {
      HStack {
        Text(item.original.fileName).font(.headline)
        Spacer()
        Button("Done") { dismiss() }.buttonStyle(.borderedProminent)
      }
      Text(
        "Mobile preview · \(item.mobileInfo.width) × \(item.mobileInfo.height) · \(ByteCountFormatter.string(fromByteCount: item.mobile.sizeBytes, countStyle: .file))"
      )
      .foregroundStyle(.secondary)
      NativeMobileVideoPreview(player: player)
    }.padding(20).frame(width: 820, height: 560)
      .onAppear { player.play() }.onDisappear { player.pause() }
  }
}

private struct NativeMobileVideoPreview: NSViewRepresentable {
  let player: AVPlayer

  func makeNSView(context: Context) -> AVPlayerView {
    let view = AVPlayerView()
    view.player = player
    view.controlsStyle = .inline
    view.showsFullScreenToggleButton = true
    view.videoGravity = .resizeAspect
    return view
  }

  func updateNSView(_ view: AVPlayerView, context: Context) {
    if view.player !== player { view.player = player }
  }

  static func dismantleNSView(_ view: AVPlayerView, coordinator: ()) {
    view.player?.pause()
    view.player = nil
  }
}
