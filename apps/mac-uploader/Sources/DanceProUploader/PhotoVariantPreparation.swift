import CoreGraphics
import CryptoKit
import Foundation
import ImageIO
import PreparationCore
import UniformTypeIdentifiers

struct PhotoWatermarkRecipe: Codable, Sendable {
  let mode: String
  let fingerprint: String
  let artworkSha256: String
  let artworkPath: String
  let widthRatio: Double?
}

struct PhotoProcessingProfile: Codable, Sendable {
  let schemaVersion: Int
  let profile: String
  let eventUuid: String
  let itemUuid: String
  let roleUuid: String
  let canPrepareCover: Bool
  let jpegQuality: Int
  let imageioQuality: Double
  var requiredCover: Bool? = nil
  let previewEdge: Int
  let thumbnailEdge: Int
  let coverEdge: Int
  let watermark: PhotoWatermarkRecipe
  let coverWatermark: PhotoWatermarkRecipe

  func validate(event: String, item: String, role: String) throws {
    guard schemaVersion == 1, profile.count == 64,
      profile.allSatisfy({ $0.isHexDigit && !$0.isUppercase }),
      eventUuid.lowercased() == event.lowercased(), itemUuid.lowercased() == item.lowercased(),
      roleUuid.lowercased() == role.lowercased(), jpegQuality == 88, imageioQuality == 0.65,
      previewEdge == 1600, thumbnailEdge == 480, coverEdge == 600,
      [watermark, coverWatermark].allSatisfy({ recipe in
        guard ["image", "tile"].contains(recipe.mode), recipe.artworkSha256.count == 64,
          recipe.artworkPath.hasPrefix("/api/"), !recipe.artworkPath.contains("..") else { return false }
        if let ratio = recipe.widthRatio { return ratio > 0 && ratio <= 1 }
        return true
      })
    else { throw PreparationError.invalid("Unsupported or mismatched photo processing profile. No media was uploaded.") }
  }
}

struct PreparedPhotoVariant: Codable, Sendable {
  let kind: String
  let byteCount: Int64
  let sha256: String
  let width: Int
  let height: Int
  var fileName: String { kind + ".jpg" }
}

struct PreparedPhotoPackage: Codable, Sendable {
  let schemaVersion: Int
  let profile: String
  let originalSha256: String
  let originalByteCount: Int64
  let variants: [PreparedPhotoVariant]
}

struct LocalPhotoPackage: Sendable {
  let descriptor: PreparedPhotoPackage
  let directory: URL
  func url(_ variant: PreparedPhotoVariant) -> URL {
    directory.appendingPathComponent(variant.fileName)
  }
}

