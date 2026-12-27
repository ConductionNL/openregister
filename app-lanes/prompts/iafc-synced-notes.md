# Lane iafc-synced-notes: notes that stay synced with an external system (Ruben, 21 Dec 2026)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. openregister, branch from `main`, openspec change `synced-notes`; PRs to main. Generic: no Jira- or GitHub-named code. The Jira and GitHub packages are the first users.

## Ruben's decision
Jira and GitHub comments stay synced as OpenRegister **notes**, not as a new comments entity.

Notes are Nextcloud comments (`ICommentsManager`, `lib/Files/Service/NoteService.php`). They already appear in the dossiq timeline, the comment panel, mentions, notifications and search, and `metaData` already carries visibility, audience and `externalId` (`NoteExternalId`). A Nextcloud comment supports:
- `actorType`/`actorId` that need not be a user;
- `setCreationDateTime`;
- `parentId`;
- `referenceId`;
- `metaData`.

The gaps are in OpenRegister's note layer. Close them.

## Build
1. **Source link** on a note (metadata, through the `NoteDraft` value):
   - source system;
   - `externalId`;
   - external URL;
   - the source's own last-modified time or version (for edit detection);
   - optional free `metadata`, e.g. `originalAuthor` and `originalAuthorId`.

   The object-note step gets the matching config keys, including `metadata`.
2. **External author.** When an import's author does not resolve to an account, the note is written with a non-user actor: for example `actorType: external`, an actor id from the source, and a display name such as "Remco Damhuis (Jira)".
   - This replaces the "<Name> via Jira:" text prefix of 21 Dec.
   - An author that resolves to an enabled account stays a normal user note.
   - Only flows and imports may write external actors, never a user through the UI.
   - Check that the dossiq timeline, the Nextcloud comment panel and the note API render an external actor correctly (name, no broken avatar, no link to a non-existent profile). Fix the shared nextcloud-vue note components if they don't.
3. **Original creation time** is kept, so the timeline order is the source's.
4. **Edits and deletes in both directions:**
   - **Inbound:** an object-note in sync mode updates the text when the source's version is newer, and soft-deletes when the source deletes (a `sync` mode next to create-only).
   - **Outbound:** a note created, edited or deleted in Nextcloud emits an event the flows can use. Its trigger carries `writtenByRun`/`writtenByFlow`, so `ignoreWritesFrom` prevents a loop when the sync wrote the note itself.
   - Last-writer-wins on version, with the conflict recorded in the note's metadata.
5. **Visibility mapping:** a configurable map from source visibility (an internal or restricted comment) to note visibility and audience.
6. **Adopting existing notes** (needed now for ~16k notes from the old Python load, which have no `externalId`): an object-note option such as `adopt: true`.
   - On a match with exactly ONE existing note on that object that has no `externalId` yet, it writes the source link (incl. `externalId`) into that note's metadata, and optionally its actor. It never changes the text.
   - **Matching uses a normalised text:** whitespace collapsed, and a prefix match for texts the old load truncated to 1,000 characters (691 comments).
   - **Outcomes per item:** adopted / unmatched / ambiguous (two or more equal notes: leave them and report them) / already-linked.
   - **Dry run:** implement `IFlowWriteSimulation` (lane iafc-wp1a-sync-run), so a dry run reports those counts.
7. **The note bugs found by the real Jira run** (moved here from iafc-or-hygiene Group E):
   - the dedupe runs BEFORE the author check;
   - one failed note is a failed ITEM with its reason, never a failed run, unless the flow opts into fail-fast.
8. **Setting `externalId` on an existing note through the note API** (`NoteEditing::update` / `NoteUpdate` take only message and visibility today), for admins and flows. Never for plain users.

## Tests
- every outcome of adopt;
- an external actor's rendering data;
- an edit and a delete inbound;
- an outbound event, and a loop prevented by `ignoreWritesFrom`;
- the creation time kept;
- a visibility map;
- a dry run reporting without writing.

## Coordinate
- iafc-wp1a-sync-run: `IFlowWriteSimulation` and `FlowRunMode`.
- iafc-iq-sync-fixes: the packages switch from the prefix to the external actor and dedupe/adopt by `externalId`. Write the package-side contract into your PR body for that lane.
