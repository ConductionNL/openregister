# Proposal: lifecycle-state-refuses-delete

## Why

Some states make a record evidence: a signed decision may be corrected by a successor, never removed. dossiq enforces that with its own delete guard (`DecisionDocumentImmutabilityListener`), which gate 23 counts against it and which only dossiq's schema benefits from. OpenRegister already declares what a state freezes (`fields.readOnly`, `freezesObject`), but not that a state refuses delete. `freezesObject` would refuse the delete too, but it also refuses every later write, including the process events a signed decision still records (dispatch, receipt, the bezwaar link, archiving).

## What changes

- A state block may declare `refusesDelete: true`, with an optional `refusesDeleteMessage`.
- `StateDeleteGuardListener` on `ObjectDeletingEvent` refuses the delete of an object standing in such a state with 409, code `state-refuses-delete`, for everyone (system operations included), on every path that dispatches the event: the permanent and the soft delete both do.
- `LifecycleStateValidator` refuses a non-boolean `refusesDelete` and a non-text `refusesDeleteMessage` (`lifecycle-state-refuses-delete-malformed`).
