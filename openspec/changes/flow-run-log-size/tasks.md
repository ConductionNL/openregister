# Tasks

- [x] 1. A terminal run keeps a bounded sample of its place items (`FlowRunTerminalPlaceItems`, applied in `FlowRunMapper::update`), with unit tests (10,000 items per place, every terminal status, live runs untouched, bounded runs not rewritten, old rows with keyed or scalar buckets).
- [ ] 2. Measure which column carries the bytes on a large run (`length(place_items)`, `length(items)`, `length(context)`, `length(log)`) and record it here.
- [x] 3. `GET /api/flow-runs/{uuid}` serves `items` and `placeItems` as the first five plus an exact `itemCount` and `itemsTruncated` (`FlowRunSampledJson`); `?items=full` serves them whole. The stored row is unchanged, so a finished child's `items` stays whole for its parent sub-flow and a webhook response.
- [ ] 3b. Page through the sample on the run page (it reads neither field today).
- [x] 4. An explicit per-flow or per-run debug option keeps full items, with its own cap, off by default.
  - [x] 4a. Per run: a terminal run whose context sets `debugItems` keeps that many items per place, at most `FlowRunTerminalPlaceItems::DEBUG_MAX` (1,000); any other value keeps the sample. Unit tests in `FlowRunTerminalPlaceItemsTest`.
  - [x] 4b. The run read (`FlowRunSampledJson`) serves a debug run's larger sample.
  - [x] 4c. Per flow: `FlowRunDebugItems` copies a flow's `limits.debugItems` into the context of every run `FlowRunService::queueRun` queues; a run that sets its own value keeps it.
- [ ] 5. Every failed write keeps its reason, capped per message, never dropped (builds on WP1a `_write` outcomes, openregister#16633).
- [ ] 6. Existing large rows: decided NOT to bulk-rewrite for now. `FlowRunRetentionJob` deletes terminal runs after 31 days, so old rows age out. A bulk `SET place_items = NULL` would also erase the sample task 1 keeps, and filtering by size needs `octet_length`, which Postgres refuses on a `json` column (it needs a cast per platform). Revisit only if an instance keeps runs longer.
- [ ] 7. Measure the child run's `context`: `SubFlowNode::childContext` copies the parent's whole context into every child (plus the recursion stack and token). If that is where a child's 1.25 MB sits, carry a reference to the parent instead of a copy. Semantic change (child expressions read the context), so measure first.
- [ ] 8. A finished run's stored `items` stays whole: a waited sub-flow (`SubFlowNode::itemsFrom`) and a webhook response read the in-memory entity right after the terminal write, so it cannot be cut in `FlowRunMapper::update`. If task 2 shows `items` carries the bytes, sample it for top-level runs (`parentRunUuid` null, not webhook-triggered) after the caller has read it.
