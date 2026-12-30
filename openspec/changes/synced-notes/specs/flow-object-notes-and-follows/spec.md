## ADDED Requirements

### Requirement: A copied note keeps a link to its source (REQ-SYN-001)

A note SHALL be able to carry a source link: the source `system`, its `externalId`, a `url`,
the source's own `version` or last-modified time, and free `metadata`. The link SHALL be stored
in the note's metadata under `sourceLink`, the `externalId` SHALL also stay under the top-level key
`externalId`, and a note read through the note API SHALL show the link as `sourceLink`. The
object-note step SHALL take the templates `sourceSystem`, `sourceUrl`, `sourceVersion` and the
map `metadata` (each value a template).

#### Scenario: A copied comment keeps its URL and version
- **GIVEN** an object-note step with `externalId: "{{c.id}}"`, `sourceSystem: tracker`, `sourceUrl: "{{c.url}}"` and `sourceVersion: "{{c.updated}}"`
- **WHEN** it writes the comment `c-1`
- **THEN** the note's `sourceLink` holds `system: tracker`, `externalId: c-1`, the URL and the version
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, NoteSourceTest)

### Requirement: An author without an account is written as an external actor (REQ-SYN-002)

With `unknownAuthor: external`, an object-note step run by an administrator SHALL write a note
whose `author` does not resolve to an enabled account with actor type `external`, the rendered
`author` as actor id, and `authorName` (default: the actor id) as display name, stored in the
note's metadata. An author that resolves to an enabled account SHALL stay a `users` note. The
default `unknownAuthor: refuse` keeps refusing such an author. A note read through the API SHALL
show an external actor's stored display name and `isExternal: true`. The note API SHALL never
write an external actor.

#### Scenario: An unknown author becomes an external actor
- **GIVEN** an administrator run and a step with `author: "{{c.author.id}}"`, `authorName: "{{c.author.name}} (tracker)"` and `unknownAuthor: external`
- **WHEN** the author id is not an account
- **THEN** the note's actor is `external` / that id, and it reads with that display name and `isExternal: true`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, NoteServiceTest)

### Requirement: A copied note keeps the source's creation time (REQ-SYN-003)

The object-note step SHALL take a `createdAt` template; a value that parses as a date SHALL be the
note's creation time, so the timeline orders copied notes as the source did. An unparsable value
SHALL fail the item.

#### Scenario: The source's time is kept
- **WHEN** a step writes a note with `createdAt: "2024-03-01T09:30:00+00:00"`
- **THEN** the note's `createdAt` is that time
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (NoteServiceTest)

### Requirement: One failing note fails its item, not the run (REQ-SYN-004)

The object-note step SHALL check dedupe before it resolves the author, so a note already present
is `present` even when its author no longer resolves. An item whose note cannot be written SHALL
leave the step with `_note: {outcome: failed, reason}` and the run SHALL go on, unless the step
sets `failFast: true`. A refusal to touch the object stays a failure of the step.

#### Scenario: A bad author fails only its item
- **GIVEN** three items, the second with an author that is no account and `unknownAuthor: refuse`
- **WHEN** the step runs
- **THEN** the outcomes are `created`, `failed` with the reason, `created`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A source visibility maps to a note visibility and audience (REQ-SYN-005)

The object-note step SHALL take a `sourceVisibility` template and a `visibilityMap` from source
visibility to a note visibility (`internal`, `public`) or to `{visibility, audienceGroups}`. A
rendered source visibility found in the map SHALL decide the note's visibility and audience;
otherwise the step's `visibility` applies with no audience. A map entry naming no note
visibility SHALL be refused when the step is configured.

#### Scenario: A restricted comment stays with its group
- **GIVEN** `visibilityMap: {staff: internal, developers: {visibility: internal, audienceGroups: [dev]}}` and `visibility: public`
- **WHEN** comments restricted to `staff`, to `developers` and not restricted are written
- **THEN** the notes are internal, internal for group `dev`, and public
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A sync can adopt notes an earlier import wrote without a source id (REQ-SYN-006)

