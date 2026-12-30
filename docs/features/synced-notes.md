# Synced notes

Comments from another system (an issue tracker, a code host) are kept as notes on the object
they belong to. The flow step `openregister.object-note` writes them; these settings make the
copy keep where it came from.

| Setting | What it does |
| --- | --- |
| `externalId` | The comment's id in the source. With `dedupe: externalId` a comment already copied is skipped (`present`). |
| `noteId` | With `dedupe: noteId`: the id of the note this comment already has, for example from a contract. A note on the object with that id is skipped (`present`), synced or retired like a known `externalId`; an empty id, or one that names no note on the object, creates the note and returns its id in `_note.noteId`. A note the step creates or adopts in this mode is marked with its own id (`note:<id>`) instead of an outside id, and only such a note can be synced: a note a person wrote by hand is never rewritten. Leave `externalId` out in this mode; when it is given, it is stored on the note as before. |
| `sourceSystem`, `sourceUrl`, `sourceVersion` | Stored with the note as its source link (`sourceLink` when the note is read). |
| `metadata` | A map of names to templates, stored in the source link, for example `originalAuthor`. |
| `createdAt` | The time the comment was written in the source. The note keeps it, so the timeline order is the source's. |
| `author`, `authorName`, `unknownAuthor` | `author` names the account the note is filed under (administrator runs only). With `unknownAuthor: external` an author without an account becomes an external author, shown as `authorName`, with no profile link. |
| `sourceVisibility`, `visibilityMap` | Maps the comment's visibility in the source to a note visibility, optionally for named groups: `{"staff": "internal", "developers": {"visibility": "internal", "audienceGroups": ["dev"]}}`. |
| `adopt` | `true` or `only`, with `dedupe: externalId` (or `noteId`): links the one note an earlier import wrote without a source id and with the same text (whitespace collapsed; a note of 1,000 characters or more also matches a longer comment that starts with it). Two or more equal notes are left alone (`ambiguous`). `only` never writes a new note (`unmatched`). |
| `adoptAuthor` | `true`: an adopted note is also filed under the step's `author` (with `unknownAuthor: external`, under the external actor with its `authorName`). Its text and source link stay. A dry run changes no author. |
| `sync` | `true`, with `dedupe: externalId` (or `noteId`): a note the object already has under the same source id gets the source's current text when it differs (`updated`); the old text is kept as a version by the note's author. Only a note carrying that source id (in `noteId` mode: its own `note:<id>` mark) is rewritten. Default `false`: the note stays as it is (`present`). |
| `deleted` | A template that renders `true` (or `1`, `yes`) for a comment the source deleted. With `sync`, the note under that source id keeps its text and stays in the history, but its source link is marked `sourceDeleted` and the note reads as `sourceDeleted: true` (`deleted`). A deleted comment never writes a note (`absent` when there is none). Without `sync` nothing changes. |
| `failFast` | By default a note that cannot be written fails its item (`_note.outcome: failed` with a `reason`) and the run goes on. `true` fails the run. |

Each item leaves the step with `_note: {outcome, noteId}`; the outcome is `created`, `present`,
`adopted`, `ambiguous`, `unmatched`, `updated`, `deleted`, `absent` or `failed`.

## On the timeline

A note the step creates, syncs or adopts is on the object's timeline and in the entry search, like
a note written in Nextcloud. Its record carries the note's own author and creation time, not the
person whose run wrote it: an external author is shown by name (the timeline API returns
`authorExternal: true` and `authorDisplayName`), with no account lookup. A synced note applies no
mentions, so a sync never notifies the people a comment names. A dry run records nothing.

## Changes made here

A note edited or deleted in Nextcloud starts the flows that carry the change back to its source.
Pick the trigger `object.noteEdited` or `object.noteDeleted` on the object's register and schema.
The flow gets `noteId` and `visibility`. A sync rewrite fires `object.noteEdited` too, with the
writing run and flow (`writtenByRun`, `writtenByFlow`): list the inbound flow in the trigger's
`ignoreWritesFrom`, so the outward flow does not send the source its own text back.

## Linking a note by hand

An administrator can link an existing note to its source through the note API, without changing
its text or author: `PUT /api/objects/{register}/{schema}/{id}/notes/{noteId}` with
`{"sourceLink": {"system": "tracker", "externalId": "c-1", "url": "...", "version": "..."}}`.
A user who is no administrator is refused (403); a link without `externalId` is refused (400).
