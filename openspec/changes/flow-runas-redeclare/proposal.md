## Why

A flow's schedule trigger that runs as another account keeps depending on the grant of whoever first declared it. On live.commonground.nu 16 cron flows kept depending on a temporary account after an administrator re-saved them. There is no way to take the declaration over without editing and re-saving every flow.

## What changes

- `POST /api/flows/redeclare` with `{"flows": [uuid, ...]}` makes the signed-in caller the declarer of every trigger that names a `runAs`, when the caller holds a live grant to act as that account.
- When the caller is the `runAs` account the declaration is removed, because acting as yourself is not delegation.
- The result lists `ok` or `refused` with a reason per flow, so one refusal never hides the others.
- The trigger config is written in place: no new flow version, and an audit log entry per flow with the old and new declarer.

## Impact

- New `FlowRedeclareController` and `FlowRedeclaration` service; one route in `appinfo/routes.php`.
- Reuses `DelegationService::verdictFor()`, the check `FlowTriggerValidator` uses when saving.
