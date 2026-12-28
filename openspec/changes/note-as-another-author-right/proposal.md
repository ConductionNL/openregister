# A schema grants filing a note under another account (`noteAs`)

## Why
The Jira, GitHub and CRM syncs copy comments into object notes under the account that wrote
them. The object-note step lets a run set `author` only when the run identity is an
administrator, so the syncs run as an administrator. Ruben decided on 28 Dec 2026 that the sync
flows must not run as an administrator: the rights are extended so a service account can do
what the sync needs, and nothing more. The owner handover already has such a right (`assign`);
the note author has none.

## What changes
- A new governed verb `noteAs`: "File a note on an object under another account."
- The object-note step admits a non-admin run identity to set `author` when it holds `noteAs`
  on the object.
- Like `assign`, only a block that declares `noteAs` admits anybody: an absent or empty `noteAs`
  leaves the right to administrators, so a schema with no block (which the rules treat as open)
  hands it to nobody.
- `noteAs` grants the author only. The run identity still needs `update` on the object to add a
  note at all.

## Impact
- `GovernedVerbsInterface`, `PermissionHandler::CANONICAL_ACTIONS`, `ObjectNoteAsRightsInterface` / `ObjectNoteAsRights`,
  `ObjectStepRights`, `ObjectNoteNode`.
- Apps that declare `noteAs` (pipelinq lead and ticket, dossiq case) need this version installed
  first: an older OpenRegister refuses a schema naming an unknown verb.
