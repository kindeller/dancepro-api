import CoreGraphics
import CryptoKit
import ImageIO
import UniformTypeIdentifiers
import XCTest

@testable import DanceProUploader
@testable import PreparationCore

final class PhotoVariantPreparationTests: XCTestCase {
  private func directory() throws -> URL {
    let url = URL(fileURLWithPath: "/private/tmp/dancepro-photo-test-" + UUID().uuidString)
    try FileManager.default.createDirectory(at: url, withIntermediateDirectories: false)
    return url
  }

  private func image(width: Int, height: Int, png: Bool = false) throws -> Data {
    let context = CGContext(data: nil, width: width, height: height, bitsPerComponent: 8,
      bytesPerRow: 0, space: CGColorSpace(name: CGColorSpace.sRGB)!,
      bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue)!
    context.setFillColor(CGColor(red: png ? 1 : 0.2, green: png ? 1 : 0.4, blue: png ? 1 : 0.6, alpha: png ? 0.8 : 1))
    context.fill(CGRect(x: 0, y: 0, width: width, height: height))
    context.setFillColor(CGColor(red: 1, green: 0, blue: 0, alpha: 1))
    context.fill(CGRect(x: 0, y: height - height / 4, width: width / 4, height: height / 4))
    let data = NSMutableData()
    let destination = CGImageDestinationCreateWithData(data, (png ? UTType.png : UTType.jpeg).identifier as CFString, 1, nil)!
    CGImageDestinationAddImage(destination, context.makeImage()!, [kCGImageDestinationLossyCompressionQuality: 0.98] as CFDictionary)
    XCTAssertTrue(CGImageDestinationFinalize(destination))
    return data as Data
  }

  private func profile(watermark: Data, cover: Data, p1: Bool = true) -> PhotoProcessingProfile {
    PhotoProcessingProfile(schemaVersion: 1, profile: String(repeating: "a", count: 64),
      eventUuid: UUID().uuidString, itemUuid: UUID().uuidString, roleUuid: UUID().uuidString,
      canPrepareCover: p1, jpegQuality: 88, imageioQuality: 0.65, previewEdge: 1600, thumbnailEdge: 480, coverEdge: 600,
      watermark: PhotoWatermarkRecipe(mode: "image", fingerprint: "watermark-v1",
        artworkSha256: PhotoVariantPreparer.hash(watermark), artworkPath: "/api/artwork/preview", widthRatio: nil),
      coverWatermark: PhotoWatermarkRecipe(mode: "image", fingerprint: "cover-v1",
        artworkSha256: PhotoVariantPreparer.hash(cover), artworkPath: "/api/artwork/cover", widthRatio: 0.82))
  }

