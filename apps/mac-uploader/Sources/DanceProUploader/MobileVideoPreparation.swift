@preconcurrency import AVFoundation
import CryptoKit
import Foundation
import PreparationCore

struct PreparedVideoFile: Codable, Sendable {
  let kind: String
  let localPath: String
  let fileName: String
  let sizeBytes: Int64
  let sha256: String
  let checksumSha256: String
  let contentType: String
}

struct MobileVideoInfo: Codable, Sendable {
  let durationSeconds: Double
  let width: Int
  let height: Int
  let frameRate: Float
  let hasAudio: Bool
}

struct PreparedMobileVideo: Codable, Sendable, Identifiable {
  let schemaVersion: Int
  let profile: String
  let id: String
  let sourceModified: Date
  let original: PreparedVideoFile
  let mobile: PreparedVideoFile
  let sourceInfo: MobileVideoInfo
  let mobileInfo: MobileVideoInfo
  let preparedAt: Date

  var mobileURL: URL { URL(fileURLWithPath: mobile.localPath) }
  var folderURL: URL { mobileURL.deletingLastPathComponent().deletingLastPathComponent() }
}

enum MobileVideoPreparationProgress: Sendable {
  case checking
  case converting(Double)
  case verifying, ready
}

protocol MobileVideoEncoding: Sendable {
  func encode(
    source: URL, destination: URL,
    progress: @escaping @Sendable (Double) -> Void) async throws
}

/// AVFoundation owns the encoding worker. This wrapper permits cancellation and
/// progress reads from the task without transferring a mutable session to actors.
private final class VideoExport: @unchecked Sendable {
  let session: AVAssetExportSession
  private let lock = NSLock()
  private var cancellationRequested = false
  init(_ session: AVAssetExportSession) { self.session = session }
  var wasCancelled: Bool { lock.withLock { cancellationRequested } }
  func cancel() {
    lock.withLock { cancellationRequested = true }
    session.cancelExport()
  }
}

enum MobileVideoEncodingProfile: String, Sendable {
  case competition = "apple-h264-aac-half-size-adaptive-v3"
  case concert = "apple-h264-aac-half-size-concert-720-v4"

  var instructions: String {
    switch self {
    case .competition:
      "Prepare a mobile MP4 at least 50% smaller. Resolution adapts to the source; originals stay unchanged."
    case .concert:
      "Prepare a concert MP4 at least 50% smaller, keeping 720p detail where the source allows. Originals stay unchanged."
    }
  }

  var detailLabel: String {
    self == .concert ? "720p concert detail" : "up to 720p"
  }

  var reviewNote: String {
    self == .concert
      ? "Concerts keep 720p detail where available; smaller sources are not upscaled. Review dancers and movement before uploading."
      : "Already compressed sources may use a lower resolution. Check the previews before uploading."
  }
}

struct NativeMobileVideoEncoder: MobileVideoEncoding {
  let profile: MobileVideoEncodingProfile
  init(profile: MobileVideoEncodingProfile = .competition) { self.profile = profile }

