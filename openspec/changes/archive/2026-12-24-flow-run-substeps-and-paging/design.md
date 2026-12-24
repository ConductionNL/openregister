# Design: flow run sub-steps and page-at-a-time paging

## D1. Sub-steps live in the step report, not in a new log table

The run log already has one entry per step, and the engine already drains a node's `FlowStepReport` onto that entry after each hop. Sub-steps are one more key in that report (`substeps`), so they are stored, retried, exported and shown wherever a step entry is, with no migration and no second store. The report travels in the context as an object, so a node dispatched inside another node (a repeat step's source and body) writes into the same report as the step that dispatched it; that is what makes nesting work without any engine change.

## D2. Nesting by an open sub-step

`beginSubStep()` opens a sub-step; until `endSubStep()`, whatever is recorded becomes its child. The repeat step opens one per pass, so the page the source read and anything the body recorded sit under that pass. `take()` closes what is still open, so a node that throws without closing loses nothing.

## D3. Bounds

The run log is kept for months, so every part is bounded:

- 200 sub-steps at the step's own level, 50 children per sub-step, three levels deep; deeper ones are only counted.
- Past a level's limit, up to 50 failed sub-steps are still kept from a reserve, so a failure on page 900 of a long read is visible. Everything else is counted in `substepsOmitted: {count, failed}`.
- Names are cut at 200 characters, errors at 500, input and output summaries at 20 keys of at most 200 characters each (a nested value is kept as cut JSON), counts at 20 keys.

The run page shows 20 rows at a time per list with "show more", so a stored list of 200 does not render as one wall.

## D4. The cursor is a handle the source answers

`FlowPageCursor` travels in the context under `_pageCursor`, only into the source's dispatch (a body node never sees it, so a nested paging source cannot consume the outer loop's cursor). It carries the current cursor (null for the first page) and records the source's answer: `next($cursor)` or `last()`. The current cursor is also on the seed item as `iteration.cursor`, so a source that renders templates can read it.

A source that reads a page and does not answer fails the step with a message naming the source. Without that, the next pass would read the same page again until the iteration limit, and the error would blame the limit.

An empty page that names a next page does not end a cursor loop; the body skips it. The iteration limit and `onLimit` apply unchanged.

## D5. Why not a new node

A dedicated "paginate" node would duplicate the repeat step's body, bound and error handling. Cursor paging is a mode of the existing loop, chosen in its config, and the source protocol is one small handle any node can implement.

## Not in scope

- Resuming a suspended repeat step from the page it stopped at. A suspension inside a pass is recorded as a skipped sub-step and the run resumes the step from its first pass. Reported as an engine finding.
- Releasing the items a repeat step gathers. The step still returns every item of every pass.
