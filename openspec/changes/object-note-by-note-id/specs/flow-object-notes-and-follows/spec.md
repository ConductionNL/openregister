## ADDED Requirements

### Requirement: A note step can find its note by note id

The object-note step SHALL accept `dedupe: noteId` with a `noteId` key, and SHALL then find the note it means by that id instead of by an outside id, so a note can be synced without carrying the source's comment id.

#### Scenario: A step that names a note on the object skips it
- GIVEN a note step with `dedupe: noteId` and `noteId` set to a note on the object
- WHEN the step runs
- THEN no note is created and the outcome is `present` with that `noteId`

#### Scenario: A named note is synced when its text changed
- GIVEN a note step with `dedupe: noteId`, `noteId` set and `sync: true`, and a different message
- WHEN the step runs
- THEN the note's text is updated and the outcome is `updated`

#### Scenario: A named note is retired when the source comment is deleted
- GIVEN a note step with `dedupe: noteId`, `noteId` set and `deleted` true
- WHEN the step runs
- THEN the outcome is `deleted` with `sync: true`, or `present` without it, and no note is created

#### Scenario: An empty or unknown noteId creates the note
- GIVEN a note step with `dedupe: noteId` whose `noteId` is empty or names a note that is not on the object
- WHEN the step runs
- THEN the note is created without an outside id and its id is returned in `_note.noteId`
- AND the note is marked with its own id (`note:<id>`), so a later run of the step may sync it

#### Scenario: Adoption without an outside id stamps nothing
- GIVEN a note step with `dedupe: noteId`, `adopt` and no `externalId`, and one unlinked note with the same text
- WHEN the step runs
- THEN the outcome is `adopted` with that note's id, and the note is marked with its own id (`note:<id>`), never with an outside id

#### Scenario: A note-id step without a noteId key is refused
- GIVEN a note step with `dedupe: noteId` and no `noteId` key
- WHEN its configuration is validated
- THEN it is refused with a message naming `noteId`

#### Scenario: A note the step did not write is never rewritten
- GIVEN a note step with `dedupe: noteId`, `sync: true` and `noteId` set to a note on the object that carries no id (a note a person wrote)
- WHEN the step runs with a different message
- THEN the sync guard refuses the rewrite, the item fails and the note keeps its text
