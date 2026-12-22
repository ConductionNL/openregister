# Tasks

- [x] 1. A terminal run keeps a bounded sample of its place items (`FlowRunTerminalPlaceItems`, applied in `FlowRunMapper::update`), with unit tests (10,000 items per place, every terminal status, live runs untouched, bounded runs not rewritten, old rows with keyed or scalar buckets).
- [ ] 2. Measure which column carries the bytes on a large run (`length(place_items)`, `length(items)`, `length(context)`, `length(log)`) and record it here.
- [ ] 3. The run API serves `items` of a terminal run as counts plus a pageable sample; the run page reads that. A finished child's stored `items` stays whole while a parent may still read it.
- [ ] 4. An explicit per-flow or per-run debug option keeps full items, with its own cap, off by default.
- [ ] 5. Every failed write keeps its reason, capped per message, never dropped (builds on WP1a `_write` outcomes, openregister#16633).
- [ ] 6. A repair step samples the place items of existing terminal runs, and never fails on a malformed row.
