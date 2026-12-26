# Find open tasks by kind

## Why
Dossiq decides an escalated mandate on an OpenRegister user task of kind
`mandate-decision`. When a role changes hands, the candidates of every open
decision must be refreshed (`TaskService::offer()` already rewrites the pool),
but no read answered "the open tasks of one kind" outside a person's inbox:
`TaskMapper` had `findByKey`, `findByObjectUuid` and `findOpenByRunUuid` only.

## What changes
- `TaskMapper::findOpenByKind(kind, limit)`: open tasks of one kind, oldest
  first, bounded, on the existing `(kind, is_terminal)` index.
- `TaskLookupInterface::findOpenByKind(kind, limit = 100)`, implemented by
  `TaskService`: trims the kind, clamps the limit to 1..500, a blank kind
  answers an empty list.

## Impact
Additive. No migration (the index exists since Version1Date20260918101500).
Unblocks dossiq task 5 of `mandate-decision-on-user-task`.
