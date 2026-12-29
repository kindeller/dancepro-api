import Foundation
import PhotoReviewCore
import PreparationCore

struct PhotoPackageVariantReceipt: Codable {
  let kind: String
  let byteCount: Int64
  let sha256: String
  let width: Int
  let height: Int
  let status: String
}

struct PhotoPackageReceipt: Codable {
  let schemaVersion: Int
  let fileUuid: String
  let profile: String
  let originalSha256: String
  let originalByteCount: Int64
  let status: String
  let variants: [PhotoPackageVariantReceipt]

  func validate(_ package: PreparedPhotoPackage, fileUuid: String, complete: Bool = false) throws {
    let expected = Dictionary(uniqueKeysWithValues: package.variants.map { ($0.kind, $0) })
    guard schemaVersion == 1, self.fileUuid.lowercased() == fileUuid.lowercased(),
      profile == package.profile, originalSha256 == package.originalSha256,
      originalByteCount == package.originalByteCount,
      ["verified", "awaiting_variants"].contains(status), (!complete || status == "verified"),
      variants.count == expected.count, Set(variants.map(\.kind)).count == variants.count,
      variants.allSatisfy({ variant in
        guard let target = expected[variant.kind] else { return false }
        return variant.sha256 == target.sha256 && variant.byteCount == target.byteCount
          && variant.width == target.width && variant.height == target.height
          && ["reserved", "verified"].contains(variant.status) && (!complete || variant.status == "verified")
      })
    else { throw PreparationError.invalid("The server receipt does not match this complete photo package. It stays queued for retry.") }
  }
}

extension APIClient {
  func photoProcessingProfile(eventUuid: String, reservation: PhotoFileReservation, roleUuid: String) async throws -> PhotoProcessingProfile {
    let profile = try await decode(PhotoProcessingProfile.self,
      path: "/api/staff/events/\(eventUuid)/programme/photo-files/\(reservation.uuid)/processing-profile").data
    try profile.validate(event: eventUuid, item: reservation.itemUuid, role: roleUuid)
    return profile
  }

  func photoWatermark(_ recipe: PhotoWatermarkRecipe) async throws -> Data {
    let data = try await request(recipe.artworkPath)
    guard data.count <= 16_777_216, PhotoVariantPreparer.hash(data) == recipe.artworkSha256 else {
      throw PreparationError.invalid("The watermark changed. Refresh the photo settings and retry.")
    }
    return data
  }

  func transferPhotoPackage(eventUuid: String, reservation: PhotoFileReservation, package: LocalPhotoPackage) async throws {
    let path = "/api/staff/events/\(eventUuid)/programme/photo-files/\(reservation.uuid)/prepared-package"
    var response = try ProgrammeCoding.decoder().decode(APIEnvelope<PhotoPackageReceipt>.self,
      from: await request(path, jsonBody: ProgrammeCoding.encoder().encode(package.descriptor))).data
    try response.validate(package.descriptor, fileUuid: reservation.uuid)
    for variant in package.descriptor.variants {
      try Task.checkCancellation()
      if response.variants.first(where: { $0.kind == variant.kind })?.status == "verified" { continue }
      response = try ProgrammeCoding.decoder().decode(APIEnvelope<PhotoPackageReceipt>.self,
        from: await upload(path + "/\(variant.kind)/content", from: package.url(variant))).data
      try response.validate(package.descriptor, fileUuid: reservation.uuid)
    }
    try response.validate(package.descriptor, fileUuid: reservation.uuid, complete: true)
  }
}
