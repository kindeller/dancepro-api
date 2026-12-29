import Foundation
import CoreGraphics
import ImageIO
import XCTest
import PhotoReviewCore
@testable import DanceProUploader
@testable import PreparationCore

final class CompetitionFoldersTests: XCTestCase {
  func testSharedNameCacheSurvivesOfflineReopenAndRejectsAnotherRevision() throws {
    let (root, manifest) = try fixture()
    let item = manifest.programme.nodes[2]
    let progress = CompetitionFolderProgress(eventUuid: manifest.programme.eventUuid,
      revisionUuid: manifest.programme.revisionUuid, checkedAt: ISO8601DateFormatter().string(from: Date()),
      items: [CompetitionFolderRow(uuid: item.uuid, kind: "item", date: "", sectionNumber: "07", number: "03", title: "Energy Dance Studio", roles: [])])
    try progress.save(root: root)
    XCTAssertEqual(CompetitionFolderProgress.read(root: root, manifest: manifest)?.items[0].title, "Energy Dance Studio")
    var programme = manifest.programme
    programme.revisionUuid = UUID().uuidString
    let different = PreparedEvent(server: manifest.server, programme: programme, folders: manifest.folders, preparedAt: manifest.preparedAt, hasPdf: manifest.hasPdf)
    XCTAssertNil(CompetitionFolderProgress.read(root: root, manifest: different))
  }
  private func jpeg(_ url: URL) throws {
    let context = CGContext(data: nil, width: 8, height: 8, bitsPerComponent: 8, bytesPerRow: 32,
      space: CGColorSpaceCreateDeviceRGB(), bitmapInfo: CGImageAlphaInfo.noneSkipLast.rawValue)!
    context.setFillColor(CGColor(red: 0.2, green: 0.5, blue: 0.8, alpha: 1))
    context.fill(CGRect(x: 0, y: 0, width: 8, height: 8))
    let output = CGImageDestinationCreateWithURL(url as CFURL, "public.jpeg" as CFString, 1, nil)!
    CGImageDestinationAddImage(output, context.makeImage()!, nil)
    XCTAssertTrue(CGImageDestinationFinalize(output))
  }

  @MainActor
  func testSharedNamesRenameSectionAndCompetitorPreservingQueuedAndUploadedPhotos() async throws {
    let (root, manifest) = try fixture()
    let item = manifest.programme.nodes[2]
    let section = manifest.programme.nodes[1]
    let folder = root.appendingPathComponent(manifest.folders[0].relativePath)
    try jpeg(folder.appendingPathComponent("one.jpg"))
    try jpeg(folder.appendingPathComponent("two.jpg"))
    let library = try PhotoLibrary(root: root, manifest: manifest, quietInterval: 0)
    let before = try await library.scan()
    try await library.markReady(itemIDs: [item.uuid])
    let queued = try await library.queuedUploadPhotos()
    try await library.acknowledgeUpload(queued[0], serverFileUuid: UUID().uuidString)
    try await library.toggleTopPic(before.photos[0].id)
    let renamed = try await library.applyCompetitionTitles([section.uuid: "Jazz Groups", item.uuid: "Energy Dance Studio"])
    XCTAssertEqual(renamed.photos.map(\.id), before.photos.map(\.id))
    XCTAssertEqual(renamed.photos.filter(\.uploaded).count, 1)
    XCTAssertEqual(renamed.photos.filter(\.isTopPic).count, 1)
    XCTAssertEqual(renamed.queuedIDs.count, 1)
    XCTAssertTrue(renamed.photos.allSatisfy { $0.itemID == item.uuid && $0.relativePath.hasPrefix("07 Jazz Groups/03 Energy Dance Studio/") })
    let reopened = try PhotoLibrary(root: root, manifest: manifest, quietInterval: 0)
    let restored = try await reopened.scan()
    XCTAssertEqual(restored.photos.map(\.id), before.photos.map(\.id))
    XCTAssertEqual(restored.queuedIDs, renamed.queuedIDs)
    let restoredQueue = try await reopened.queuedUploadPhotos()
    XCTAssertEqual(restoredQueue.count, 1)
  }

