# The task edit verb updates a task's metadata keys

## Why

Apps that keep a record only on its engine task (dossiq's consultations under `advice_store` set to `task`) have facts with no task field of their own: an extension request and the moment the advice was processed. The edit verb changes only title, description, due date and priority, so those facts have nowhere to go.

## What changes

- An edit may name `metadata`. Each key it names is set, a key set to null is removed, and keys it does not name are kept.
- The keys the flow sets and the engine enforces (`outcomes`, `form`, `upload`, `completeVia`, `consumedAt`, `consumedBy`, `cycle`) are refused, so the people working a task cannot widen what the flow allowed.
- A `metadata` value that is not a map of keys is refused with 400, like any invalid field, and nothing is written.
- The refusal message for an unknown field lists `metadata` among the editable fields.

## Impact

`lib/Service/Task/TaskEdit.php` and its tests. No schema or migration change: `metadata` is an existing task column.

Story: ConductionNL/openregister#21288
