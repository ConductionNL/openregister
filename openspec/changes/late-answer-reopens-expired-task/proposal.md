## Why

A task whose deadline passed ends `expired`. When the assignee answers anyway, an app has had to open a second record. The expired task should accept the late answer and stay the only record.

## What changes

- A new verb, `completeLate`, on the task service: a task that ended `expired` is reopened and completed as `received` with the answer.
- The audit trail shows the expiry, the reopening and the completion.
- A task that ended any other way stays closed with the same `TaskConflictException` as today.
- The caller needs the same rights as for `complete`; a denial is audited as before.

## Impact

`TaskService`, `TaskCompletionInterface`, `TaskMapper::reopenIfExpired()`. No schema change.

Tracking issue: ConductionNL/openregister#21089.