  @MainActor
  func testSharedNameCollisionKeepsExistingFoldersAndMedia() async throws {
    let (root, manifest) = try fixture()
    let item = manifest.programme.nodes[2]
    let folder = root.appendingPathComponent(manifest.folders[0].relativePath)
    try jpeg(folder.appendingPathComponent("keep.jpg"))
    let conflict = root.appendingPathComponent("07 Jazz 12 & Under/03 Energy Dance Studio")
    try FileManager.default.createDirectory(at: conflict, withIntermediateDirectories: false)
    let library = try PhotoLibrary(root: root, manifest: manifest, quietInterval: 0)
    do {
      _ = try await library.applyCompetitionTitles([item.uuid: "Energy Dance Studio"])
      XCTFail("Duplicate folders must not be overwritten")
    } catch {}
    XCTAssertTrue(FileManager.default.fileExists(atPath: folder.appendingPathComponent("keep.jpg").path))
    XCTAssertTrue(FileManager.default.fileExists(atPath: conflict.path))
  }

  @MainActor
  func testFinderRenameDuringNetworkCheckIsKeptForTheNextReport() async throws {
    let (root, manifest) = try fixture()
    let item = manifest.programme.nodes[2]
    let library = try PhotoLibrary(root: root, manifest: manifest, quietInterval: 0)
    let folder = root.appendingPathComponent(manifest.folders[0].relativePath)
    let changed = root.appendingPathComponent("07 Jazz 12 & Under/03 Latest local correction")
    try FileManager.default.moveItem(at: folder, to: changed)
    _ = try await library.applyCompetitionTitles([item.uuid: "Earlier server name"], expectedLocalTitles: [item.uuid: item.title])
    XCTAssertTrue(FileManager.default.fileExists(atPath: changed.path))
    XCTAssertFalse(FileManager.default.fileExists(atPath: root.appendingPathComponent("07 Jazz 12 & Under/03 Earlier server name").path))
  }
  private func fixture() throws -> (URL, PreparedEvent) {
    let destination = FileManager.default.temporaryDirectory.appendingPathComponent("competition-test-" + UUID().uuidString)
    try FileManager.default.createDirectory(at: destination, withIntermediateDirectories: false)
    addTeardownBlock { try FileManager.default.removeItem(at: destination) }
    let day = ProgrammeNode(uuid: UUID().uuidString.lowercased(), kind: "day", title: "Friday", date: "2026-09-04")
    let section = ProgrammeNode(uuid: UUID().uuidString.lowercased(), parentUuid: day.uuid, kind: "section", title: "Jazz 12 & Under", number: "07")
    let item = ProgrammeNode(uuid: UUID().uuidString.lowercased(), parentUuid: section.uuid, kind: "item", title: "Jessica Smith", number: "03")
    let programme = Programme(schemaVersion: 1, eventUuid: UUID().uuidString, eventCode: "EDC926", eventName: "EDC", eventType: "competition", programmeUuid: UUID().uuidString.lowercased(), revisionUuid: UUID().uuidString, version: 1, nodes: [day, section, item])
    let root = try LocalPreparation.prepare(programme: programme, pdf: nil, server: "test", destination: destination)
    let manifest = try ProgrammeCoding.decoder().decode(PreparedEvent.self, from: Data(contentsOf: root.appendingPathComponent("preparation.json")))
    return (root, manifest)
  }
  func testUndatedDaysPrepareAndDiscoverUsingPrintedLabels() throws {
    let (root, single) = try fixture()
    var programme = single.programme
    programme.nodes[0].date = nil
    programme.nodes[0].title = "Day 1"
    let day = ProgrammeNode(uuid: UUID().uuidString, kind: "day", title: "Saturday")
    let section = ProgrammeNode(uuid: UUID().uuidString, parentUuid: day.uuid, kind: "section", title: "Tap", number: "08")
    let item = ProgrammeNode(uuid: UUID().uuidString, parentUuid: section.uuid, kind: "item", title: "Alex", number: "01")
    programme.nodes += [day, section, item]
    let plan = try FolderPlan(programme: programme)
    XCTAssertEqual(plan.folders.map(\.relativePath), ["01 Day 1/07 Jazz 12 & Under/03 Jessica Smith", "02 Saturday/08 Tap/01 Alex"])
    let destination = root.appendingPathComponent("undated")
    try FileManager.default.createDirectory(at: destination, withIntermediateDirectories: false)
    let prepared = try LocalPreparation.prepare(programme: programme, pdf: nil, server: "test", destination: destination)
    let manifest = try ProgrammeCoding.decoder().decode(PreparedEvent.self, from: Data(contentsOf: prepared.appendingPathComponent("preparation.json")))
    let found = try CompetitionFolders.discover(root: prepared, base: manifest)
    XCTAssertTrue(found.issues.isEmpty)
    XCTAssertEqual(found.manifest.folders.map(\.itemUuid), plan.folders.map(\.itemUuid))
    try FileManager.default.moveItem(at: prepared.appendingPathComponent("02 Saturday"), to: prepared.appendingPathComponent("Saturday"))
    XCTAssertTrue(try CompetitionFolders.discover(root: prepared, base: manifest).issues.isEmpty)
  }

