# A note step can name its note by note id

## Why
A synced comment's note keeps the tracker's comment id in `externalId`, because every sync mode of
the object-note step (skip, sync, retire, adopt) finds the note again by that id. An app that wants
its notes free of outside ids, and keeps the comment-to-note link in a contract instead
(integriq#5744), cannot do that today.

## What changes
- `dedupe: noteId` with a `noteId` key (rendered, may be empty): the step names the note it means
  by its own id. A named note on the object is skipped (`present`, with its id), synced (`updated`)
  or retired (`deleted`), exactly as a known `externalId` is today.
- An empty `noteId`, or one that names no note on the object, creates the note; its id comes back
  in `_note.noteId`, ready for the caller to store in its contract.
- `adopt` with `dedupe: noteId` matches an unlinked note by text and returns its id without writing
  an external id onto it.
- `sync` and `adopt` accept `dedupe: noteId` as well as `externalId`. `externalId` keeps working.

## Impact
`ObjectNoteNode`, `ObjectNoteRequest`, `ObjectNotePosting`, `ObjectNoteSyncConfig`. No stored data
changes.
