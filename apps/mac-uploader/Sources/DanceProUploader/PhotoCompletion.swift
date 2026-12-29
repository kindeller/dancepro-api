import Foundation
import PreparationCore

struct PhotoCompletion: Codable {
  let eventUuid: String
  let planUuid: String
  let crewUuid: String?
  let roleUuid: String
  let status: String
  let contributionCount: Int
  let verifiedFileCount: Int
  let visibility: String
  let completedAt: String
  var waivedItemCount: Int? = nil
  var sectionUuid: String? = nil

  func matches(receipt: ProgrammeSyncReceipt, photographer: EventPhotographer) -> Bool {
    eventUuid.lowercased() == receipt.plan.eventUuid.lowercased()
      && planUuid.lowercased() == receipt.plan.uuid.lowercased()
      && roleUuid.lowercased() == photographer.roleUuid.lowercased()
      && sectionUuid == nil && status == "complete" && visibility == "private"
      && (waivedItemCount ?? 0) >= 0 && (waivedItemCount ?? 0) <= contributionCount
      && contributionCount > 0 && verifiedFileCount >= 0
      && ISO8601DateFormatter().date(from: completedAt) != nil
  }
}

private struct PhotoCompletionRequest: Encodable {
  let planUuid: String
  let crewUuid: String?
  let roleUuid: String
}

extension APIClient {
  func finishPhotoUploads(
    manifest: PreparedEvent, receipt: ProgrammeSyncReceipt, photographer: EventPhotographer
  ) async throws -> PhotoCompletion {
    let origin = try APIClient(server: manifest.server).base
    guard origin.scheme == base.scheme, origin.host == base.host, origin.port == base.port,
      receipt.matches(manifest), UUID(uuidString: receipt.plan.uuid) != nil,
      UUID(uuidString: photographer.roleUuid) != nil
    else { throw PreparationError.invalid("Sync this event and choose its photographer before finishing.") }
    let body = PhotoCompletionRequest(
      planUuid: receipt.plan.uuid, crewUuid: photographer.crewUuid, roleUuid: photographer.roleUuid)
    let data = try await request(
      "/api/staff/events/\(manifest.programme.eventUuid)/programme/photo-completion",
      jsonBody: ProgrammeCoding.encoder().encode(body))
    let result = try ProgrammeCoding.decoder().decode(APIEnvelope<PhotoCompletion>.self, from: data).data
    guard result.matches(receipt: receipt, photographer: photographer) else {
      throw PreparationError.invalid("The completion receipt does not match this photographer and event. Retry to confirm.")
    }
    return result
  }
}

private struct SectionCompletionRequest: Encodable {
  let planUuid: String
  let roleUuid: String
  let sectionUuid: String
  let fileUuids: [String]
}

extension APIClient {
  func finishSectionUploads(manifest: PreparedEvent, receipt: ProgrammeSyncReceipt,
                            photographer: EventPhotographer, batch: SectionUploadBatch) async throws {
    let origin = try APIClient(server: manifest.server).base
    guard origin.scheme == base.scheme, origin.host == base.host, origin.port == base.port,
      receipt.matches(manifest), batch.roleUuid == photographer.roleUuid,
      manifest.programme.eventType == "competition", !batch.fileUuids.isEmpty else {
      throw PreparationError.invalid("Choose this competition's photo role before completing a section.")
    }
    let body = SectionCompletionRequest(planUuid: receipt.plan.uuid, roleUuid: batch.roleUuid,
      sectionUuid: batch.sectionUuid, fileUuids: batch.fileUuids)
    let data = try await request("/api/staff/events/\(manifest.programme.eventUuid)/programme/photo-completion",
      jsonBody: ProgrammeCoding.encoder().encode(body))
    let result = try ProgrammeCoding.decoder().decode(APIEnvelope<PhotoCompletion>.self, from: data).data
    guard result.eventUuid.lowercased() == receipt.plan.eventUuid.lowercased(),
      result.planUuid.lowercased() == receipt.plan.uuid.lowercased(),
      result.roleUuid.lowercased() == batch.roleUuid.lowercased(),
      result.sectionUuid?.lowercased() == batch.sectionUuid.lowercased(),
      result.status == "complete", result.contributionCount > 0,
      ISO8601DateFormatter().date(from: result.completedAt) != nil else {
      throw PreparationError.invalid("Section completion receipt does not match this upload. Retry completion.")
    }
  }
}
