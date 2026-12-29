@preconcurrency import AVFoundation
import CryptoKit
import XCTest

@testable import DanceProUploader
@testable import PreparationCore

@MainActor
final class MobileVideoPreparationTests: XCTestCase {
  func testNativeConversionPreservesSoundOrientationAndOriginalThenReusesPackage() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(
      root: root, width: 1920, height: 1080, rotated: true, audio: true, proRes: true)
    let original = try Data(contentsOf: source)
    let attributes = try source.resourceValues(forKeys: [.contentModificationDateKey])
    let encoder = CountingEncoder()
    let preparer = MobileVideoPreparer(encoder: encoder)
    let first = try await preparer.prepare(source, in: root)
    XCTAssertEqual(first.mobileInfo.width, 720)
    XCTAssertEqual(first.mobileInfo.height, 1280)
    XCTAssertTrue(first.mobileInfo.hasAudio)
    XCTAssertEqual(
      first.mobileInfo.durationSeconds, first.sourceInfo.durationSeconds, accuracy: 0.1)
    XCTAssertLessThanOrEqual(first.mobile.sizeBytes, first.original.sizeBytes / 2)
    XCTAssertEqual(first.mobile.contentType, "video/mp4")
    XCTAssertEqual(first.original.contentType, "video/quicktime")
    XCTAssertEqual(first.mobileURL.lastPathComponent, "fallback.mp4")
    let bytes = try Data(contentsOf: first.mobileURL)
    XCTAssertEqual(
      Data(SHA256.hash(data: bytes)).base64EncodedString(), first.mobile.checksumSha256)
    XCTAssertNotEqual(first.mobile.sha256, first.original.sha256)
    let second = try await preparer.prepare(source, in: root)
    XCTAssertEqual(first.id, second.id)
    XCTAssertEqual(first.mobile.localPath, second.mobile.localPath)
    XCTAssertEqual(encoder.count, 1)
    XCTAssertEqual(try Data(contentsOf: source), original)
    XCTAssertEqual(
      try source.resourceValues(forKeys: [.contentModificationDateKey]).contentModificationDate,
      attributes.contentModificationDate)
    XCTAssertTrue(
      FileManager.default.fileExists(
        atPath: first.folderURL.appendingPathComponent("preparation.json").path))
  }

  func testConcertKeeps720pDetailAndSeparateCacheFromApprovedAdaptiveProfile() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(
      root: root, width: 1280, height: 720,
      frameCount: 90, paddingBytes: 600 * 1024)
    let adaptive = MobileVideoPreparer()
    let concert = MobileVideoPreparer(profile: .concert)
    let lower = try await adaptive.prepare(source, in: root)
    let detailed = try await concert.prepare(source, in: root)
    XCTAssertEqual(lower.mobileInfo.width, 960)
    XCTAssertEqual(lower.mobileInfo.height, 540)
    XCTAssertEqual(detailed.mobileInfo.width, 1280)
    XCTAssertEqual(detailed.mobileInfo.height, 720)
    XCTAssertEqual(detailed.mobileInfo.frameRate, 30, accuracy: 0.1)
    XCTAssertLessThanOrEqual(detailed.mobile.sizeBytes, detailed.original.sizeBytes / 2)
    XCTAssertNotEqual(lower.id, detailed.id)
    XCTAssertNotEqual(lower.mobileURL, detailed.mobileURL)
    XCTAssertEqual(lower.profile, MobileVideoEncodingProfile.competition.rawValue)
    XCTAssertEqual(detailed.profile, MobileVideoEncodingProfile.concert.rawValue)
    let againLower = try await adaptive.prepare(source, in: root)
    let againConcert = try await concert.prepare(source, in: root)
    XCTAssertEqual(againLower.id, lower.id)
    XCTAssertEqual(againConcert.id, detailed.id)
  }

  func testConcertRejectsFreshLowerResolutionEvenWhenSizeAndFormatPass() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(
      root: root, width: 1280, height: 720,
      frameCount: 90, paddingBytes: 600 * 1024)
    let lower = try await MobileVideoPreparer().prepare(source, in: root)
    do {
      _ = try await MobileVideoPreparer(
        profile: .concert,
        encoder: SuppliedEncoder(output: lower.mobileURL)
      ).prepare(source, in: root)
      XCTFail("Concert readiness must independently enforce its detail profile")
    } catch { XCTAssertTrue(error.localizedDescription.contains("concert lost too much detail")) }
    XCTAssertTrue(FileManager.default.fileExists(atPath: lower.mobileURL.path))
  }

  func testConcertRejectsCachedLowerResolutionWithConsistentSizeChecksumAndMetadata() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(
      root: root, width: 1280, height: 720,
      frameCount: 90, paddingBytes: 600 * 1024)
    let lower = try await MobileVideoPreparer().prepare(source, in: root)
    let preparer = MobileVideoPreparer(profile: .concert)
    let detailed = try await preparer.prepare(source, in: root)
    try Data(contentsOf: lower.mobileURL).write(to: detailed.mobileURL)
    let manifest = detailed.folderURL.appendingPathComponent("preparation.json")
    var json = try XCTUnwrap(
      JSONSerialization.jsonObject(with: Data(contentsOf: manifest)) as? [String: Any])
    var mobile = try XCTUnwrap(json["mobile"] as? [String: Any])
    mobile["sizeBytes"] = lower.mobile.sizeBytes
    mobile["sha256"] = lower.mobile.sha256
    mobile["checksumSha256"] = lower.mobile.checksumSha256
    json["mobile"] = mobile
    json["mobileInfo"] = try JSONSerialization.jsonObject(
      with: JSONEncoder().encode(lower.mobileInfo))
    try JSONSerialization.data(withJSONObject: json).write(to: manifest)
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("An old low-detail file must not become a verified concert copy through cache reuse")
    } catch { XCTAssertTrue(error.localizedDescription.contains("concert lost too much detail")) }
  }

  func testVerySmallClipCannotBypassMinimumSavingWithStartupAllowance() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root, padding: false)
    do {
      _ = try await MobileVideoPreparer().prepare(source, in: root)
      XCTFail("A tiny file must not bypass the saving requirement")
    } catch { XCTAssertTrue(error.localizedDescription.contains("50%")) }
    XCTAssertEqual(
      try FileManager.default.contentsOfDirectory(
        atPath: root.appendingPathComponent(MobileVideoPreparer.directoryName).path), [])
  }

  func testFreshOversizedVideoCannotBePromotedEvenWithInjectedEncoder() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    do {
      _ = try await MobileVideoPreparer(encoder: SuppliedEncoder(output: source))
        .prepare(source, in: root)
      XCTFail("The preparer must verify actual bytes independently of the encoder")
    } catch { XCTAssertTrue(error.localizedDescription.contains("50%")) }
    XCTAssertEqual(
      try FileManager.default.contentsOfDirectory(
        atPath: root.appendingPathComponent(MobileVideoPreparer.directoryName).path), [])
  }

  func testCachedVideoCannotBypassHalfSizeGateWithConsistentChecksumAndManifest() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let encoder = CountingEncoder()
    let preparer = MobileVideoPreparer(encoder: encoder)
    let ready = try await preparer.prepare(source, in: root)
    let original = try Data(contentsOf: source)
    try original.write(to: ready.mobileURL)
    let manifest = ready.folderURL.appendingPathComponent("preparation.json")
    var json = try XCTUnwrap(
      JSONSerialization.jsonObject(with: Data(contentsOf: manifest)) as? [String: Any])
    var mobile = try XCTUnwrap(json["mobile"] as? [String: Any])
    mobile["sizeBytes"] = original.count
    mobile["sha256"] = ready.original.sha256
    mobile["checksumSha256"] = ready.original.checksumSha256
    json["mobile"] = mobile
    try JSONSerialization.data(withJSONObject: json).write(to: manifest)
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("Cached outputs need the same minimum saving as newly encoded files")
    } catch { XCTAssertTrue(error.localizedDescription.contains("50%")) }
    XCTAssertEqual(encoder.count, 1)
    XCTAssertEqual(try Data(contentsOf: source), original)
  }

  func testHighMotion50FPSExportMeetsActualSizeBudgetWithoutDroppingFrameRate() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(
      root: root, width: 1920, height: 1080,
      frameCount: 100, frameRate: 50, detailed: true)
    let result = try await MobileVideoPreparer().prepare(source, in: root)
    XCTAssertEqual(result.mobileInfo.width, 1280)
    XCTAssertEqual(result.mobileInfo.height, 720)
    XCTAssertEqual(result.mobileInfo.frameRate, 50, accuracy: 0.1)
    XCTAssertEqual(result.mobileInfo.durationSeconds, 2, accuracy: 0.1)
    let outputFrames = try await encodedFrames(result.mobileURL)
    XCTAssertEqual(outputFrames.count, 100, "Keep all original motion frames")
    XCTAssertLessThanOrEqual(result.mobile.sizeBytes, 750_000)
    XCTAssertLessThanOrEqual(result.mobile.sizeBytes, result.original.sizeBytes / 2)
  }

  func testDroppedFrameRateCannotPromoteMobilePackage() async throws {
    let root = try directory()
    let other = try directory()
    defer {
      try? FileManager.default.removeItem(at: root)
      try? FileManager.default.removeItem(at: other)
    }
    let source = try await video(root: root)
    let slower = try await video(root: other, frameCount: 5, frameRate: 10)
    do {
      _ = try await MobileVideoPreparer(encoder: SuppliedEncoder(output: slower))
        .prepare(source, in: root)
      XCTFail("A conversion must not silently discard source frame rate")
    } catch { XCTAssertTrue(error.localizedDescription.contains("frame rate")) }
    XCTAssertEqual(
      try FileManager.default.contentsOfDirectory(
        atPath: root.appendingPathComponent(MobileVideoPreparer.directoryName).path), [])
  }

  func testCorruptCachedMobileIsRejectedWithoutReplacingFiles() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let original = try Data(contentsOf: source)
    let encoder = TestVideoEncoder()
    let preparer = MobileVideoPreparer(encoder: encoder)
    let saved = try await preparer.prepare(source, in: root)
    let damaged = Data("damaged cache".utf8)
    try damaged.write(to: saved.mobileURL)
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("Corrupt output must not be reused")
    } catch { XCTAssertTrue(error.localizedDescription.contains("verification")) }
    XCTAssertEqual(encoder.count, 1)
    XCTAssertEqual(try Data(contentsOf: saved.mobileURL), damaged)
    XCTAssertEqual(try Data(contentsOf: source), original)
  }

  func testFinishedSourceChangeCreatesNewPackageAndRetainsPreviousCopy() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let encoder = TestVideoEncoder()
    let preparer = MobileVideoPreparer(encoder: encoder)
    let first = try await preparer.prepare(source, in: root)
    // A trailing atom-like payload changes the bytes without changing video content.
    let handle = try FileHandle(forWritingTo: source)
    try handle.seekToEnd()
    try handle.write(contentsOf: Data(repeating: 0, count: 8))
    try handle.close()
    try quiet(source)
    let second = try await preparer.prepare(source, in: root)
    XCTAssertNotEqual(first.id, second.id)
    XCTAssertNotEqual(first.original.sha256, second.original.sha256)
    XCTAssertEqual(encoder.count, 2)
    XCTAssertTrue(FileManager.default.fileExists(atPath: first.mobileURL.path))
  }

  func testChangingSourceDuringConversionCannotPromotePackage() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let preparer = MobileVideoPreparer(encoder: TestVideoEncoder(mutate: true))
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("Changing source must stop preparation")
    } catch { XCTAssertTrue(error.localizedDescription.contains("changed")) }
    let cache = root.appendingPathComponent(MobileVideoPreparer.directoryName)
    XCTAssertEqual(try FileManager.default.contentsOfDirectory(atPath: cache.path), [])
  }

  func testRecentlyModifiedAndInvalidVideosNeverStartEncoding() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let encoder = TestVideoEncoder()
    let preparer = MobileVideoPreparer(encoder: encoder)
    try FileManager.default.setAttributes([.modificationDate: Date()], ofItemAtPath: source.path)
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("Still exporting")
    } catch { XCTAssertTrue(error.localizedDescription.contains("two minutes")) }
    try Data("not a movie".utf8).write(to: source)
    try quiet(source)
    do {
      _ = try await preparer.prepare(source, in: root)
      XCTFail("Invalid movie")
    } catch {}
    XCTAssertEqual(encoder.count, 0)
    XCTAssertFalse(
      FileManager.default.fileExists(
        atPath: root.appendingPathComponent(MobileVideoPreparer.directoryName).path))
  }

  func testSymbolicLinkCacheCannotWriteOutsideSourceFolder() async throws {
    let root = try directory()
    let elsewhere = try directory()
    defer {
      try? FileManager.default.removeItem(at: root)
      try? FileManager.default.removeItem(at: elsewhere)
    }
    let source = try await video(root: root)
    try FileManager.default.createSymbolicLink(
      at: root.appendingPathComponent(MobileVideoPreparer.directoryName),
      withDestinationURL: elsewhere)
    let encoder = TestVideoEncoder()
    do {
      _ = try await MobileVideoPreparer(encoder: encoder).prepare(source, in: root)
      XCTFail("Unsafe cache")
    } catch { XCTAssertTrue(error.localizedDescription.contains("symbolic link")) }
    XCTAssertEqual(encoder.count, 0)
    XCTAssertEqual(try FileManager.default.contentsOfDirectory(atPath: elsewhere.path), [])
  }

  func testCancellationRemovesOnlyPartialOutputAndKeepsOriginal() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let source = try await video(root: root)
    let original = try Data(contentsOf: source)
    let encoder = TestVideoEncoder(wait: true)
    let preparer = MobileVideoPreparer(encoder: encoder)
    let operation = Task { try await preparer.prepare(source, in: root) }
    for _ in 0..<300 {
      if encoder.count > 0 { break }
      try await Task.sleep(for: .milliseconds(10))
    }
    XCTAssertEqual(encoder.count, 1)
    operation.cancel()
    do {
      _ = try await operation.value
      XCTFail("Cancelled export")
    } catch { XCTAssertTrue(error is CancellationError) }
    XCTAssertEqual(try Data(contentsOf: source), original)
    XCTAssertEqual(
      try FileManager.default.contentsOfDirectory(
        atPath: root.appendingPathComponent(MobileVideoPreparer.directoryName).path), [])
  }

  @MainActor
  func testNewConcertUploadPreparesBeforeRejectingUnsupportedPairedAPIWithoutTransfer() async throws
  {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    _ = try await video(root: root)
    PhotoUploadProtocol.state.configure([:])
    let config = URLSessionConfiguration.ephemeral
    config.protocolClasses = [PhotoUploadProtocol.self]
    let client = try APIClient(
      server: "https://uploads.test", token: "test-token", configuration: config)
    let model = ConcertVideoUploadModel(eventUuid: UUID().uuidString)
    XCTAssertEqual(model.mobilePreparation.profile, .concert)
    model.source = root
    model.scan()
    await model.upload(client: client)
    XCTAssertEqual(model.mobilePreparation.prepared.count, 1)
    XCTAssertNotNil(model.error)
    XCTAssertTrue(model.error?.contains("Paired original/mobile") == true)
    XCTAssertFalse(model.completed)
    XCTAssertFalse(model.canFinish)
    XCTAssertTrue(PhotoUploadProtocol.state.paths().isEmpty)
    model.scan()
    XCTAssertEqual(model.names.count, 1, "Generated MP4 is not scanned as a second performance")
    let first = model.mobilePreparation.prepared.first!.id
    await model.upload(client: client)
    XCTAssertEqual(model.mobilePreparation.prepared.first?.id, first)
    XCTAssertTrue(PhotoUploadProtocol.state.paths().isEmpty)
  }

  func testCompetitionKeepsFilenameMatchingAndDoesNotTransferUnpairedVersions() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let video = try await video(root: root)
    let clip = root.appendingPathComponent("EDC926_07_03.mp4")
    try FileManager.default.moveItem(at: video, to: clip)
    let day = ProgrammeNode(
      uuid: UUID().uuidString.lowercased(), kind: "day", title: "Friday", date: "2026-09-04")
    let section = ProgrammeNode(
      uuid: UUID().uuidString.lowercased(), parentUuid: day.uuid, kind: "section", title: "Jazz",
      number: "07")
    let item = ProgrammeNode(
      uuid: UUID().uuidString.lowercased(), parentUuid: section.uuid, kind: "item",
      title: "Jessica Smith", number: "03")
    let programme = Programme(
      schemaVersion: 1, eventUuid: UUID().uuidString, eventCode: "EDC926", eventName: "EDC",
      eventType: "competition", programmeUuid: UUID().uuidString, revisionUuid: UUID().uuidString,
      version: 1, nodes: [day, section, item])
    let manifest = PreparedEvent(
      server: "https://uploads.test", programme: programme, folders: [], preparedAt: Date(),
      hasPdf: false)
    let model = VideoUploadModel(local: LocalEvent(url: root, manifest: manifest))
    XCTAssertEqual(model.mobilePreparation.profile, .competition)
    model.source = root
    model.scan()
    XCTAssertEqual(model.videos.first?.match.itemUuid, item.uuid)
    PhotoUploadProtocol.state.configure([:])
    let config = URLSessionConfiguration.ephemeral
    config.protocolClasses = [PhotoUploadProtocol.self]
    await model.upload(
      client: try APIClient(
        server: "https://uploads.test", token: "test-token", configuration: config),
      roleUuid: UUID().uuidString)
    XCTAssertEqual(model.mobilePreparation.prepared.count, 1)
    XCTAssertEqual(
      model.mobilePreparation.prepared.first?.original.fileName, clip.lastPathComponent)
    XCTAssertNotNil(model.error)
    XCTAssertTrue(PhotoUploadProtocol.state.paths().isEmpty)
    model.scan()
    XCTAssertEqual(model.videos.count, 1)
    XCTAssertEqual(model.videos.first?.match.itemUuid, item.uuid)
  }

  private func directory() throws -> URL {
    let root = FileManager.default.temporaryDirectory.resolvingSymlinksInPath()
      .appendingPathComponent(UUID().uuidString)
    try FileManager.default.createDirectory(at: root, withIntermediateDirectories: true)
    return root
  }

  private func quiet(_ url: URL) throws {
    try FileManager.default.setAttributes(
      [.modificationDate: Date(timeIntervalSinceNow: -300)], ofItemAtPath: url.path)
  }

  private func video(
    root: URL, width: Int = 320, height: Int = 180,
    rotated: Bool = false, audio: Bool = false, proRes: Bool = false,
    frameCount: Int = 15, frameRate: Int32 = 30, detailed: Bool = false, padding: Bool = true,
    paddingBytes: Int = 2 * 1024 * 1024
  ) async throws -> URL {
    let url = root.appendingPathComponent(proRes ? "Concert.mov" : "Concert.mp4")
    let writer = try AVAssetWriter(outputURL: url, fileType: proRes ? .mov : .mp4)
    let input = AVAssetWriterInput(
      mediaType: .video,
      outputSettings: [
        AVVideoCodecKey: proRes ? AVVideoCodecType.proRes422 : AVVideoCodecType.h264,
        AVVideoWidthKey: width, AVVideoHeightKey: height,
      ])
    if rotated {
      input.transform = CGAffineTransform(a: 0, b: 1, c: -1, d: 0, tx: CGFloat(height), ty: 0)
    }
    writer.add(input)
    let pixels = AVAssetWriterInputPixelBufferAdaptor(
      assetWriterInput: input,
      sourcePixelBufferAttributes: [
        kCVPixelBufferPixelFormatTypeKey as String: kCVPixelFormatType_32ARGB,
        kCVPixelBufferWidthKey as String: width, kCVPixelBufferHeightKey as String: height,
      ])
    let sound =
      audio
      ? AVAssetWriterInput(
        mediaType: .audio,
        outputSettings: [
          AVFormatIDKey: kAudioFormatLinearPCM, AVSampleRateKey: 48_000, AVNumberOfChannelsKey: 2,
          AVLinearPCMBitDepthKey: 16, AVLinearPCMIsFloatKey: false,
          AVLinearPCMIsBigEndianKey: false, AVLinearPCMIsNonInterleaved: false,
        ]) : nil
    if let sound { writer.add(sound) }
    XCTAssertTrue(writer.startWriting())
    writer.startSession(atSourceTime: .zero)
    for frame in 0..<frameCount {
      while !input.isReadyForMoreMediaData { try await Task.sleep(for: .milliseconds(5)) }
      var pixel: CVPixelBuffer?
      XCTAssertEqual(
        CVPixelBufferCreate(
          kCFAllocatorDefault, width, height, kCVPixelFormatType_32ARGB,
          nil, &pixel), kCVReturnSuccess)
      let buffer = try XCTUnwrap(pixel)
      CVPixelBufferLockBaseAddress(buffer, [])
      memset(
        CVPixelBufferGetBaseAddress(buffer), Int32(40 + frame * 8), CVPixelBufferGetDataSize(buffer)
      )
      if detailed {
        let bytes = CVPixelBufferGetBaseAddress(buffer)!.assumingMemoryBound(to: UInt8.self)
        let stride = CVPixelBufferGetBytesPerRow(buffer)
        for y in 0..<height {
          for x in 0..<width {
            let p = y * stride + x * 4
            bytes[p] = 255
            bytes[p + 1] = UInt8((x / 8 + frame * 13) % 256)
            bytes[p + 2] = UInt8((y / 8 + frame * 7) % 256)
            bytes[p + 3] = UInt8((x / 16 + y / 16 + frame * 23) % 256)
          }
        }
      }
      CVPixelBufferUnlockBaseAddress(buffer, [])
      XCTAssertTrue(
        pixels.append(
          buffer, withPresentationTime: CMTime(value: Int64(frame), timescale: frameRate)))
    }
    input.markAsFinished()
    if let sound {
      while !sound.isReadyForMoreMediaData { try await Task.sleep(for: .milliseconds(5)) }
      XCTAssertTrue(sound.append(try pcm()))
      sound.markAsFinished()
    }
    await writer.finishWriting()
    XCTAssertEqual(writer.status, .completed, writer.error?.localizedDescription ?? "")
    if padding {
      // A valid free atom keeps quick fixtures above container overhead, while
      // real native encoding/remuxing drops it. The low-byte edge case uses no padding.
      let handle = try FileHandle(forWritingTo: url)
      try handle.seekToEnd()
      var count = UInt32(paddingBytes).bigEndian
      try handle.write(contentsOf: withUnsafeBytes(of: &count) { Data($0) })
      try handle.write(contentsOf: Data("free".utf8))
      try handle.write(contentsOf: Data(repeating: 0, count: paddingBytes - 8))
      try handle.close()
    }
    try quiet(url)
    return url
  }

  private func encodedFrames(_ url: URL) async throws -> [Data] {
    let asset = AVURLAsset(url: url)
    let tracks = try await asset.loadTracks(withMediaType: .video)
    let reader = try AVAssetReader(asset: asset)
    let output = AVAssetReaderTrackOutput(track: try XCTUnwrap(tracks.first), outputSettings: nil)
    reader.add(output)
    XCTAssertTrue(reader.startReading())
    var frames: [Data] = []
    while let sample = output.copyNextSampleBuffer() {
      guard CMSampleBufferGetNumSamples(sample) > 0 else { continue }
      let block = try XCTUnwrap(CMSampleBufferGetDataBuffer(sample))
      let count = CMBlockBufferGetDataLength(block)
      var bytes = Data(count: count)
      let result = bytes.withUnsafeMutableBytes { b in
        CMBlockBufferCopyDataBytes(
          block, atOffset: 0, dataLength: count, destination: b.baseAddress!)
      }
      XCTAssertEqual(result, kCMBlockBufferNoErr)
      frames.append(bytes)
    }
    XCTAssertEqual(reader.status, .completed)
    XCTAssertFalse(frames.isEmpty)
    return frames
  }

  private func pcm() throws -> CMSampleBuffer {
    var asbd = AudioStreamBasicDescription(
      mSampleRate: 48_000, mFormatID: kAudioFormatLinearPCM,
      mFormatFlags: kAudioFormatFlagIsSignedInteger | kAudioFormatFlagIsPacked,
      mBytesPerPacket: 4, mFramesPerPacket: 1, mBytesPerFrame: 4, mChannelsPerFrame: 2,
      mBitsPerChannel: 16, mReserved: 0)
    var format: CMAudioFormatDescription?
    XCTAssertEqual(
      CMAudioFormatDescriptionCreate(
        allocator: kCFAllocatorDefault, asbd: &asbd,
        layoutSize: 0, layout: nil, magicCookieSize: 0, magicCookie: nil, extensions: nil,
        formatDescriptionOut: &format), noErr)
    var block: CMBlockBuffer?
    XCTAssertEqual(
      CMBlockBufferCreateWithMemoryBlock(
        allocator: kCFAllocatorDefault, memoryBlock: nil,
        blockLength: 24_000 * 4, blockAllocator: kCFAllocatorDefault, customBlockSource: nil,
        offsetToData: 0, dataLength: 24_000 * 4, flags: 0, blockBufferOut: &block), noErr)
    let data = Data(repeating: 0, count: 24_000 * 4)
    data.withUnsafeBytes { pointer in
      XCTAssertEqual(
        CMBlockBufferReplaceDataBytes(
          with: pointer.baseAddress!, blockBuffer: block!, offsetIntoDestination: 0,
          dataLength: data.count), noErr)
    }
    var timing = CMSampleTimingInfo(
      duration: CMTime(value: 1, timescale: 48_000), presentationTimeStamp: .zero,
      decodeTimeStamp: .invalid)
    var sampleSize = 4
    var sample: CMSampleBuffer?
    XCTAssertEqual(
      CMSampleBufferCreateReady(
        allocator: kCFAllocatorDefault, dataBuffer: block,
        formatDescription: format, sampleCount: 24_000, sampleTimingEntryCount: 1,
        sampleTimingArray: &timing,
        sampleSizeEntryCount: 1, sampleSizeArray: &sampleSize, sampleBufferOut: &sample), noErr)
    return try XCTUnwrap(sample)
  }
}

