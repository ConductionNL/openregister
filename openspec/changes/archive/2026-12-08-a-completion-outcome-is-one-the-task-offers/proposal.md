# A completion outcome is one the task offers

## Why

A flow's user task declares the outcomes its run routes on (`outcomes` in the node config, recorded on the task's metadata "for the inbox to offer"). The completion API did not check them: on 7 December 2026 a live check completed a task offering `endorsed, rejected, returned` with `approved`, and the run took the exit built for another stage type. decidiq's approval routes (retire-the-stage-approval-engine 3.1, REQ-PRR-001) depend on a step completing only with its own verb; decidiq refuses a wrong verb at its own seam, but any caller of `POST /api/flow-tasks/{uuid}/complete` could still send one.

## What changes

- `TaskService::finish()` refuses, for the `complete` verb, an outcome outside the task's non-empty `metadata.outcomes`, before any write, with a `TaskValidationException` naming the offered outcomes (HTTP 400 through the controller).
- A task that declares no outcomes keeps accepting any outcome, `done` included. `resolve` is not checked.

## Impact

- Code: `lib/Service/Task/TaskService.php`.
- Callers that complete a task with an outcome its node never offered are refused; such a completion previously fell through to the node's else exit.
