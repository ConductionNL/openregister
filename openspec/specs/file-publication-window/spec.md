---
status: implemented
---

# File Publication Window

## Purpose

A file carries its own publication window (`publicationDate`, `depublicationDate`), so an attachment needs no separate document object: the window decides when the file is public, a depublication date expires its public share, and the file API reports the window rather than the file's creation time. Archived from the change file-publication-window (5 Dec 2026).

## Requirements

### Requirement: A file carries its own publication window (REQ-FPW-101)

A file MUST be able to declare when it becomes public and when it stops being
public, independently of the object it is attached to. Without this an
attachment can only be published or not published, which is why apps grew a
separate `document` object to hold the dates.

Both bounds are nullable, and each null means something specific:

- No publication date means the file was NEVER published. It MUST NOT default to
  the file's creation time. A file that exists is not a file that was published.
- A publication date in the future means not yet.
- No depublication date means no end date. It MUST NOT be read as an end date in
  the past.

The window is inclusive at the start and exclusive at the end, so a file
published and depublished at the same instant is not public.

#### Scenario: A file with no publication date is not published

- **GIVEN** a file whose `published` is null
- **WHEN** its publication state is evaluated
- **THEN** it is not published, whatever its creation time.
- @e2e exclude {no screen: no page reads or sets a file's publication window (the Files tab icons follow the share only); asserted by FilePublicationWindowTest::testAFileWithNoPublicationDateIsNotPublished}

#### Scenario: A future publication date is not yet published

- **GIVEN** a file published tomorrow
- **WHEN** its publication state is evaluated today
- **THEN** it is not published.
- @e2e exclude {no screen: no page reads or sets a file's publication window; asserted by FilePublicationWindowTest::testAFuturePublicationDateIsNotYetPublished}

#### Scenario: No depublication date means it stays published

- **GIVEN** a published file whose `depublished` is null
- **WHEN** its publication state is evaluated
- **THEN** it is published.
- @e2e exclude {no screen: no page reads or sets a file's publication window; asserted by FilePublicationWindowTest::testNoDepublicationDateMeansItStaysPublished}

#### Scenario: A passed depublication date ends publication

- **GIVEN** a file published yesterday and depublished this morning
- **WHEN** its publication state is evaluated now
- **THEN** it is not published.
- @e2e exclude {no screen: no page reads or sets a file's publication window; asserted by FilePublicationWindowTest::testAPassedDepublicationDateEndsPublication}

### Requirement: A depublication date expires the public share (REQ-FPW-102)

Publishing a file with a depublication date MUST set that date as the public
share's expiration. Recording the date only on the OpenRegister side would leave
a public URL that still serves the file, and a URL that still works is not a
depublication.

#### Scenario: The share carries the end of the window

- **WHEN** a file is published with a depublication date
- **THEN** the created public share carries that date as its expiration.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\File\FilePublishingHandlerTest::testTheShareCarriesTheEndOfTheWindow

#### Scenario: No depublication date leaves the share open

- **WHEN** a file is published with no depublication date
- **THEN** the share has no expiration.
- @e2e exclude {no screen: the share row's expiration is not shown on any page; asserted by FileMapperPublishFileCharacterisationTest::testANewPublicationWritesAReadOnlyPublicLinkShare}

### Requirement: The file API reports the window, not the creation time (REQ-FPW-103)

The formatted file MUST report `published`, `depublished` and a computed
`isPublished`. It MUST NOT report the creation time under `published`: doing so
made every file that had ever existed look published, and made "not published"
unrepresentable.

The creation time remains available under `created`.

#### Scenario: An unpublished file reports no publication date

- **GIVEN** a file that was never published
- **WHEN** it is formatted
- **THEN** `published` is null and `isPublished` is false
- **AND** `created` carries its creation time.
- @e2e exclude {no screen: the publication fields of a file's metadata are not shown on any page; asserted by FileFormattingHandlerOrMetadataTest::testWithoutAMapperThePublicationFieldsStayUnpublished and FilePublicationWindowTest::testAnUnpublishedFileSerialisesNulls}

### Requirement: Publishing records the window (REQ-FPW-104)

Publishing a file MUST record its publication window: `published` is the moment
of publishing and `depublished` is the end the caller gave, or null for no end.
Without this every published file keeps `published` null, so the file API
reports a file with a working public link as never published, and no caller can
set the depublication date REQ-FPW-102 turns into the share's expiration.

The file batch route (`POST /api/objects/{register}/{schema}/{id}/files/batch`,
action `publish`) takes an optional `depublished`: an ISO 8601 date
(`2027-03-01`) or date-time (`2027-03-01T00:00:00+01:00`). A value that cannot be
read, or that is not in the future, refuses the whole batch with 400 before any
file is published. Unpublishing a file ends its recorded window at that moment
and keeps when it started; a file that never recorded a publication gets no
window.

#### Scenario: Publishing with a depublication date

- **WHEN** a file is published with `depublished` one month ahead
- **THEN** its `published` is the moment of publishing, its `depublished` is that date, `isPublished` is true
- **AND** the public share expires on that date.
- @e2e exclude {no screen: the Files tab publishes without a date and does not show the window; asserted by FilePublishingHandlerTest::testPublishingRecordsTheWindowAndTheShareExpiresAtItsEnd and FileBatchHandlerTest::testAPublishBatchPassesItsDepublicationDate}

#### Scenario: Publishing without a depublication date

- **WHEN** a file is published without `depublished`
- **THEN** its `published` is the moment of publishing and `depublished` stays null.
- @e2e exclude {no screen: the publication window is not shown on any page; asserted by FilePublishingHandlerTest::testPublishingWithoutAnEndLeavesTheShareOpen}

#### Scenario: A depublication date in the past is refused

- **WHEN** a publish batch names a `depublished` that is not in the future
- **THEN** the batch answers 400 and no file in it is published.
- @e2e exclude {no screen: the Files tab publishes without a date, so a past depublication date can only be sent to the publish batch API; asserted by FileBatchHandlerTest::testAPastDepublicationDateRefusesTheBatch and FilePublishingHandlerTest::testAPastDepublicationDateIsRefusedAndNothingIsShared}

#### Scenario: Unpublishing ends the window

- **GIVEN** a file published ten days ago
- **WHEN** it is unpublished
- **THEN** its `published` is unchanged, its `depublished` is the moment of unpublishing and `isPublished` is false.
- @e2e exclude {no screen: the recorded publication window is not shown on any page; asserted by FilePublishingHandlerTest::testUnpublishingEndsTheRecordedWindow}
