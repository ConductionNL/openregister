## Summary

A task form may carry answers that are not subject fields. An inline form field marked `answer: true` is validated by the same allowlist as every other field, but its value is kept on the task (its responses, read by the flow as `answers.<field>`) and never written onto the subject object.

## Why

decidiq's approval routes ask the approver which earlier step a return goes to (`returnToStep`). That value only steers the flow; it is not a property of the decision. Today a field form writes every accepted value onto the subject, so an approver without an update right on the decision gets 403 and cannot return the proposal (decidiq approval-routes-on-flow-user-tasks, e2e 'returning a step to an earlier one'). Ruben's delegated decision of 6 Dec 2026 (FINISH-ORDER.md DECISIONS 2026-12-06T22:35:38Z, option (a)): the route reads the value from the task's own answers; OpenRegister lets a task carry answers that are not subject fields. No RBAC widening.

## What Changes

- `TaskFormReader` keeps an `answer: true` mark on an inline `{field, required}` entry; `TaskFormResolver` passes it to the rendered field description.
- `TaskFormSubjectWriter` runs the one allowlist over all declared fields, writes only the non-answer values to the subject and returns the accepted answers. A form of answers only writes nothing to the subject and so needs no write right on it.
- `TaskFormCompletion` stores the returned answers as the task's responses, so the outcome bag carries them as `answers.<field>`.
- Unchanged: the allowlist, undeclared-key refusal, required check, the lifecycle-action path (an action's inputs are always subject fields), and every form without an answer mark.

## Impact

- Consumers: decidiq compiles its return form with `answer: true` and reads `answers.returnToStep` (it already does), then drops the subject write.
