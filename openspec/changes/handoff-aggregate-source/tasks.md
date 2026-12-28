# Tasks

- [x] 1. Design the aggregate source in the `x-openregister-handoff` dialect (selection query, grouping key, idempotency key from the sorted member ids, write-back field) in this change
- [ ] 2. Build the aggregate source next to `HandoffSourceRef`, leaving single-object handoffs untouched
- [ ] 3. Write back the delivery status per member
- [ ] 4. Unit tests for the four scenarios
- [ ] 5. Note in the PR that Pipelinq can drop its local time-entry batching service (its app ADR exception, sunset 2027-06-30)