  func encode(
    source: URL, destination: URL,
    progress: @escaping @Sendable (Double) -> Void
  ) async throws {
    let asset = AVURLAsset(url: source)
    let duration = try await asset.load(.duration).seconds
    let sourceSize = try source.resourceValues(forKeys: [.fileSizeKey]).fileSize ?? 0
    guard duration.isFinite, duration > 0, sourceSize > 0 else {
      throw PreparationError.invalid("Use a nonempty finished video with a valid duration.")
    }
    let budget = MobileVideoSizePolicy.byteLimit(sourceBytes: Int64(sourceSize), duration: duration)
    guard budget > 0 else {
      throw PreparationError.invalid(
        "This source is too small to make a valid mobile video at half its size.")
    }
    let averageRate = Double(budget) * 8 / duration
    // Use fewer pixels when the original is already compressed; retain its
    // frame rate instead of silently discarding motion to meet the byte target.
    let preset =
      profile == .concert
      ? AVAssetExportPreset1280x720
      : averageRate < 800_000
        ? AVAssetExportPreset640x480
        : averageRate < 1_500_000
          ? AVAssetExportPreset960x540
          : AVAssetExportPreset1280x720
    guard let session = AVAssetExportSession(asset: asset, presetName: preset),
      session.supportedFileTypes.contains(.mp4)
    else {
      throw PreparationError.invalid(
        "This video cannot be converted on this Mac. Export a supported final MP4 from the editor, then prepare it again."
      )
    }
    session.outputURL = destination
    session.outputFileType = .mp4
    session.shouldOptimizeForNetworkUse = true
    if duration >= 2 {
      // Very short clips need container/encoder startup space, rather than a
      // subsecond multi-pass size limit; the same actual-size gate still applies.
      // Leave headroom for AAC/container overhead: the preset can exceed its
      // requested fileLengthLimit. Verify the actual complete output below.
      if profile == .concert {
        // Use more of the byte budget to retain fine concert detail. Actual
        // completed bytes still have to pass the same minimum-saving gate.
        session.fileLengthLimit = Int64(Double(budget) * 0.9)
      } else {
        let hasAudio = !(try await asset.loadTracks(withMediaType: .audio)).isEmpty
        let audioSpace = hasAudio ? Int64(duration * 256_000 / 8) : 0
        let overhead = max(Int64(16 * 1024), budget / 50)
        let videoSpace = budget - audioSpace - overhead
        guard videoSpace > 0 else {
          throw PreparationError.invalid(
            "This original is already too compact to meet the 50% saving target with this audio profile. No mobile copy will be marked ready; review the source quality before choosing another export."
          )
        }
        session.fileLengthLimit = videoSpace
      }
      session.canPerformMultiplePassesOverSourceMediaData = true
    }
    session.directoryForTemporaryFiles = destination.deletingLastPathComponent()
    let worker = VideoExport(session)
    let monitor = Task {
      while !Task.isCancelled {
        progress(Double(worker.session.progress))
        do { try await Task.sleep(for: .milliseconds(400)) } catch { return }
      }
    }
    defer { monitor.cancel() }
    try await withTaskCancellationHandler {
      try Task.checkCancellation()
      try await withCheckedThrowingContinuation {
        (continuation: CheckedContinuation<Void, Error>) in
        worker.session.exportAsynchronously {
          switch worker.session.status {
          case .completed: continuation.resume()
          case .cancelled:
            continuation.resume(
              throwing: worker.wasCancelled
                ? CancellationError()
                : worker.session.error
                  ?? PreparationError.invalid(
                    "The encoder stopped before completing the mobile video. The original has not been changed."
                  ))
          default:
            continuation.resume(
              throwing: worker.session.error
                ?? PreparationError.invalid(
                  "Mobile video conversion failed. The original has not been changed."))
          }
        }
        if Task.isCancelled { worker.cancel() }
      }
      try Task.checkCancellation()
    } onCancel: {
      worker.cancel()
    }
    let actual = try destination.resourceValues(forKeys: [.fileSizeKey]).fileSize ?? 0
    try MobileVideoSizePolicy.verify(
      sourceBytes: Int64(sourceSize), duration: duration, mobileBytes: Int64(actual))
    progress(1)
  }
}

/// Both fresh and cached bytes must meet the product's minimum saving. No
/// short-clip allowance or already-compact exception can silently bypass it.
enum MobileVideoSizePolicy {
  static func byteLimit(sourceBytes: Int64, duration: Double) -> Int64 {
    min(sourceBytes / 2, Int64(min(Double(Int64.max / 2), duration * 3_000_000 / 8)))
  }

  static func verify(sourceBytes: Int64, duration: Double, mobileBytes: Int64) throws {
    guard mobileBytes > 0, mobileBytes <= byteLimit(sourceBytes: sourceBytes, duration: duration)
    else {
      throw PreparationError.invalid(
        "The mobile video did not meet the minimum 50% saving and size budget. It will not be marked ready. The original is unchanged; review the source quality before choosing another export."
      )
    }
  }
}

