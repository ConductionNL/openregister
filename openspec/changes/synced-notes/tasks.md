# Tasks

- [x] 1. Source link on a note: `NoteSource` value, `NoteDraft::withSource()`, stored under
      metadata `sourceLink` (plus top-level `externalId` as before), read back as `sourceLink`.
- [x] 2. External author: `unknownAuthor: external` on the object-note step; actor type
      `external`, display name in metadata `actorDisplayName`; the note read model shows it.
- [x] 3. Original creation time: `NoteDraft::withCreatedAt()`, step key `createdAt`.
- [x] 7. Dedupe before the author check; a failing note is a failed item unless `failFast`.
- [x] 2b. Frontend: dossiq timeline, NC comment panel and nextcloud-vue note components render
      an `external` actor (name, no avatar link, no profile link).
  - [x] nextcloud-vue `CnNotesCard` / `CnNotesTab` (nextcloud-vue#3640, merged).
  - [x] dossiq timeline and the Nextcloud comment panel (the panel resolves an actor's name only
        by its type and id: a display-name resolver for `external` needs the name in the id or
        a lookup).
    - [x] Checked live (NC35, main 3a93ed63): the note API and CnNotesCard/CnNotesTab render an
          external actor; the Nextcloud comment panel lists only `files` comments, so object notes
          never appear there (n/a). Gap found: a flow-written note got NO timeline record.
    - [x] 2b-i. A note the object-note step creates, syncs or adopts gets its timeline record
          through the Kernel contract `SyncedNoteTimelineInterface`, under the note's own author
          (an account, or `external:<name>`) and creation time, never the run owner; an existing
          record is brought in line; a dry run records nothing; no mention or reference is derived
          (REQ-SYN-014).
    - [x] 2b-ii. nextcloud-vue `CnTimelineManage`: show `authorDisplayName` for an entry with
          `authorExternal: true` without a user lookup (nextcloud-vue#3645).
- [x] 4. Inbound `sync` mode (update on newer version, soft delete); outbound note events with
      `writtenByRun`/`writtenByFlow` for `ignoreWritesFrom`; last-writer-wins with the
      conflict in metadata.
  - [x] 4a. Inbound text sync (`syncNote`, step key `sync`).
  - [x] 4b. Outbound events: `ObjectNoteChangedEvent` → triggers `object.noteEdited` /
        `object.noteDeleted` with the writing run and flow.
  - [x] 4c-i. Last-writer-wins on the source version (`NoteSyncOrder`, `NoteSourceVersions`):
        a stale or repeated version changes nothing; a newer one wins; a local edit since the
        last sync is overwritten, kept as a version and recorded in metadata `syncConflict`
        (REQ-SYN-010).
  - [x] 4c-ii. Inbound soft delete when the source deletes: step key `deleted` (with `sync`); the
        note keeps its text, its source link is marked `sourceDeleted` and the read model shows
        `sourceDeleted: true`; outcomes `deleted` / `absent`, a dry run marks nothing (REQ-SYN-013).
- [x] 5. Visibility map from source visibility to note visibility and audience.
- [x] 6. `adopt: true|only` with normalised-text and prefix matching; outcomes adopted /
      unmatched / ambiguous / present (already linked); `NoteWriterInterface::linkNote`.
- [x] 6c. Adopt a note an earlier import cut at about 1,000 characters as part 1 of a long
      comment: step key `adoptText` (the whole comment), a trailing `...`/`…`/`[...]` ignored, the
      adopted note rewritten to part 1's text through `syncNote`; a dry run reports `adopted`
      (REQ-SYN-015).
- [x] 6b. Adopt also sets the actor of an adopted note; `IFlowWriteSimulation` dry run that
      reports the adopt counts without writing (after WP1a merges).
  - [x] 6b-i. Dry run: `ObjectNoteNode::simulate` decides every outcome with a non-writing
        `ObjectNotePosting` and marks `_write` (`ObjectNoteWriteOutcome`) (REQ-SYN-011).
  - [x] 6b-ii. Adopt sets the adopted note's actor: `adoptAuthor: true` files it under the step's author
        (`NoteWriterInterface::attributeNote`, `NoteAttribution`), never in a dry run (REQ-SYN-012).
- [x] 8. Set the source link through the note API (`NoteEditing::update`) for administrators:
      a payload with `sourceLink` links the note (`NoteSourceLinking`, `TimelineAudience::readerIsAdministrator`).
- [x] 9. A real note run puts the same `outcomes` counts on its step report as its dry run (`ObjectNoteWriteOutcome::report`), without changing its items (REQ-SYN-016, iafc-or-hygiene).
- [x] 10. Remove a note's source link for flows and migrations: `NoteWriterInterface::unlinkNote`
      (`NoteExternalId::clear`, `NoteSyncFields::unlink`); silent, and a note without a link is not
      saved (REQ-SYN-017, openregister#20970).