/// Serial actor keeps decoding/resizing off the UI actor and bounds peak memory.
actor PhotoVariantPreparer {
  func prepare(
    original: URL, cacheRoot: URL, sha256: String, byteCount: Int64,
    profile: PhotoProcessingProfile, watermark: Data, coverWatermark: Data?, includeCover: Bool
  ) throws -> LocalPhotoPackage {
    try Task.checkCancellation()
    guard try Self.digest(original) == (sha256, byteCount),
      Self.hash(watermark) == profile.watermark.artworkSha256,
      !includeCover || (profile.canPrepareCover && coverWatermark != nil
        && Self.hash(coverWatermark!) == profile.coverWatermark.artworkSha256)
    else { throw PreparationError.invalid("The photo or watermark changed before preparation. Refresh and retry.") }
    try Self.safeDirectory(cacheRoot)
    let directory = cacheRoot.appendingPathComponent(
      sha256 + "-" + profile.profile + (includeCover ? "-cover" : "-photo"))
    if FileManager.default.fileExists(atPath: directory.path) {
      try Self.safeDirectory(directory)
      let manifestURL = directory.appendingPathComponent("manifest.json")
      try Self.safeFile(manifestURL)
      let saved = try ProgrammeCoding.decoder().decode(PreparedPhotoPackage.self, from: Data(contentsOf: manifestURL))
      guard saved.schemaVersion == 1, saved.profile == profile.profile,
        saved.originalSha256 == sha256, saved.originalByteCount == byteCount,
        Set(saved.variants.map(\.kind)) == Set(includeCover ? ["preview", "thumbnail", "cover"] : ["preview", "thumbnail"])
      else { throw PreparationError.invalid("The saved photo preparation does not match. Existing files were kept.") }
      for variant in saved.variants { try Self.verify(variant, at: directory) }
      return LocalPhotoPackage(descriptor: saved, directory: directory)
    }
    let staging = cacheRoot.appendingPathComponent(".preparing-" + UUID().uuidString)
    try Self.safeDirectory(staging)
    var promoted = false
    defer { if !promoted { try? FileManager.default.removeItem(at: staging) } }
    guard let source = CGImageSourceCreateWithURL(original as CFURL, nil),
      CGImageSourceGetType(source) as String? == UTType.jpeg.identifier,
      let properties = CGImageSourceCopyPropertiesAtIndex(source, 0, nil) as? [CFString: Any],
      let sourceWidth = properties[kCGImagePropertyPixelWidth] as? Int,
      let sourceHeight = properties[kCGImagePropertyPixelHeight] as? Int,
      sourceWidth > 0, sourceHeight > 0, Int64(sourceWidth) * Int64(sourceHeight) <= 60_000_000
    else { throw PreparationError.invalid("Photo preparation requires a complete JPEG within the processing limit.") }
    var variants: [PreparedPhotoVariant] = []
    for kind in includeCover ? ["preview", "thumbnail", "cover"] : ["preview", "thumbnail"] {
      try Task.checkCancellation()
      let edge = kind == "preview" ? profile.previewEdge : kind == "thumbnail" ? profile.thumbnailEdge : profile.coverEdge
      let options: [CFString: Any] = [
        kCGImageSourceCreateThumbnailFromImageAlways: true,
        kCGImageSourceCreateThumbnailWithTransform: true,
        kCGImageSourceThumbnailMaxPixelSize: min(edge, max(sourceWidth, sourceHeight)),
        kCGImageSourceShouldCacheImmediately: true,
      ]
      guard var image = CGImageSourceCreateThumbnailAtIndex(source, 0, options as CFDictionary) else {
        throw PreparationError.invalid("The JPEG could not be decoded for preparation.")
      }
      // Match the web: preserve proportions; crop only the 3:2 cover before branding.
      if kind == "cover" {
        let width = min(image.width, Int(floor(Double(image.height) * 1.5)))
        let height = min(image.height, Int(floor(Double(image.width) / 1.5)))
        guard let cropped = image.cropping(to: CGRect(
          x: (image.width - width) / 2, y: (image.height - height) / 2, width: width, height: height))
        else { throw PreparationError.invalid("The gallery cover could not be cropped.") }
        image = cropped
      }
      let recipe = kind == "cover" ? profile.coverWatermark : profile.watermark
      let artwork = kind == "cover" ? coverWatermark! : watermark
      let rendered = try Self.render(image, recipe: recipe, artwork: artwork)
      let url = staging.appendingPathComponent(kind + ".jpg")
      guard let destination = CGImageDestinationCreateWithURL(url as CFURL, UTType.jpeg.identifier as CFString, 1, nil) else {
        throw PreparationError.invalid("Unable to create a JPEG derivative.")
      }
      CGImageDestinationAddImage(destination, rendered, [kCGImageDestinationLossyCompressionQuality: profile.imageioQuality] as CFDictionary)
      guard CGImageDestinationFinalize(destination) else { throw PreparationError.invalid("Unable to finish a JPEG derivative.") }
      try FileManager.default.setAttributes([.posixPermissions: 0o600], ofItemAtPath: url.path)
      let (digest, bytes) = try Self.digest(url)
      let variant = PreparedPhotoVariant(kind: kind, byteCount: bytes, sha256: digest, width: rendered.width, height: rendered.height)
      try Self.verify(variant, at: staging)
      variants.append(variant)
    }
    guard try Self.digest(original) == (sha256, byteCount) else {
      throw PreparationError.invalid("The original changed during preparation. No media was uploaded.")
    }
    let descriptor = PreparedPhotoPackage(schemaVersion: 1, profile: profile.profile,
      originalSha256: sha256, originalByteCount: byteCount, variants: variants)
    try ProgrammeCoding.encoder().encode(descriptor).write(to: staging.appendingPathComponent("manifest.json"), options: .atomic)
    try Task.checkCancellation()
    try FileManager.default.moveItem(at: staging, to: directory)
    promoted = true
    return LocalPhotoPackage(descriptor: descriptor, directory: directory)
  }

  /// Only call after a matching server package receipt and durable local acknowledgement.
  func removeVerified(_ package: LocalPhotoPackage) throws {
    try Self.safeDirectory(package.directory)
    let manifestURL = package.directory.appendingPathComponent("manifest.json")
    try Self.safeFile(manifestURL)
    let saved = try ProgrammeCoding.decoder().decode(PreparedPhotoPackage.self, from: Data(contentsOf: manifestURL))
    guard try ProgrammeCoding.encoder().encode(saved) == ProgrammeCoding.encoder().encode(package.descriptor),
      Set(try FileManager.default.contentsOfDirectory(atPath: package.directory.path))
        == Set(package.descriptor.variants.map(\.fileName) + ["manifest.json"])
    else { throw PreparationError.invalid("Unexpected files in photo preparation. They were kept for inspection.") }
    for variant in package.descriptor.variants { try Self.verify(variant, at: package.directory) }
    try FileManager.default.removeItem(at: package.directory)
    // A settings change before Resume can leave an older completed preparation
    // of this exact original. After receipt/acknowledgement none is needed locally.
    // Incomplete, corrupt, unexpected and other-source folders are retained.
    let cache = package.directory.deletingLastPathComponent()
    let entries = try FileManager.default.contentsOfDirectory(at: cache, includingPropertiesForKeys: nil)
    for directory in entries where directory.lastPathComponent.hasPrefix(package.descriptor.originalSha256 + "-") {
      do {
        guard directory.standardizedFileURL.path == directory.resolvingSymlinksInPath().path else { continue }
        let manifest = directory.appendingPathComponent("manifest.json")
        try Self.safeFile(manifest)
        let saved = try ProgrammeCoding.decoder().decode(PreparedPhotoPackage.self, from: Data(contentsOf: manifest))
        let kinds = Set(saved.variants.map(\.kind))
        let expectedName = saved.originalSha256 + "-" + saved.profile + (kinds.contains("cover") ? "-cover" : "-photo")
        guard saved.schemaVersion == 1, saved.originalSha256 == package.descriptor.originalSha256,
          saved.originalByteCount == package.descriptor.originalByteCount,
          saved.profile.count == 64, saved.profile.allSatisfy({ $0.isHexDigit && !$0.isUppercase }),
          saved.variants.count == kinds.count,
          kinds == Set(["preview", "thumbnail"]) || kinds == Set(["preview", "thumbnail", "cover"]),
          directory.lastPathComponent == expectedName,
          Set(try FileManager.default.contentsOfDirectory(atPath: directory.path)) == Set(saved.variants.map(\.fileName) + ["manifest.json"])
        else { continue }
        for variant in saved.variants { try Self.verify(variant, at: directory) }
        try FileManager.default.removeItem(at: directory)
      } catch {
        // Conservatively keep anything not proven to be our complete generated files.
      }
    }
  }

  static func hash(_ data: Data) -> String { SHA256.hash(data: data).map { String(format: "%02x", $0) }.joined() }

  static func digest(_ url: URL) throws -> (String, Int64) {
    try safeFile(url)
    let handle = try FileHandle(forReadingFrom: url)
    defer { try? handle.close() }
    var hash = SHA256()
    var count: Int64 = 0
    while let chunk = try handle.read(upToCount: 1_048_576), !chunk.isEmpty {
      try Task.checkCancellation()
      count += Int64(chunk.count)
      hash.update(data: chunk)
    }
    return (hash.finalize().map { String(format: "%02x", $0) }.joined(), count)
  }

  private static func safeFile(_ url: URL) throws {
    guard url.standardizedFileURL.path == url.resolvingSymlinksInPath().path,
      try url.resourceValues(forKeys: [.isRegularFileKey, .isSymbolicLinkKey]).isRegularFile == true,
      try url.resourceValues(forKeys: [.isSymbolicLinkKey]).isSymbolicLink != true
    else { throw PreparationError.invalid("Photo preparation paths must be regular files without symbolic links.") }
  }

  private static func safeDirectory(_ url: URL) throws {
    guard url.standardizedFileURL.path == url.resolvingSymlinksInPath().path else {
      throw PreparationError.invalid("Photo preparation directories cannot contain symbolic links.")
    }
    try FileManager.default.createDirectory(at: url, withIntermediateDirectories: true, attributes: [.posixPermissions: 0o700])
    guard try url.resourceValues(forKeys: [.isDirectoryKey, .isSymbolicLinkKey]).isDirectory == true,
      try url.resourceValues(forKeys: [.isSymbolicLinkKey]).isSymbolicLink != true
    else { throw PreparationError.invalid("The photo preparation directory is invalid.") }
  }

  private static func verify(_ variant: PreparedPhotoVariant, at directory: URL) throws {
    guard ["preview", "thumbnail", "cover"].contains(variant.kind),
      try digest(directory.appendingPathComponent(variant.fileName)) == (variant.sha256, variant.byteCount),
      let source = CGImageSourceCreateWithURL(directory.appendingPathComponent(variant.fileName) as CFURL, nil),
      CGImageSourceGetType(source) as String? == UTType.jpeg.identifier,
      let image = CGImageSourceCreateImageAtIndex(source, 0, nil), image.width == variant.width, image.height == variant.height
    else { throw PreparationError.invalid("A saved photo derivative failed verification. It was not uploaded or replaced.") }
  }

  private static func render(_ image: CGImage, recipe: PhotoWatermarkRecipe, artwork: Data) throws -> CGImage {
    guard let markSource = CGImageSourceCreateWithData(artwork as CFData, nil),
      CGImageSourceGetType(markSource) as String? == UTType.png.identifier,
      let mark = CGImageSourceCreateImageAtIndex(markSource, 0, nil),
      let context = CGContext(data: nil, width: image.width, height: image.height, bitsPerComponent: 8,
        bytesPerRow: 0, space: CGColorSpace(name: CGColorSpace.sRGB)!, bitmapInfo: CGImageAlphaInfo.noneSkipLast.rawValue)
    else { throw PreparationError.invalid("The watermark artwork cannot be decoded.") }
    context.interpolationQuality = .high
    context.draw(image, in: CGRect(x: 0, y: 0, width: image.width, height: image.height))
    if recipe.mode == "tile" {
      guard mark.width >= 240, mark.width <= 4096, mark.height == 100 else { throw PreparationError.invalid("Unsupported text watermark tile.") }
      for top in stride(from: 0, to: image.height, by: mark.height) {
        for left in stride(from: 0, to: image.width, by: 240) {
          context.draw(mark, in: CGRect(x: left, y: image.height - top - mark.height, width: mark.width, height: mark.height))
        }
      }
    } else {
      let scale: Double
      if let ratio = recipe.widthRatio {
        let horizontal = Double(image.width) * ratio / Double(mark.width)
        let vertical = Double(image.height) * 0.8 / Double(mark.height)
        scale = min(horizontal, vertical)
      } else {
        scale = Double(min(image.width, image.height)) / Double(max(mark.width, mark.height))
      }
      let width = max(1, Int((Double(mark.width) * scale).rounded()))
      let height = max(1, Int((Double(mark.height) * scale).rounded()))
      context.draw(mark, in: CGRect(x: (image.width - width) / 2, y: (image.height - height) / 2, width: width, height: height))
    }
    guard let result = context.makeImage() else { throw PreparationError.invalid("Unable to finish the watermarked photo.") }
    return result
  }
}
