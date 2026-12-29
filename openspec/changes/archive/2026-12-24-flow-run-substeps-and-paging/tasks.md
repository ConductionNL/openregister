## 1. Sub-steps

- [x] 1.1 `FlowSubStep`: name, status, input and output summary, counts, error, duration, bounded log form
- [x] 1.2 `FlowSubStepLog`: nesting through open sub-steps, per-level limits, failed reserve, depth limit, omitted counts
- [x] 1.3 `FlowStepReport::subStep()`, `beginSubStep()`, `endSubStep()`; `take()` returns `substeps` and `substepsOmitted`
- [x] 1.4 PHPUnit: storage, caps, reserve, nesting, depth, bounds (`FlowStepReportSubStepsTest`)

## 2. Page-at-a-time on the repeat step

- [x] 2.1 `FlowPageCursor` handle, only in the source's context, current cursor on the seed item
- [x] 2.2 `IterateNode` `paging: index|cursor`, validated at save time, in its form and config keys
- [x] 2.3 A cursor loop ends after the page the source calls the last; an empty page with a next page carries on; an unanswered cursor fails the step
- [x] 2.4 Every pass recorded as a sub-step with the source's and body's sub-steps as children; a failed pass failed, a suspended pass skipped
- [x] 2.5 PHPUnit: `IterateNodeCursorPagingTest`; palette golden and form keys updated

## 3. Run page

- [x] 3.1 `FlowRunSubSteps.vue`: nested rows, status, counts, duration, error, input and output, 20 per page with "show more", omitted count
- [x] 3.2 `FlowRunDetail.vue`: a "Sub-steps" disclosure per step, open when one failed
- [x] 3.3 Jest: `FlowRunSubSteps.spec.js` (nesting, paging, omitted), `FlowRunDetail.methods.spec.js`

## 4. Consumers

- [x] 4.1 integriq `source-paginate` reports each source page as a sub-step and reads one page per pass under `paging: cursor` (integriq PR)
