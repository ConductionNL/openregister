# Synced notes

## Why
Comments from an external system (an issue tracker, a code host) are kept as OpenRegister
notes, not as a separate entity, so they appear in the timeline, the comment panel, mentions,
notifications and search. The note layer has gaps a sync needs: a note cannot say where it came
from beyond a bare `externalId`, an author without an account is refused (so imports wrote a
"<Name> via <system>:" text prefix), the source's creation time is lost, and one failing note
fails the whole flow run.

## What changes
- A note carries a **source link** in its metadata: system, `externalId`, URL, the source's
  version (for edit detection) and free metadata (e.g. the original author). The object-note
  step gets `sourceSystem`, `sourceUrl`, `sourceVersion` and `metadata`.
- An **external author**: when the configured author does not resolve to an enabled account and
  the step opts in (`unknownAuthor: external`), the note is written with actor type `external`,
  an actor id from the source and a stored display name. Only flow steps run by an
  administrator may write one; the note API and the UI never do.
- The **original creation time** (`createdAt`) is kept, so the timeline order is the source's.
- The object-note step checks **dedupe before the author**, so an already-copied note whose
  author no longer resolves is `present`, not a failure.
- One failed note is a **failed item** with its reason (`_note.outcome: failed`); the run fails
  only with `failFast: true`.
- A **visibility map** from the source's visibility to a note visibility and audience.
- **Adopting** notes an earlier import wrote without a source id (`adopt: true|only`), matched
  on normalised text and on the truncated start of long texts.
- An author check (`isCurrentUser`, edit, lock) only matches a `users` actor, so an external
  author whose source id equals an account id is never treated as that account.

Follow-ups in this change (tasks.md): inbound sync mode (edit/delete), outbound note events with
`writtenByRun`/`writtenByFlow`, the adopt dry run, and setting the source link through the note API.

## Impact
`NoteDraft`, `NoteAuthor` (unchanged shape), `NoteService`, the new `NoteSource` value,
`ObjectNoteNode` and `ObjectNotePosting`. No schema or migration change: everything lives in the
comment's `metaData` and its standard columns.