With `adopt: true` or `adopt: only` (which needs `dedupe: externalId`), an object-note step SHALL
look, for a comment whose source id the object does not carry yet, at the object's notes without
a source id. Texts SHALL be compared with whitespace collapsed; a note of at least 990
characters (the 1,000-character cut of an earlier import, less a trimmed space or an added
marker) SHALL also match a comment that starts with its text, ignoring a trailing `...`, `…` or
`[...]` the cut added. Exactly one match SHALL be
linked to the comment's source (its `externalId` and source link written into its metadata, its
text and author unchanged) with outcome `adopted`, and SHALL not be adopted again in that
firing. Two or more matches SHALL be left alone with outcome `ambiguous`. A note already
carrying the source id is `present`. Without a match, `adopt: true` writes the note and
`adopt: only` writes nothing, with outcome `unmatched`.

#### Scenario: Notes from an earlier import are linked, not copied again
- **GIVEN** an object with un-linked notes "Two  words" and "Same", "Same"
- **WHEN** an adopting step receives comments `c-1` "Two words" and `c-2` "Same"
- **THEN** the first note is linked to `c-1` (`adopted`), and `c-2` is `ambiguous`; no note is written
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A sync brings a synced note's text in line with its source (REQ-SYN-007)

`NoteWriterInterface::syncNote(noteId, draft)` SHALL rewrite a note's text to the draft's text only when the note carries the draft's source id. The text the note loses SHALL be kept as a version, recorded as edited by the note's own author. A note of another source, or a note written here, SHALL be refused with 409 and left unchanged. A locked note SHALL be refused. A note whose text already matches SHALL NOT be saved. This is the kernel half of the inbound `sync` mode; the object-note step uses it in a later slice.

#### Scenario: an edited source comment rewrites its synced note
- GIVEN a note linked to source id `c-1` with the text "Old text"
- WHEN a sync brings it in line with source id `c-1` and the text "New text"
- THEN the note reads "New text", "Old text" is kept as a version by the note's author, and `synced` is true
- @e2e exclude note sync service behaviour with no screen of its own; covered by PHPUnit (NoteSyncingTraitsTest::testASyncWithNewTextRewritesSavesAndAnnouncesTheEdit), green 2026-12-22

#### Scenario: a note of another source is never rewritten
- GIVEN a note linked to `c-2`, and a note written here
- WHEN a sync for `c-1` targets either
- THEN it is refused with 409 and nothing is saved
- @e2e exclude note sync service behaviour with no screen of its own; covered by PHPUnit (NoteSyncingTraitsTest::testASyncOfANoteFromAnotherSourceOrWrittenHereIsRefusedAndSavesNothing), green 2026-12-22

### Requirement: An administrator links a note to its source through the note API (REQ-SYN-008)

An update of a note (`PUT .../notes/{noteId}`) whose payload carries `sourceLink` SHALL only link that note to its source: the link's `externalId`, `system`, `url`, `version` and `metadata` are written into the note's metadata through `NoteWriterInterface::linkNote`, and its text, author and visibility stay as they are. Only a Nextcloud administrator SHALL do this; any other caller SHALL be refused with 403 and the note left unchanged, because the source link is what a sync trusts when it rewrites a note. A `sourceLink` without an `externalId` SHALL be refused with 400.

#### Scenario: an administrator links an imported note to its source
- GIVEN a note an earlier import wrote without a source id
- WHEN an administrator updates it with `sourceLink` `{system: "tracker", externalId: "c-1"}`
- THEN the note carries `c-1` as its source id and its text is unchanged
- @e2e exclude admin-only API field without UI; covered by PHPUnit (NoteSourceLinkingTest)

#### Scenario: a plain user cannot link a note
- GIVEN a signed-in user who is no administrator
- WHEN they update a note with a `sourceLink`
- THEN it is refused with 403 and the note is not linked
- @e2e exclude admin-only API field without UI; covered by PHPUnit (NoteSourceLinkingTest)

### Requirement: A note edited or deleted here starts the flows that sync it outward (REQ-SYN-009)