  func testRealPreparationBakesBrandingPreservesOriginalAndReusesImmutablePackage() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let original = root.appendingPathComponent("original.jpg")
    let bytes = try image(width: 2400, height: 1600)
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let cover = try image(width: 120, height: 60, png: true)
    let recipe = profile(watermark: mark, cover: cover)
    try recipe.validate(event: recipe.eventUuid, item: recipe.itemUuid, role: recipe.roleUuid)
    let preparer = PhotoVariantPreparer()
    let package = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
      sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
      watermark: mark, coverWatermark: cover, includeCover: true)
    XCTAssertEqual(try Data(contentsOf: original), bytes)
    XCTAssertEqual(package.descriptor.variants.map(\.kind), ["preview", "thumbnail", "cover"])
    XCTAssertEqual(package.descriptor.variants.map(\.width), [1600, 480, 600])
    XCTAssertEqual(package.descriptor.variants.map(\.height), [1067, 320, 400])
    let preview = try XCTUnwrap(CGImageSourceCreateWithURL(package.url(package.descriptor.variants[0]) as CFURL, nil))
    let properties = try XCTUnwrap(CGImageSourceCopyPropertiesAtIndex(preview, 0, nil) as? [CFString: Any])
    XCTAssertNil(properties[kCGImagePropertyGPSDictionary])
    XCTAssertNil((properties[kCGImagePropertyTIFFDictionary] as? [CFString: Any])?[kCGImagePropertyTIFFModel])
    // Native pixels at the centre must contain the red corner in the watermark,
    // while the original's blue centre stays outside the permanent overlay.
    let rendered = CGImageSourceCreateImageAtIndex(preview, 0, nil)!
    let rgb = CGContext(data: nil, width: rendered.width, height: rendered.height, bitsPerComponent: 8,
      bytesPerRow: rendered.width * 4, space: CGColorSpace(name: CGColorSpace.sRGB)!,
      bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue)!
    rgb.draw(rendered, in: CGRect(x: 0, y: 0, width: rendered.width, height: rendered.height))
    let pixels = rgb.data!.assumingMemoryBound(to: UInt8.self)
    let location = (530 * rendered.width + 800) * 4
    XCTAssertGreaterThan(pixels[location], 180)
    let reused = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
      sha256: package.descriptor.originalSha256, byteCount: package.descriptor.originalByteCount,
      profile: recipe, watermark: mark, coverWatermark: cover, includeCover: true)
    XCTAssertEqual(reused.directory.path, package.directory.path)
    XCTAssertEqual(reused.descriptor.variants.map(\.sha256), package.descriptor.variants.map(\.sha256))
    try await preparer.removeVerified(package)
    XCTAssertFalse(FileManager.default.fileExists(atPath: package.directory.path))
    XCTAssertEqual(try Data(contentsOf: original), bytes)
  }

  func testPortraitOrientationIsAppliedAndCoverCropsWithoutSquashing() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let original = root.appendingPathComponent("portrait.jpg")
    let plain = try image(width: 2400, height: 1600)
    // JPEG APP1 with TIFF orientation 6 (90 degrees clockwise).
    let exif: [UInt8] = [0x45,0x78,0x69,0x66,0,0,0x49,0x49,0x2a,0,8,0,0,0,1,0,
      0x12,1,3,0,1,0,0,0,6,0,0,0,0,0,0,0]
    var bytes = Data(plain.prefix(2))
    bytes.append(contentsOf: [0xff,0xe1,0,UInt8(exif.count + 2)])
    bytes.append(contentsOf: exif)
    bytes.append(plain.dropFirst(2))
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let recipe = profile(watermark: mark, cover: mark)
    let package = try await PhotoVariantPreparer().prepare(original: original,
      cacheRoot: root.appendingPathComponent("cache"), sha256: PhotoVariantPreparer.hash(bytes),
      byteCount: Int64(bytes.count), profile: recipe, watermark: mark, coverWatermark: mark, includeCover: true)
    XCTAssertEqual(package.descriptor.variants.map(\.width), [1067, 320, 400])
    XCTAssertEqual(package.descriptor.variants.map(\.height), [1600, 480, 266])
    XCTAssertEqual(try Data(contentsOf: original), bytes)
  }

  func testP2HasNoCoverAndBadArtworkOrSourceCannotBecomeReady() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let original = root.appendingPathComponent("original.jpg")
    let bytes = try image(width: 240, height: 160)
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let recipe = profile(watermark: mark, cover: mark, p1: false)
    let preparer = PhotoVariantPreparer()
    for (sha, artwork, cover) in [(String(repeating: "b", count: 64), mark, false),
      (PhotoVariantPreparer.hash(bytes), Data("bad".utf8), false),
      (PhotoVariantPreparer.hash(bytes), mark, true)] {
      do {
        _ = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
          sha256: sha, byteCount: Int64(bytes.count), profile: recipe, watermark: artwork,
          coverWatermark: mark, includeCover: cover)
        XCTFail("An invalid preparation was accepted")
      } catch {}
    }
    let package = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
      sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
      watermark: mark, coverWatermark: nil, includeCover: false)
    XCTAssertEqual(package.descriptor.variants.map(\.kind), ["preview", "thumbnail"])
    XCTAssertEqual(package.descriptor.variants[0].width, 240, "Small originals are never enlarged")
  }

  func testCorruptCacheAndUnexpectedFilesAreKeptWithoutUploadOrCleanup() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let original = root.appendingPathComponent("original.jpg")
    let bytes = try image(width: 600, height: 400)
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let recipe = profile(watermark: mark, cover: mark)
    let preparer = PhotoVariantPreparer()
    let package = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
      sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
      watermark: mark, coverWatermark: nil, includeCover: false)
    try Data("Keep me".utf8).write(to: package.directory.appendingPathComponent("unexpected.txt"))
    do { try await preparer.removeVerified(package); XCTFail("Unexpected files were removed") } catch {}
    let damaged = package.url(package.descriptor.variants[0])
    try Data("corrupt".utf8).write(to: damaged)
    do {
      _ = try await preparer.prepare(original: original, cacheRoot: root.appendingPathComponent("cache"),
        sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
        watermark: mark, coverWatermark: nil, includeCover: false)
      XCTFail("Corrupt cached output was accepted")
    } catch {}
    XCTAssertEqual(try Data(contentsOf: damaged), Data("corrupt".utf8))
  }

  func testReceiptsMustConfirmEachExactVariantBeforeAcknowledgement() throws {
    let variant = PreparedPhotoVariant(kind: "preview", byteCount: 200, sha256: String(repeating: "a", count: 64), width: 1200, height: 800)
    let package = PreparedPhotoPackage(schemaVersion: 1, profile: String(repeating: "b", count: 64),
      originalSha256: String(repeating: "c", count: 64), originalByteCount: 1000, variants: [variant])
    let file = UUID().uuidString
    let response = PhotoPackageReceipt(schemaVersion: 1, fileUuid: file, profile: package.profile,
      originalSha256: package.originalSha256, originalByteCount: 1000, status: "awaiting_variants",
      variants: [PhotoPackageVariantReceipt(kind: "preview", byteCount: 200, sha256: variant.sha256,
        width: 1200, height: 800, status: "reserved")])
    try response.validate(package, fileUuid: file)
    XCTAssertThrowsError(try response.validate(package, fileUuid: file, complete: true))
    XCTAssertThrowsError(try response.validate(package, fileUuid: UUID().uuidString))
    let verified = PhotoPackageReceipt(schemaVersion: 1, fileUuid: file, profile: package.profile,
      originalSha256: package.originalSha256, originalByteCount: 1000, status: "verified",
      variants: [PhotoPackageVariantReceipt(kind: "preview", byteCount: 200, sha256: variant.sha256,
        width: 1200, height: 800, status: "verified")])
    try verified.validate(package, fileUuid: file, complete: true)
    let decoded = try ProgrammeCoding.decoder().decode(PhotoPackageReceipt.self, from: ProgrammeCoding.encoder().encode(verified))
    try decoded.validate(package, fileUuid: file, complete: true)
  }
  func testTransferReconcilesAndUploadsOnlyTheMissingExactVariant() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let bytes = try image(width: 240, height: 160)
    try bytes.write(to: root.appendingPathComponent("preview.jpg"))
    let variants = ["preview", "thumbnail"].map {
      PreparedPhotoVariant(kind: $0, byteCount: Int64(bytes.count), sha256: PhotoVariantPreparer.hash(bytes), width: 240, height: 160)
    }
    let descriptor = PreparedPhotoPackage(schemaVersion: 1, profile: String(repeating: "a", count: 64),
      originalSha256: String(repeating: "b", count: 64), originalByteCount: 1000, variants: variants)
    let reservation = PhotoFileReservation(uuid: UUID().uuidString, photoUuid: UUID().uuidString,
      itemUuid: UUID().uuidString, contributionUuid: UUID().uuidString,
      sha256: descriptor.originalSha256, byteCount: 1000, status: "reserved")
    let event = UUID().uuidString
    let path = "/api/staff/events/\(event)/programme/photo-files/\(reservation.uuid)/prepared-package"
    func envelope(complete: Bool) throws -> Data {
      let receipt = PhotoPackageReceipt(schemaVersion: 1, fileUuid: reservation.uuid, profile: descriptor.profile,
        originalSha256: descriptor.originalSha256, originalByteCount: 1000,
        status: complete ? "verified" : "awaiting_variants", variants: variants.map {
          PhotoPackageVariantReceipt(kind: $0.kind, byteCount: $0.byteCount, sha256: $0.sha256,
            width: $0.width, height: $0.height, status: complete || $0.kind == "thumbnail" ? "verified" : "reserved")
        })
      let inner = try JSONSerialization.jsonObject(with: ProgrammeCoding.encoder().encode(receipt))
      return try JSONSerialization.data(withJSONObject: ["data": inner])
    }
    PhotoUploadProtocol.state.configure([path: try envelope(complete: false), path + "/preview/content": try envelope(complete: true)])
    let configuration = URLSessionConfiguration.ephemeral
    configuration.protocolClasses = [PhotoUploadProtocol.self]
    let client = try APIClient(server: "https://uploads.test", token: "test-only", configuration: configuration)
    try await client.transferPhotoPackage(eventUuid: event, reservation: reservation,
      package: LocalPhotoPackage(descriptor: descriptor, directory: root))
    XCTAssertEqual(PhotoUploadProtocol.state.paths(), [path, path + "/preview/content"])
    let body = try JSONSerialization.jsonObject(with: ProgrammeCoding.encoder().encode(descriptor)) as! [String: Any]
    XCTAssertEqual(body["original_sha256"] as? String, descriptor.originalSha256)
    XCTAssertNil(body["directory"])
    XCTAssertNil(body["local_path"])
  }

  func testCancelledPreparationAndSymlinkCacheCannotWriteOrRemoveOriginals() async throws {
    let root = try directory()
    let elsewhere = try directory()
    defer { try? FileManager.default.removeItem(at: root); try? FileManager.default.removeItem(at: elsewhere) }
    let original = root.appendingPathComponent("original.jpg")
    let bytes = try image(width: 240, height: 160)
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let recipe = profile(watermark: mark, cover: mark)
    let cache = root.appendingPathComponent("cache")
    try FileManager.default.createSymbolicLink(at: cache, withDestinationURL: elsewhere)
    do {
      _ = try await PhotoVariantPreparer().prepare(original: original, cacheRoot: cache,
        sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
        watermark: mark, coverWatermark: nil, includeCover: false)
      XCTFail("A symbolic link was accepted")
    } catch {}
    XCTAssertEqual(try FileManager.default.contentsOfDirectory(atPath: elsewhere.path), [])
    let cancelled = Task {
      withUnsafeCurrentTask { $0?.cancel() }
      return try await PhotoVariantPreparer().prepare(original: original, cacheRoot: root.appendingPathComponent("cancelled-cache"),
        sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: recipe,
        watermark: mark, coverWatermark: nil, includeCover: false)
    }
    do { _ = try await cancelled.value; XCTFail("Cancelled preparation completed") } catch { XCTAssertTrue(error is CancellationError) }
    XCTAssertFalse(FileManager.default.fileExists(atPath: root.appendingPathComponent("cancelled-cache").path))
    XCTAssertEqual(try Data(contentsOf: original), bytes)
  }

  func testConfirmedCleanupRemovesOldCompleteSettingsVersionsButKeepsUnrelatedAndIncompleteFiles() async throws {
    let root = try directory()
    defer { try? FileManager.default.removeItem(at: root) }
    let original = root.appendingPathComponent("original.jpg")
    let bytes = try image(width: 600, height: 400)
    try bytes.write(to: original)
    let mark = try image(width: 100, height: 100, png: true)
    let old = profile(watermark: mark, cover: mark)
    let current = PhotoProcessingProfile(schemaVersion: 1, profile: String(repeating: "b", count: 64),
      eventUuid: old.eventUuid, itemUuid: old.itemUuid, roleUuid: old.roleUuid,
      canPrepareCover: true, jpegQuality: 88, imageioQuality: 0.65,
      previewEdge: 1600, thumbnailEdge: 480, coverEdge: 600, watermark: old.watermark, coverWatermark: old.coverWatermark)
    let cache = root.appendingPathComponent("cache")
    let preparer = PhotoVariantPreparer()
    let previous = try await preparer.prepare(original: original, cacheRoot: cache,
      sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: old,
      watermark: mark, coverWatermark: nil, includeCover: false)
    let latest = try await preparer.prepare(original: original, cacheRoot: cache,
      sha256: PhotoVariantPreparer.hash(bytes), byteCount: Int64(bytes.count), profile: current,
      watermark: mark, coverWatermark: mark, includeCover: true)
    let keep = cache.appendingPathComponent(".preparing-unknown")
    try FileManager.default.createDirectory(at: keep, withIntermediateDirectories: false)
    try Data("keep".utf8).write(to: keep.appendingPathComponent("source.txt"))
    try await preparer.removeVerified(latest)
    XCTAssertFalse(FileManager.default.fileExists(atPath: previous.directory.path))
    XCTAssertFalse(FileManager.default.fileExists(atPath: latest.directory.path))
    XCTAssertTrue(FileManager.default.fileExists(atPath: keep.appendingPathComponent("source.txt").path))
    XCTAssertEqual(try Data(contentsOf: original), bytes)
  }

}
