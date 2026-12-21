# Flow run sub-steps and page-at-a-time paging

## Why

A sync that reads a source page by page is one step in a flow run today. The run log shows that the step received one item and returned a few hundred, and nothing about the pages in between: which endpoint each page came from, how many objects it held, which one failed and how long each took.

Two engine gaps cause this (engine findings 5 and 6 of `integrations-as-flow-configuration`):

1. **`FlowStepReport` has no sub-steps.** A node can `put()` a key or write a `line()` (at most 50). A node that does its work in parts has to invent its own array, which the run page cannot render. integriq's `source-paginate` did exactly that with `sourcePageLog`.
2. **The repeat step pages by index only.** `openregister.iterate` tells its source which pass it is on and stops at an empty batch. A source whose next page is only known from the page before it (a body token, a `Link` header, a next URL) cannot be driven one page per pass, so integriq read every page inside one step before emitting anything.

Ruben asked (21 Dec 2026) for flow steps with sub-steps, and for paging that is page-at-a-time, so that every page of a sync is visible and inspectable in the flow run.

## What changes

- **Sub-steps in the step report.** `FlowStepReport::subStep()`, `beginSubStep()` and `endSubStep()` record named parts of a step's work. Each sub-step has a name, a status (completed, failed, skipped), an input and output summary, named counts, an error and a duration. They are stored on the step's log entry under `report.substeps`, nested (a sub-step opened by one node receives what nodes record while it is open), and bounded per level, with what was left out counted under `report.substepsOmitted`. Any node can use them.
- **Cursor paging on the repeat step.** `openregister.iterate` takes `paging: cursor`. Each pass hands the source a `FlowPageCursor`: the source reads the page at the cursor and says where the next page starts or that this page was the last. The loop stops after the last page, without asking for an empty page past the end. The default stays `paging: index`.
- **Every pass is a sub-step.** The repeat step records each pass ("Page n" or "Pass n") as a sub-step, with the sub-steps its source and body recorded as children. A failed pass is a failed sub-step.
- **The run page shows sub-steps as nested rows.** Under each step, a "Sub-steps" disclosure lists them with status, counts, duration, error and input and output, children indented below their parent, 20 at a time with "show more", and a line counting what the run log left out.

## Impact

- New: `lib/Service/Flow/FlowSubStep.php`, `FlowSubStepLog.php`, `FlowPageCursor.php`, `lib/Service/Flow/Nodes/IterationPassTrace.php`, `src/views/flows/FlowRunSubSteps.vue`, `src/views/flows/flowRunSubSteps.js`.
- Changed: `FlowStepReport` (three methods, `take()` returns the sub-steps), `IterateNode` (`paging` config key, pass tracing), `FlowRunDetail.vue` (renders the sub-steps).
- Log shape: a step entry's `report` may carry `substeps` and `substepsOmitted`. Additive; readers that do not know them ignore them.
- Consumers: integriq's `source-paginate` reports each source page as a sub-step and reads one page per pass under `paging: cursor` (integriq, branch `feature/source-paginate-page-at-a-time`).
- Related: `flow-engine-sync-readiness` (WP1a) adds `FlowRun.summary`, rolled up from `report.outcomes`. The two read different keys of the same `report` map and do not conflict.