After a note's edit is stored (through the note API or a sync rewrite) and after a note is deleted, `NoteService` SHALL dispatch `ObjectNoteChangedEvent` with the object, the note id, the change (`edited` or `deleted`) and the note's visibility. A refused change (a locked note, a sync that changes nothing) SHALL dispatch nothing. The flow trigger listener SHALL fire `object.noteEdited` or `object.noteDeleted` against the note's object, with `noteId` and `visibility` plus `writtenByRun`/`writtenByFlow` when a flow run made the change, so a trigger that lists the syncing flow in `ignoreWritesFrom` does not start on the sync's own write and no loop forms. Both ids are in the event catalog and are valid `trigger-object` events.

#### Scenario: an edit made here starts the outward flow
- GIVEN a published flow triggered by `object.noteEdited` with `ignoreWritesFrom: [inbound-sync]`
- WHEN a user edits a synced note
- THEN the flow starts with the note's id and visibility in its context

#### Scenario: the sync's own rewrite does not loop back
- GIVEN the same flow
- WHEN the `inbound-sync` flow's run rewrites the note's text from its source
- THEN `object.noteEdited` fires with `writtenByFlow: inbound-sync` and the outward flow does not start
- @e2e exclude flow engine trigger without UI of its own; covered by PHPUnit (FlowTriggerOriginTest, NoteServiceNoteChangedEventTest)

#### Scenario: a deleted note is announced once it is gone
- GIVEN a note that is not locked
- WHEN it is deleted
- THEN `object.noteDeleted` fires after the delete; a locked note is neither deleted nor announced
- @e2e exclude flow engine trigger without UI of its own; covered by PHPUnit (NoteServiceNoteChangedEventTest)

### Requirement: A sync applies the newest source version and records a conflict (REQ-SYN-010)

A synced note SHALL remember the source version it was last written from (`sourceLink.version`) and a fingerprint of the text it was synced to (metadata `syncedText`). A sync whose source version is not newer than the stored one SHALL change nothing, so an out-of-order or replayed delivery cannot undo a newer one. Versions SHALL compare as numbers when both are numeric, as times when both are dated, and otherwise as text; a sync or note without a version SHALL apply as before. A newer version SHALL win (last writer wins). When the note's text was edited here since its last sync, the edit SHALL be overwritten, kept as a version, and recorded in metadata `syncConflict` with the resolution, both versions and the fingerprint of the local text; the next sync without a local edit SHALL clear it.

#### Scenario: a stale delivery is ignored
- GIVEN a note synced from version 3
- WHEN a sync arrives with version 2 or 3
- THEN the note and its stored version stay as they are
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (NoteSyncOrderTest)

#### Scenario: a newer source edit wins over a local edit
- GIVEN a note synced from version 3 and edited here since
- WHEN a sync arrives with version 4
- THEN the note takes the source's text, the edited text is kept as a version, and `syncConflict` records resolution `source`, previous version 3 and source version 4
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (NoteSyncOrderTest)

### Requirement: A dry run reports what a note step would do (REQ-SYN-011)

The object-note step SHALL implement `IFlowWriteSimulation`. In a dry run it SHALL decide every item's outcome exactly as a real run does (dedupe, adopt, sync, the author and per-item failures) and write nothing: no note is posted, linked or rewritten. Each item SHALL keep its note outcome under `_note` and carry a `_write` record the run counts: `created` as created, `updated` and `adopted` as updated, `present` as unchanged, `ambiguous` and `unmatched` as skipped, `failed` as failed with its reason. A simulated sync SHALL report `updated` when the note's text differs from the source's.

#### Scenario: an adopting dry run counts its outcomes without writing
- GIVEN an object with one unlinked note "Two words", two unlinked notes "Same" and one note linked to `c-3`
- WHEN a dry run of an adopting step brings `c-1` "Two words", `c-2` "Same", `c-3` "Old" and `c-4` "New"
- THEN the outcomes are adopted, ambiguous, present and created, the `_write` outcomes updated, skipped, unchanged and created, and no note is posted or linked
- @e2e exclude flow engine dry run without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: Adopting a note can set its author (REQ-SYN-012)

