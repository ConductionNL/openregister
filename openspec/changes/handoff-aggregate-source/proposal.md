# Handoff an aggregate of objects as one payload

## Why

A handoff maps one source object today (`HandoffSourceRef`). An app that sends a batch, such as Pipelinq sending the approved time entries of one client and one period to Shillinq, therefore keeps its own batching service. Pipelinq records that as an exception in its app ADR (gate 23, sunset 2027-06-30). With an aggregate source in the `x-openregister-handoff` dialect the platform does the batching, and Pipelinq can drop its service.

Story: ConductionNL/openregister#17450 (source ConductionNL/openregister#16424).

## What changes

- A handoff entry may declare an `aggregate` block: a `select` filter that picks the member objects, a `groupBy` list of properties that splits them into groups, and an optional `statusField` that receives each member's delivery status.
- Each group is delivered as one payload holding all its members, mapped with the entry's own `mapping`.
- Each payload carries an `idempotencyKey` derived from the handoff id and the sorted member ids, so a repeated delivery of the same members carries the same key.
- After delivery every member gets its status (`pending`, `synced` or `failed`) written to `statusField`.
- An entry without `aggregate` behaves as it does today.

## Impact

- `lib/Service/Handoff/`: new `HandoffAggregate` (the parsed block), `HandoffAggregateGrouper` (selection, grouping and the idempotency key) and `HandoffAggregateStatus` (the per-member write-back); `HandoffAggregateChecks`, run by `HandoffAnnotationValidator`, checks the block at schema save; `HandoffAggregateService` runs aggregate entries against the provider of the new `Batch` kind, and `POST /api/handoffs/{register}/{schema}/{handoffId}/aggregate` (`HandoffAggregateController`) starts a run.
- Spec: one new requirement under `semantic-object-handoff`.
- No migration: the dialect lives in schema configuration.
