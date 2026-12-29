import Foundation
import XCTest
@testable import PreparationCore

final class SectionUploadBatchTests: XCTestCase {
  func testOnlyFullyQueuedSectionsAreCompletedAndNewPhotosKeepThemOpen() throws {
    let day = ProgrammeNode(uuid: UUID().uuidString, kind: "day", title: "Day 1")
    let section = ProgrammeNode(uuid: UUID().uuidString, parentUuid: day.uuid, kind: "section", title: "Jazz", number: "1")
    let other = ProgrammeNode(uuid: UUID().uuidString, parentUuid: day.uuid, kind: "section", title: "Tap", number: "2")
    let item = ProgrammeNode(uuid: UUID().uuidString, parentUuid: section.uuid, kind: "item", title: "Alex", number: "1")
    let second = ProgrammeNode(uuid: UUID().uuidString, parentUuid: section.uuid, kind: "item", title: "Sam", number: "2")
    let later = ProgrammeNode(uuid: UUID().uuidString, parentUuid: other.uuid, kind: "item", title: "Lee", number: "1")
    let programme = Programme(schemaVersion: 1, eventUuid: UUID().uuidString, eventCode: "TEST1126", eventName: "Test", eventType: "competition", programmeUuid: UUID().uuidString, revisionUuid: UUID().uuidString, version: 1, nodes: [day, section, item, second, other, later])
    let role = UUID().uuidString
    let files = ["file-one": item.uuid, "file-two": second.uuid]
    XCTAssertTrue(SectionUploadBatch.make(programme: programme, roleUuid: role, fileItems: files, blockedItems: [second.uuid]).isEmpty)
    let batch = try XCTUnwrap(SectionUploadBatch.make(programme: programme, roleUuid: role, fileItems: files, blockedItems: [later.uuid]).first)
    XCTAssertEqual(batch.sectionUuid, section.uuid)
    XCTAssertEqual(batch.fileUuids.count, 2)
    XCTAssertFalse(batch.isLocallyVerified(programme: programme, unuploadedItems: [item.uuid]))
    XCTAssertTrue(batch.isLocallyVerified(programme: programme, unuploadedItems: [later.uuid]))
    let saved = try ProgrammeCoding.encoder().encode([batch])
    XCTAssertEqual(try ProgrammeCoding.decoder().decode([SectionUploadBatch].self, from: saved), [batch])
    XCTAssertFalse(batch.isLocallyVerified(programme: programme, unuploadedItems: [second.uuid]))
  }
}