The object-note step SHALL accept `adoptAuthor: true`. With it, a note the step adopts SHALL be filed under the step's resolved author (`author`, with `unknownAuthor: external` for an author without an account) through `NoteWriterInterface::attributeNote`, before it is linked. An external author SHALL keep the shown name the step writes for a new note (`authorName`, else the actor id); an account SHALL carry no shown name, and one left by an earlier external author SHALL be dropped. The note's text and source link SHALL stay as they are. Without `adoptAuthor` an adopted note SHALL keep its author. A dry run SHALL attribute nothing. A blank actor SHALL be refused (400). Only flows attribute notes; the note API offers no attribution.

#### Scenario: an adopted note takes the source's external author
- GIVEN an object with one unlinked note "Same" written by the import account
- WHEN a step with `adopt: true`, `adoptAuthor: true`, `unknownAuthor: external` and author `u-7` named "Remco (tracker)" brings `c-1` "Same"
- THEN the outcome is adopted, the note is linked to `c-1` and filed under external actor `u-7` with shown name "Remco (tracker)"
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, NoteServiceTest)

#### Scenario: without adoptAuthor the author stays
- GIVEN the same object
- WHEN a step with `adopt: true` and author `anna` but without `adoptAuthor` brings `c-1` "Same"
- THEN the note is linked and its author is not changed
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A sync marks a note whose source was deleted (REQ-SYN-013)

The object-note step SHALL accept `deleted`, a template that renders `1`, `true` or `yes` for a comment the source deleted. With `sync: true` and `dedupe: externalId`, the note the object has under that source id SHALL be marked: its source link (written through `NoteWriterInterface::linkNote`) SHALL carry metadata `sourceDeleted: "true"`, its text and author SHALL stay, and the outcome SHALL be `deleted`. Nextcloud comments have no soft delete, so the note stays in the object's history and the note read model SHALL show `sourceDeleted: true`. A note already marked SHALL stay `present`. A deleted comment SHALL never write a note: with no note under its source id the outcome SHALL be `absent`. Without `sync` the note SHALL stay as it is (`present`). A deleted comment MAY come without text. A dry run SHALL report `deleted` (counted as deleted) and mark nothing.

#### Scenario: a comment deleted at the source marks its note
- GIVEN an object whose note 1 carries source id `c-1`
- WHEN a step with `sync: true`, `dedupe: externalId` and `deleted: {{comment.deleted}}` brings `c-1` with `deleted: true` and `c-9` with `deleted: true`
- THEN `c-1`'s outcome is deleted and note 1's source link carries `sourceDeleted`, `c-9`'s outcome is absent, and no note is written or rewritten
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, NoteSyncFieldsTest)

#### Scenario: a dry run reports the delete
- GIVEN the same object
- WHEN a dry run of that step brings `c-1` with `deleted: true`
- THEN the outcome is deleted, the `_write` outcome deleted, and nothing is linked
- @e2e exclude flow engine dry run without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A synced note is on the timeline under its source's author and time (REQ-SYN-014)

A note the object-note step creates, rewrites through `sync` or adopts SHALL get its object's timeline record, as a note written through the notes endpoint does, so it is in the timeline and the entry search. The record SHALL be written through the Kernel contract `SyncedNoteTimelineInterface` from the stored note, never from the step's payload: its author SHALL be the note's account for a user note, `external:<name>` for an external actor (a colon never occurs in a Nextcloud user id), and none for any other actor; it SHALL never be the run's owner. Its time SHALL be the note's creation time, so the timeline keeps the source's order. A note that already has a record SHALL have that record brought in line (text, author, time), never a second one. The timeline API SHALL return `authorExternal: true` and `authorDisplayName` for a record with an external author, so a reader shows the name without an account lookup. A dry run SHALL record nothing. No mention SHALL be applied and no reference recorded for such a note, so a sync that loads many comments notifies nobody. A record that cannot be written SHALL be logged and SHALL NOT fail the note's item.

#### Scenario: a synced comment by an external author is on the timeline
- GIVEN a step with `unknownAuthor: external` that writes note 7 by "Jane Jira" with creation time 2024-03-01T09:30:00Z
- WHEN the step runs as `run-owner`
- THEN the object's timeline has a record for comment 7 with author `external:Jane Jira`, created 2024-03-01T09:30:00Z, and the API returns it with `authorExternal: true` and `authorDisplayName` "Jane Jira"
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (SyncedNoteTimelineTest, ObjectNoteNodeTest)