private final class CountingEncoder: MobileVideoEncoding, @unchecked Sendable {
  private let lock = NSLock()
  private var calls = 0
  var count: Int { lock.withLock { calls } }
  func encode(source: URL, destination: URL, progress: @escaping @Sendable (Double) -> Void)
    async throws
  {
    lock.withLock { calls += 1 }
    try await NativeMobileVideoEncoder().encode(
      source: source, destination: destination, progress: progress)
  }
}

private final class TestVideoEncoder: MobileVideoEncoding, @unchecked Sendable {
  private let lock = NSLock()
  private var calls = 0
  private let mutate: Bool
  private let wait: Bool
  init(mutate: Bool = false, wait: Bool = false) {
    self.mutate = mutate
    self.wait = wait
  }
  var count: Int { lock.withLock { calls } }
  func encode(source: URL, destination: URL, progress: @escaping @Sendable (Double) -> Void)
    async throws
  {
    lock.withLock { calls += 1 }
    try await NativeMobileVideoEncoder().encode(
      source: source, destination: destination, progress: progress)
    if wait { try await Task.sleep(for: .seconds(30)) }
    if mutate {
      let handle = try FileHandle(forWritingTo: source)
      try handle.seekToEnd()
      try handle.write(contentsOf: Data("changed".utf8))
      try handle.close()
    }
    progress(1)
  }
}

private struct SuppliedEncoder: MobileVideoEncoding {
  let output: URL
  func encode(source: URL, destination: URL, progress: @escaping @Sendable (Double) -> Void)
    async throws
  {
    try FileManager.default.copyItem(at: output, to: destination)
    progress(1)
  }
}
