# Tasks

- [x] 1. Design the aggregate source in the `x-openregister-handoff` dialect (selection query, grouping key, idempotency key from the sorted member ids, write-back field) in this change
- [x] 2. Build the aggregate source next to `HandoffSourceRef`, leaving single-object handoffs untouched
  - [x] 2.1 Parse the block (`HandoffAggregate`) and check it at schema save (`HandoffAggregateChecks`)
  - [x] 2.2 Select, group and key the members (`HandoffAggregateGrouper`) and run the delivery (`HandoffAggregateRun`)
  - [x] 2.3 `HandoffAggregateService`: resolve the provider of the `Batch` kind and create one target per group (design D-3, D-4)
  - [x] 2.4 A REST route to run it (`POST /api/handoffs/{register}/{schema}/{handoffId}/aggregate`) with a controller test and two Newman requests
- [x] 3. Write back the delivery status per member
- [x] 4. Unit tests for the four scenarios
- [x] 5. Note in the PR that Pipelinq can drop its local time-entry batching service (its app ADR exception, sunset 2027-06-30)