#### Scenario: a synced or adopted note refreshes its record
- GIVEN note 1 with a record, and an un-linked note 40 with the text "Two words"
- WHEN a syncing step rewrites note 1 and an adopting step adopts note 40
- THEN both notes' records are written or brought in line, and a note left `present` is not recorded again
- @e2e exclude flow engine sync without UI of its own; covered by PHPUnit (SyncedNoteTimelineTest, ObjectNoteNodeTest)

#### Scenario: a dry run puts nothing on the timeline
- GIVEN the same step
- WHEN it runs as a dry run
- THEN no record is written
- @e2e exclude flow engine dry run without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A sync adopts a cut-off note as the first part of a long comment (REQ-SYN-015)

An earlier import cut long comments at about 1,000 characters, while a sync splits a long
comment into labelled parts with source ids `<comment id>#<n>`, so neither the whole comment nor
part 1 equals the cut note. An object-note step SHALL take an optional `adoptText` template: the
text a note is matched against for adoption, instead of its own text. A package renders the whole
comment there for part 1. When an adopted note's text differs from the note's own text (with
whitespace collapsed), the step SHALL rewrite it to that text through the sync path
(`syncNote`), so the cut note becomes part 1 and only parts 2..n are written: the object ends
with the whole comment and no duplicate. A dry run SHALL report the note as `adopted` and
rewrite nothing. Only an un-linked note can be adopted this way, and two candidates stay
`ambiguous`.

#### Scenario: A cut-off note becomes part 1 of the long comment
- **GIVEN** an object with an un-linked note holding the first 1,000 characters of a comment, followed by ` [...]`
- **WHEN** an adopting step receives parts `c-1#1`, `c-1#2` and `c-1#3`, with `adoptText` the whole comment
- **THEN** the note is linked to `c-1#1` and rewritten to part 1's text (`adopted`), and parts 2 and 3 are `created`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

#### Scenario: A dry run counts the cut-off note as adopted
- **GIVEN** the same object
- **WHEN** the step runs as a dry run
- **THEN** part 1 is `adopted`, nothing is linked or rewritten, and nothing is written
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A real run reports its note outcome counts (REQ-SYN-016)

A note step that really writes SHALL put the same outcome counts on its step report as its
dry run does (`outcomes`: created, updated, unchanged, skipped, failed, with an adopted note
counted as updated, a present one as unchanged and an ambiguous or unmatched one as skipped),
so a backfill can be checked from the run log without a database query. The items it hands on
are not changed by this: a later step still sees the `_write` record it inherited.

#### Scenario: A real backfill shows its note counts
- **GIVEN** a note step receiving three items: one new comment, one already present, one that fails
- **WHEN** the step runs for real
- **THEN** its step report holds `outcomes` with created 1, unchanged 1 and failed 1
- **AND** the items carry `_note` and no new `_write` record
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

### Requirement: A flow or migration removes a note's source link (REQ-SYN-017)

`NoteWriterInterface::unlinkNote(noteId)` SHALL remove a note's source id, its source link (with the source's own metadata, such as a source version or an author id) and the text it was synced to. The note SHALL keep its text, author, visibility and the rest of its metadata. The call SHALL be silent: it dispatches no `ObjectNoteChangedEvent`, so no flow starts. A note without a source link SHALL be returned unchanged and nothing is saved. The call is for flows and migrations, never for a user through the UI.

#### Scenario: a note's source link is removed
- GIVEN a note that carries a source id, a source link with the source's metadata and a synced text
- WHEN `unlinkNote` runs for it
- THEN the note keeps its text, author and visibility, carries none of those values, is saved once, and no note event is dispatched
- @e2e exclude contract call for flows and migrations without UI of its own; covered by PHPUnit (NoteServiceTest)

#### Scenario: a note without a source link is left alone
- GIVEN a note with no source id and no source link
- WHEN `unlinkNote` runs for it
- THEN the note is returned unchanged and nothing is saved
- @e2e exclude contract call for flows and migrations without UI of its own; covered by PHPUnit (NoteServiceTest)
