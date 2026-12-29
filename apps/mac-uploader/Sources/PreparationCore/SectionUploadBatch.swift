import Foundation

/// Durable server reservations for one competition section and station role.
public struct SectionUploadBatch: Codable, Sendable, Equatable {
  public let sectionUuid: String
  public let roleUuid: String
  public var fileUuids: [String]

  public static func make(programme: Programme, roleUuid: String,
                          fileItems: [String: String], blockedItems: Set<String>) -> [Self] {
    guard programme.eventType == "competition" else { return [] }
    return programme.nodes.filter { $0.kind == "section" }.compactMap { section in
      let items = Set(programme.nodes.filter { $0.parentUuid == section.uuid && $0.isActiveItem }.map(\.uuid))
      guard items.isDisjoint(with: blockedItems) else { return nil }
      let files = fileItems.filter { items.contains($0.value) }.map(\.key).sorted()
      guard !files.isEmpty else { return nil }
      return Self(sectionUuid: section.uuid, roleUuid: roleUuid, fileUuids: files)
    }
  }

  public func isLocallyVerified(programme: Programme, unuploadedItems: Set<String>) -> Bool {
    let items = Set(programme.nodes.filter { $0.parentUuid == sectionUuid && $0.isActiveItem }.map(\.uuid))
    return !items.isEmpty && items.isDisjoint(with: unuploadedItems)
  }
}
