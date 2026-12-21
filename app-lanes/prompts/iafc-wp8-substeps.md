# Lane iafc-wp8-substeps: finish WP8's openregister half (flow sub-steps, cursor paging), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

**Scope:** WP8. The integriq half is PR #4992 (`feature/source-paginate-page-at-a-time`, head df415e26ade) and needs nothing more. The openregister half is pushed but has no PR yet: `feature/flow-run-substeps-and-paging`, head `95339217f26`.

## The branch holds
- Commit 59b74b34cac: flow sub-steps in the step report, and cursor paging on the repeat step.
- Commit ccd685e6af4: a merge of main.
- WIP commit 95339217f26: splits the 18 units the ratchet flagged, with no suppressions.
  - `IterationPass` is a new value object: the pass's context, cursor and trace.
  - `IterationRun` owns the paging state and the limits.
  - `IterationPassTrace` takes the pass.
  - Helpers split out in `IterateNode`, `FlowSubStep`, `FlowSubStepLog::append` and `src/views/flows/flowRunSubSteps.js`.

## Verified on the WIP commit
- php -l passes.
- `unit_ratchet --new-units` passes.
- jest on `src/views/flows`: 120/120.
- phpcs: clean.
- The Flow phpunit run was killed at about 80%, with 0 failures and 1 error.

## What remains
1. Merge origin/main into the branch.
2. Run `phpunit --no-coverage tests/Unit/Service/Flow` to the end. The expected result is the inherited `UserTaskNodeTest` error only, or none if main has fixed it. These tests cover the refactor: IterateNodeCursorPagingTest, IterateNodeRepeatTest, IterateNodeSeedBehaviourTest, IterationRunTest and FlowStepReportSubStepsTest.
3. Run `npx eslint src/views/flows/flowRunSubSteps.js`.
4. Run phpstan, psalm, phpmd and `composer check:modularity`. Modularity must exit 0. If the refactor lowered the ratchet, record that with `--write-baseline`, never `--reset`.
5. Give the WIP commit a proper message (squash if you like; never force-push a shared branch: add a new commit or open the PR from a fresh branch).
6. Push, then open the PR against main. In the body:
   - the inherited items: UserTaskNodeTest:511 (static `documentFor`), psalm `APC_ITER_*`, phpmd 663 elsewhere, and `ObjectsList.spec.js` order-dependence;
   - the test folders you ran;
   - a link to integriq #4992.

## Traps
- **Cursor paging:** only the source dispatch gets `_pageCursor`, through `IterationPass::sourceContext()`. `context['iteration']['cursor']` is set only when paging by cursor.
- **`IterationRun::pass()` moves the cursor on.** Call it exactly once per pass.
- **`FlowSubStepLog::append`** keeps entries while under the limit, takes failed ones from the reserve and counts the rest. `FlowStepReportSubStepsTest` confirms this.
- **psalm alone takes about 40 minutes,** so don't run it under a short timeout.