/// A durable, immutable local package, separate from captured/exported originals.
/// No API requests, credentials, publication or server success are involved here.
actor MobileVideoPreparer {
  let profile: MobileVideoEncodingProfile
  static let directoryName = ".dancepro-mobile-videos"
  private let encoder: any MobileVideoEncoding

  init(
    profile: MobileVideoEncodingProfile = .competition, encoder: (any MobileVideoEncoding)? = nil
  ) {
    self.profile = profile
    self.encoder = encoder ?? NativeMobileVideoEncoder(profile: profile)
  }

  func prepare(
    _ source: URL, in sourceFolder: URL,
    progress: @escaping @Sendable (MobileVideoPreparationProgress) -> Void = { _ in }
  ) async throws -> PreparedMobileVideo {
    try Task.checkCancellation()
    let source = source.standardizedFileURL
    let sourceFolder = sourceFolder.standardizedFileURL
    try safeDirectory(sourceFolder)
    guard source.path.hasPrefix(sourceFolder.path + "/"),
      source.resolvingSymlinksInPath().path == source.path,
      !source.pathComponents.contains(Self.directoryName)
    else {
      throw PreparationError.invalid(
        "The video must be inside the selected source folder, without symbolic links.")
    }
    let before = try stamp(source)
    guard before.modified.timeIntervalSinceNow < -120 else {
      throw PreparationError.invalid(
        "\(source.lastPathComponent) is still being exported or recorded. Wait two minutes after it finishes, then prepare again."
      )
    }
    progress(.checking)
    let sourceHash = try await hash(source)
    try unchanged(source, before)
    let info = try await inspect(source)
    let cache = sourceFolder.appendingPathComponent(Self.directoryName, isDirectory: true)
    try safeDirectory(cache, create: true)
    let pathHash = SHA256.hash(data: Data(source.path.utf8)).prefix(12).map {
      String(format: "%02x", $0)
    }.joined()
    let final = cache.appendingPathComponent(
      "\(profile.rawValue)-\(pathHash)-\(sourceHash.hex)", isDirectory: true)
    if FileManager.default.fileExists(atPath: final.path) {
      let saved = try await reusable(final, source: source, sourceHash: sourceHash, info: info)
      try unchanged(source, before)
      progress(.ready)
      return saved
    }
    try checkSpace(cache, duration: info.durationSeconds)
    let staging = cache.appendingPathComponent(".preparing-\(UUID().uuidString)", isDirectory: true)
    try FileManager.default.createDirectory(at: staging, withIntermediateDirectories: false)
    defer { try? FileManager.default.removeItem(at: staging) }
    let stream = staging.appendingPathComponent("stream", isDirectory: true)
    try FileManager.default.createDirectory(at: stream, withIntermediateDirectories: false)
    let output = stream.appendingPathComponent("fallback.mp4")
    progress(.converting(0))
    try await encoder.encode(source: source, destination: output) { progress(.converting($0)) }
    try Task.checkCancellation()
    try unchanged(source, before)
    progress(.verifying)
    let outputInfo = try await inspect(output, mobile: true)
    try validate(source: info, output: outputInfo)
    let outputStamp = try stamp(output)
    try MobileVideoSizePolicy.verify(
      sourceBytes: before.size, duration: info.durationSeconds, mobileBytes: outputStamp.size)
    try await checkFrames(output, duration: outputInfo.durationSeconds)
    let outputHash = try await hash(output)
    try unchanged(output, outputStamp)
    try unchanged(source, before)
    // Re-read the original before promoting: even a same-size edit must not pair
    // a new source with a rendition made from different bytes.
    guard try await hash(source).hex == sourceHash.hex else {
      throw PreparationError.invalid(
        "The original changed during conversion. Prepare it again after exporting finishes.")
    }
    try unchanged(source, before)
    let ready = PreparedMobileVideo(
      schemaVersion: 1, profile: profile.rawValue,
      id: UUID().uuidString.lowercased(), sourceModified: before.modified,
      original: PreparedVideoFile(
        kind: "original", localPath: source.path,
        fileName: source.lastPathComponent, sizeBytes: before.size,
        sha256: sourceHash.hex, checksumSha256: sourceHash.base64,
        contentType: originalContentType(source)),
      mobile: PreparedVideoFile(
        kind: "mobile_mp4", localPath: final.appendingPathComponent("stream/fallback.mp4").path,
        fileName: "fallback.mp4", sizeBytes: outputStamp.size,
        sha256: outputHash.hex, checksumSha256: outputHash.base64, contentType: "video/mp4"),
      sourceInfo: info, mobileInfo: outputInfo, preparedAt: Date())
    let json = JSONEncoder()
    json.outputFormatting = [.prettyPrinted, .sortedKeys]
    try json.encode(ready).write(
      to: staging.appendingPathComponent("preparation.json"), options: .atomic)
    try Task.checkCancellation()
    try FileManager.default.moveItem(at: staging, to: final)
    progress(.ready)
    return ready
  }

  private func reusable(
    _ directory: URL, source: URL, sourceHash: FileHash,
    info: MobileVideoInfo
  ) async throws -> PreparedMobileVideo {
    try safeDirectory(directory)
    try safeDirectory(directory.appendingPathComponent("stream"))
    let manifest = directory.appendingPathComponent("preparation.json")
    _ = try stamp(manifest)
    let saved = try JSONDecoder().decode(PreparedMobileVideo.self, from: Data(contentsOf: manifest))
    let expected = directory.appendingPathComponent("stream/fallback.mp4")
    let sourceStamp = try stamp(source)
    guard saved.schemaVersion == 1, saved.profile == profile.rawValue,
      UUID(uuidString: saved.id) != nil,
      saved.original.kind == "original", saved.original.localPath == source.path,
      saved.original.fileName == source.lastPathComponent,
      saved.original.sha256 == sourceHash.hex, saved.original.checksumSha256 == sourceHash.base64,
      saved.original.sizeBytes == sourceStamp.size,
      saved.mobile.kind == "mobile_mp4", saved.mobile.localPath == expected.path,
      saved.mobile.contentType == "video/mp4", saved.mobile.fileName == "fallback.mp4",
      saved.mobile.sizeBytes == (try stamp(expected)).size
    else {
      throw damaged(directory)
    }
    let checksum = try await hash(expected)
    guard checksum.hex == saved.mobile.sha256, checksum.base64 == saved.mobile.checksumSha256 else {
      throw damaged(directory)
    }
    let output = try await inspect(expected, mobile: true)
    try validate(source: info, output: output)
    try MobileVideoSizePolicy.verify(
      sourceBytes: sourceStamp.size, duration: info.durationSeconds,
      mobileBytes: saved.mobile.sizeBytes)
    guard saved.mobileInfo.width == output.width, saved.mobileInfo.height == output.height,
      saved.mobileInfo.hasAudio == output.hasAudio,
      abs(saved.mobileInfo.durationSeconds - output.durationSeconds) < 0.01,
      abs(saved.mobileInfo.frameRate - output.frameRate) < 0.01
    else { throw damaged(directory) }
    try await checkFrames(expected, duration: output.durationSeconds)
    return saved
  }

  private func damaged(_ directory: URL) -> PreparationError {
    .invalid(
      "The generated mobile package did not pass verification. The original is safe. Inspect this generated folder before preparing again: \(directory.path)"
    )
  }

  private struct Stamp: Equatable {
    let size: Int64
    let modified: Date
  }
  private func stamp(_ url: URL) throws -> Stamp {
    let values = try url.resourceValues(forKeys: [
      .isRegularFileKey, .isSymbolicLinkKey, .fileSizeKey, .contentModificationDateKey,
    ])
    guard values.isRegularFile == true, values.isSymbolicLink != true,
      let size = values.fileSize, size > 0, let modified = values.contentModificationDate
    else {
      throw PreparationError.invalid(
        "A video or generated package file is empty, missing, or a symbolic link: \(url.lastPathComponent)"
      )
    }
    return Stamp(size: Int64(size), modified: modified)
  }

  private func unchanged(_ source: URL, _ before: Stamp) throws {
    guard try stamp(source) == before else {
      throw PreparationError.invalid(
        "\(source.lastPathComponent) changed while being prepared. Wait for export to finish, then retry."
      )
    }
  }

  private func safeDirectory(_ directory: URL, create: Bool = false) throws {
    if create, !FileManager.default.fileExists(atPath: directory.path) {
      try FileManager.default.createDirectory(at: directory, withIntermediateDirectories: false)
    }
    let values = try directory.resourceValues(forKeys: [.isDirectoryKey, .isSymbolicLinkKey])
    guard values.isDirectory == true, values.isSymbolicLink != true,
      directory.resolvingSymlinksInPath().path == directory.path
    else {
      throw PreparationError.invalid(
        "The video preparation folder is missing or contains a symbolic link.")
    }
  }

  private func checkSpace(_ directory: URL, duration: Double) throws {
    // Conservative working-space estimate, not a promised output bitrate/size.
    let needed = max(256 * 1024 * 1024, duration * 1_000_000 + 256 * 1024 * 1024)
    if let available = try directory.resourceValues(forKeys: [
      .volumeAvailableCapacityForImportantUsageKey
    ]).volumeAvailableCapacityForImportantUsage,
      Double(available) < needed
    {
      throw PreparationError.invalid(
        "Not enough working space on the source disk to prepare this video. Free approximately \(ByteCountFormatter.string(fromByteCount: Int64(needed), countStyle: .file)), then retry."
      )
    }
  }

  private func originalContentType(_ source: URL) -> String {
    switch source.pathExtension.lowercased() {
    case "mp4", "m4v": "video/mp4"
    case "mov": "video/quicktime"
    case "mxf": "application/mxf"
    default: "application/octet-stream"
    }
  }

  private struct FileHash: Sendable {
    let hex: String
    let base64: String
  }
  private func hash(_ url: URL) async throws -> FileHash {
    let worker = Task.detached(priority: .utility) {
      let handle = try FileHandle(forReadingFrom: url)
      defer { try? handle.close() }
      var hash = SHA256()
      while let chunk = try handle.read(upToCount: 4 * 1024 * 1024), !chunk.isEmpty {
        try Task.checkCancellation()
        hash.update(data: chunk)
      }
      try Task.checkCancellation()
      let digest = hash.finalize()
      return FileHash(
        hex: digest.map { String(format: "%02x", $0) }.joined(),
        base64: Data(digest).base64EncodedString())
    }
    return try await withTaskCancellationHandler {
      try await worker.value
    } onCancel: {
      worker.cancel()
    }
  }

  private func inspect(_ url: URL, mobile: Bool = false) async throws -> MobileVideoInfo {
    let asset = AVURLAsset(url: url)
    guard try await asset.load(.isPlayable) else {
      throw PreparationError.invalid(
        "\(url.lastPathComponent) is not a playable video on this Mac.")
    }
    let duration = try await asset.load(.duration).seconds
    let videos = try await asset.loadTracks(withMediaType: .video)
    let audio = try await asset.loadTracks(withMediaType: .audio)
    guard duration.isFinite, duration > 0, videos.count == 1, let video = videos.first else {
      throw PreparationError.invalid(
        "Use a finished export with one video track and a valid duration.")
    }
    let size = try await video.load(.naturalSize)
    let transform = try await video.load(.preferredTransform)
    let displayed = CGRect(origin: .zero, size: size).applying(transform).size
    let width = Int(abs(displayed.width).rounded())
    let height = Int(abs(displayed.height).rounded())
    let rate = try await video.load(.nominalFrameRate)
    guard width > 0, height > 0, rate.isFinite, rate > 0 else {
      throw PreparationError.invalid("The video has invalid dimensions or frame rate.")
    }
    if mobile {
      let formats = try await video.load(.formatDescriptions)
      guard
        formats.allSatisfy({ CMFormatDescriptionGetMediaSubType($0) == kCMVideoCodecType_H264 }),
        !formats.isEmpty, max(width, height) <= 1280, min(width, height) <= 720
      else {
        throw PreparationError.invalid(
          "The mobile output is not a verified H.264 video at 720p or smaller.")
      }
      for track in audio {
        let descriptions = try await track.load(.formatDescriptions)
        guard !descriptions.isEmpty,
          descriptions.allSatisfy({ CMFormatDescriptionGetMediaSubType($0) == kAudioFormatMPEG4AAC }
          )
        else {
          throw PreparationError.invalid("The mobile output does not contain compatible AAC audio.")
        }
      }
    }
    return MobileVideoInfo(
      durationSeconds: duration, width: width, height: height, frameRate: rate,
      hasAudio: !audio.isEmpty)
  }

  private func validate(source: MobileVideoInfo, output: MobileVideoInfo) throws {
    if profile == .concert {
      let longer = Double(max(source.width, source.height))
      let shorter = Double(min(source.width, source.height))
      let scale = min(1, min(1280 / longer, 720 / shorter))
      guard Double(output.width) >= Double(source.width) * scale - 2,
        Double(output.height) >= Double(source.height) * scale - 2
      else {
        throw PreparationError.invalid(
          "The mobile concert lost too much detail. Concerts keep 720p where the source allows; a lower-resolution copy will not be marked ready."
        )
      }
    }
    let tolerance = max(0.25, 2 / Double(source.frameRate))
    guard abs(source.durationSeconds - output.durationSeconds) <= tolerance,
      source.hasAudio == output.hasAudio,
      abs(source.frameRate - output.frameRate) <= max(0.1, source.frameRate * 0.01),
      output.width <= source.width + 2,
      output.height <= source.height + 2,
      abs(
        Double(source.width) / Double(source.height) - Double(output.width) / Double(output.height))
        < 0.03
    else {
      throw PreparationError.invalid(
        "The mobile output did not preserve the original duration, frame rate, sound, orientation or proportions. The original has not been changed."
      )
    }
  }

  private func checkFrames(_ url: URL, duration: Double) async throws {
    let images = AVAssetImageGenerator(asset: AVURLAsset(url: url))
    images.appliesPreferredTrackTransform = true
    images.maximumSize = CGSize(width: 256, height: 256)
    for seconds in [0.0, duration / 2, max(0, duration - 0.15)] {
      try Task.checkCancellation()
      _ = try await images.image(at: CMTime(seconds: seconds, preferredTimescale: 600))
    }
  }
}
