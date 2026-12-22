# Tasks

- [x] 1. A terminal run keeps a bounded sample of its place items (`FlowRunTerminalPlaceItems`, applied in `FlowRunMapper::update`), with unit tests (10,000 items per place, every terminal status, live runs untouched, bounded runs not rewritten, old rows with keyed or scalar buckets).
- [ ] 2. Measure which column carries the bytes on a large run (`length(place_items)`, `length(items)`, `length(context)`, `length(log)`) and record it here.
- [x] 3. `GET /api/flow-runs/{uuid}` serves `items` and `placeItems` as the first five plus an exact `itemCount` and `itemsTruncated` (`FlowRunSampledJson`); `?items=full` serves them whole. The stored row is unchanged, so a finished child's `items` stays whole for its parent sub-flow and a webhook response.
- [ ] 3b. Page through the sample on the run page (it reads neither field today).
- [ ] 4. An explicit per-flow or per-run debug option keeps full items, with its own cap, off by default.
- [ ] 5. Every failed write keeps its reason, capped per message, never dropped (builds on WP1a `_write` outcomes, openregister#16633).
- [ ] 6. A repair step samples the place items of existing terminal runs, and never fails on a malformed row.