  func testPreparedCaptureStructureAndStableCrossPlatformIdentity() throws {
    let (root, manifest) = try fixture()
    XCTAssertEqual(root.lastPathComponent, "EDC926")
    XCTAssertEqual(manifest.folders[0].relativePath, "07 Jazz 12 & Under/03 Jessica Smith")
    let namespace = "00000000-0000-4000-8000-000000000001"
    XCTAssertEqual(try CompetitionFolders.identity(programme: namespace, kind: "section", number: "07"), "373a4923-5b88-5cbb-b7a9-8c50adc5c3da")
    XCTAssertEqual(try CompetitionFolders.identity(programme: namespace, kind: "section", number: "007"), try CompetitionFolders.identity(programme: namespace, kind: "section", number: "7"))
  }
  func testImprovisationPreparesOneSharedFolderAndMatchesVideoNumberOne() throws {
    let (root, manifest) = try fixture()
    var programme = manifest.programme
    programme.nodes[1].title = "12 Years & Under Jazz Improvisation"
    programme.nodes[2].title = "Improvisation"
    programme.nodes[2].number = "1"
    let destination = root.appendingPathComponent("shared-improvisation")
    try FileManager.default.createDirectory(at: destination, withIntermediateDirectories: false)
    let prepared = try LocalPreparation.prepare(programme: programme, pdf: nil, server: "test", destination: destination)
    let plan = try FolderPlan(programme: programme)
    XCTAssertEqual(plan.folders.map(\.relativePath), ["07 12 Years & Under Jazz Improvisation/01 Improvisation"])
    XCTAssertTrue(FileManager.default.fileExists(atPath: prepared.appendingPathComponent(plan.folders[0].relativePath).path))
    let saved = try ProgrammeCoding.decoder().decode(PreparedEvent.self, from: Data(contentsOf: prepared.appendingPathComponent("preparation.json")))
    let discovered = try CompetitionFolders.discover(root: prepared, base: saved)
    XCTAssertTrue(discovered.issues.isEmpty)
    XCTAssertEqual(discovered.manifest.folders.count, 1)
    XCTAssertEqual(discovered.manifest.folders[0].itemUuid, programme.nodes[2].uuid)
    XCTAssertEqual(CompetitionVideoNames.match(filename: "EDC926_07_01.mp4", relativePath: "file.mp4", programme: programme).itemUuid, programme.nodes[2].uuid)
  }
  func testDetectsExtraCompetitorsAndSectionsWithoutRenamingCaptureFolders() throws {
    let (root, manifest) = try fixture()
    let fm = FileManager.default
    try fm.createDirectory(at: root.appendingPathComponent("07 Jazz 12 & Under/04 Alex Jones"), withIntermediateDirectories: true)
    try fm.createDirectory(at: root.appendingPathComponent("08 Tap/01 Sam"), withIntermediateDirectories: true)
    let first = try CompetitionFolders.discover(root: root, base: manifest)
    let again = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertTrue(first.issues.isEmpty)
    XCTAssertEqual(first.manifest.folders.count, 3)
    XCTAssertEqual(first.manifest.programme.nodes.count, 6)
    XCTAssertEqual(first.manifest.folders.map(\.itemUuid), again.manifest.folders.map(\.itemUuid))
    XCTAssertTrue(fm.fileExists(atPath: root.appendingPathComponent("07 Jazz 12 & Under/04 Alex Jones").path))
    XCTAssertEqual(first.manifest.folders.first?.itemUuid, manifest.folders.first?.itemUuid)
  }
  func testRenamedCompetitorKeepsIdentityAndReportsObservedName() throws {
    let (root, manifest) = try fixture()
    let source = root.appendingPathComponent(manifest.folders[0].relativePath)
    let renamed = source.deletingLastPathComponent().appendingPathComponent("003 Jess Smith")
    try FileManager.default.moveItem(at: source, to: renamed)
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.manifest.folders[0].itemUuid, manifest.folders[0].itemUuid)
    XCTAssertEqual(found.manifest.programme.nodes.last?.title, "Jessica Smith")
    XCTAssertEqual(found.observed.last?.title, "Jess Smith")
    XCTAssertTrue(found.issues.isEmpty)
  }
  func testAmbiguousAndUnsafeFoldersAreFlaggedWithoutFollowingLinks() throws {
    let (root, manifest) = try fixture()
    let fm = FileManager.default
    try fm.createDirectory(at: root.appendingPathComponent("07 Jazz 12 & Under/003 Other"), withIntermediateDirectories: false)
    try fm.createDirectory(at: root.appendingPathComponent("Unknown folder"), withIntermediateDirectories: false)
    try fm.createSymbolicLink(at: root.appendingPathComponent("07 Jazz 12 & Under/04 Linked"), withDestinationURL: root)
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.manifest.folders.count, 0)
    XCTAssertEqual(found.issues.count, 3)
    XCTAssertTrue(found.issues.contains { $0.contains("Duplicate competitor") })
    XCTAssertTrue(found.issues.contains { $0.contains("symbolic link") })
    XCTAssertTrue(fm.fileExists(atPath: root.appendingPathComponent(manifest.folders[0].relativePath).path))
  }
  func testExistingDateSectionFoldersRemainReadable() throws {
    let (root, manifest) = try fixture()
    let fm = FileManager.default
    try fm.createDirectory(at: root.appendingPathComponent("2026-09-04"), withIntermediateDirectories: false)
    try fm.moveItem(at: root.appendingPathComponent("07 Jazz 12 & Under"), to: root.appendingPathComponent("2026-09-04/Section 07"))
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.manifest.folders[0].itemUuid, manifest.folders[0].itemUuid)
    XCTAssertTrue(found.issues.isEmpty)
  }
  func testVideoStationCanDiscoverFoldersWithoutJPEGs() async throws {
    let (root, manifest) = try fixture()
    let folder = root.appendingPathComponent("07 Jazz 12 & Under/04 Alex Jones")
    try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: false)
    try Data("test-only video placeholder".utf8).write(to: folder.appendingPathComponent("capture.mp4"))
    let library = try PhotoLibrary(root: root, manifest: manifest, quietInterval: 0)
    let scan = try await library.scan()
    XCTAssertEqual(scan.competition?.manifest.folders.count, 2)
    XCTAssertTrue(scan.photos.isEmpty)
    XCTAssertEqual(scan.competition?.observed.count, 3)
  }
  func testMultipleDaysKeepDayFoldersAndFlatSectionsAreNotAssignedToAnAssumedDay() throws {
    let (root, single) = try fixture()
    var programme = single.programme
    let day = ProgrammeNode(uuid: UUID().uuidString, kind: "day", title: "Saturday", date: "2026-09-05")
    let section = ProgrammeNode(uuid: UUID().uuidString, parentUuid: day.uuid, kind: "section", title: "Tap", number: "08")
    let item = ProgrammeNode(uuid: UUID().uuidString, parentUuid: section.uuid, kind: "item", title: "Alex", number: "03")
    programme.nodes += [day, section, item]
    let plan = try FolderPlan(programme: programme)
    XCTAssertEqual(plan.folders.map(\.relativePath), ["01 Friday/07 Jazz 12 & Under/03 Jessica Smith", "02 Saturday/08 Tap/03 Alex"])
    let manifest = PreparedEvent(server: single.server, programme: programme, folders: plan.folders, preparedAt: single.preparedAt, hasPdf: false)
    let unresolved = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertTrue(unresolved.manifest.folders.isEmpty)
    XCTAssertTrue(unresolved.issues.contains { $0.contains("Unmatched day") })
    try FileManager.default.createDirectory(at: root.appendingPathComponent("01 Friday"), withIntermediateDirectories: false)
    try FileManager.default.moveItem(at: root.appendingPathComponent("07 Jazz 12 & Under"), to: root.appendingPathComponent("01 Friday/07 Jazz 12 & Under"))
    try FileManager.default.createDirectory(at: root.appendingPathComponent(plan.folders[1].relativePath), withIntermediateDirectories: true)
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertTrue(found.issues.isEmpty)
    XCTAssertEqual(found.manifest.folders.count, 2)
    XCTAssertEqual(CompetitionVideoNames.match(filename: "EDC926_07_03.mp4", relativePath: "file.mp4", programme: programme).itemUuid, single.programme.nodes.last?.uuid)
    XCTAssertEqual(CompetitionVideoNames.match(filename: "EDC926_08_03.mov", relativePath: "file.mov", programme: programme).itemUuid, item.uuid)
  }

  func testPreparingAnExistingOneDayFolderPreservesTheOlderDayLayout() throws {
    let (root, manifest) = try fixture()
    let fm = FileManager.default
    try fm.createDirectory(at: root.appendingPathComponent("01 Friday"), withIntermediateDirectories: false)
    try fm.moveItem(at: root.appendingPathComponent("07 Jazz 12 & Under"), to: root.appendingPathComponent("01 Friday/07 Jazz 12 & Under"))
    let old = PreparedEvent(server: manifest.server, programme: manifest.programme,
      folders: try FolderPlan(programme: manifest.programme, includeSingleDay: true).folders, preparedAt: manifest.preparedAt, hasPdf: false)
    try ProgrammeCoding.encoder().encode(old).write(to: root.appendingPathComponent("preparation.json"))
    let media = root.appendingPathComponent(old.folders[0].relativePath).appendingPathComponent("keep.txt")
    try Data("keep".utf8).write(to: media)
    let prepared = try LocalPreparation.prepare(programme: manifest.programme, pdf: nil, server: manifest.server, destination: root.deletingLastPathComponent())
    XCTAssertEqual(prepared, root)
    XCTAssertEqual(try Data(contentsOf: media), Data("keep".utf8))
    let found = try CompetitionFolders.discover(root: root, base: old)
    XCTAssertEqual(found.manifest.folders.map(\.relativePath), old.folders.map(\.relativePath))
    XCTAssertTrue(found.issues.isEmpty)
  }

  func testVideoFilenameMatchingIsVisibleAndDoesNotReadOrMoveVideoBytes() throws {
    let (root, manifest) = try fixture()
    let name = "EDC926_07_03.mp4"
    let bytes = Data("test-only placeholder, not playable video".utf8)
    try bytes.write(to: root.appendingPathComponent(name))
    try bytes.write(to: root.appendingPathComponent("OTHER_07_03.mov"))
    try bytes.write(to: root.appendingPathComponent("EDC926_07_99.mov"))
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.videos.count, 3)
    XCTAssertEqual(found.videos.first { $0.relativePath == name }?.itemUuid, manifest.programme.nodes.last?.uuid)
    XCTAssertEqual(found.videos.filter { $0.itemUuid == nil }.count, 2)
    XCTAssertEqual(try Data(contentsOf: root.appendingPathComponent(name)), bytes)
    XCTAssertEqual(CompetitionVideoNames.match(filename: "edc926_7_003.MOV", relativePath: "test", programme: manifest.programme).itemUuid, manifest.programme.nodes.last?.uuid)
    XCTAssertEqual(CompetitionVideoNames.match(filename: "EDC926_07_03a.mp4", relativePath: "test", programme: manifest.programme).itemUuid, manifest.programme.nodes.last?.uuid)
    XCTAssertNil(CompetitionVideoNames.match(filename: "EDC926_01_07_03.mp4", relativePath: "test", programme: manifest.programme).itemUuid)
  }

  func testVideoFilenameConflictingWithItsCompetitorFolderIsFlagged() throws {
    let (root, manifest) = try fixture()
    let extra = root.appendingPathComponent("07 Jazz 12 & Under/04 Alex")
    try FileManager.default.createDirectory(at: extra, withIntermediateDirectories: false)
    try Data("test-only".utf8).write(to: extra.appendingPathComponent("EDC926_07_03.mp4"))
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.videos.count, 1)
    XCTAssertNil(found.videos[0].itemUuid)
    XCTAssertEqual(found.videos[0].label, "Filename and containing folder disagree")
  }

  func testSingleDaySectionNamedFridayIsNotMistakenForADayWrapper() throws {
    let (root, original) = try fixture()
    var programme = original.programme
    programme.nodes[1].number = "01"
    programme.nodes[1].title = "Friday"
    let manifest = PreparedEvent(server: original.server, programme: programme,
      folders: try FolderPlan(programme: programme).folders, preparedAt: original.preparedAt, hasPdf: false)
    try FileManager.default.moveItem(at: root.appendingPathComponent("07 Jazz 12 & Under"), to: root.appendingPathComponent("01 Friday"))
    let found = try CompetitionFolders.discover(root: root, base: manifest)
    XCTAssertEqual(found.manifest.folders.first?.relativePath, "01 Friday/03 Jessica Smith")
    XCTAssertTrue(found.issues.isEmpty)
  }

}
