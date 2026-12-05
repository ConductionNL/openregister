# Tasks: tasks-progress-report

## 1. Aggregates

- [x] 1.1 (index: Version1Date20261113220000 `or_flowrun_flow_created_idx`; aggregates: `FlowRunMapper::countByStatusInWindow()`/`completedRunStartsInWindow()`, `FlowRunStepMapper::aggregatesByNode()`/`lastFinishedByRun()`, `TaskMapper::countInboxByNode()`/`countInboxByFlow()`/`finishedByNodeInWindow()`; tests/Unit/Db/FlowProgressAggregatesTest.php, mocked query builder, no DB) Migration adding `(flow_id, created)` on `openregister_flow_runs`; grouped aggregate methods on `FlowRunMapper`, `FlowRunStepMapper` and `TaskMapper` reusing `applyOverdue()`. Verify: mapper tests asserting counts on seeded rows and a constant query count for 10 and 1,000 runs.
- [x] 1.2 `FlowProgressService` composing D-1, including `durationUnknown` for pruned steps and node display names. Verify: `tests/Unit/Service/Flow/FlowProgressServiceTest.php`.

## 2. API

- [x] 2.1 `GET /api/flows/{id}/progress` and `GET /api/flows/progress` with the same organisation-scoped access as `GET /api/flows/{id}` and window validation. Verify: controller tests for 200 for a non-admin organisation member, 404 for another organisation's flow, 401 without a session, 400 for a 400-day window.
- [x] 2.2 `flow` and `node` filters on `TaskInboxCriteria` and `GET /api/flow-tasks`, and `tasksHref` on each step. Verify: `TaskInboxServiceTest` and a mapper test for the join.

## 3. Metrics

- [x] 3.1 `tasks_open_by_flow` and `tasks_overdue_by_flow` in `TaskMetricsProvider` with the 100-flow cap, declared in `src/manifest.json`. Verify: `TaskMetricsProviderTest` with 120 flows yields 101 series. (Declared in the `_note` of the one provider entry: a second provider descriptor would make the engine emit every provider metric twice.)

## 4. Page, tests and docs

- [x] 4.1 `FlowProgress.vue` at `/flows/:id/progress`, registered in `src/registry.js` and `src/manifest.json`, linked from `FlowDetailSidebar.vue`; text through `t()` in en and nl. Verify: `npm run lint` and a component test rendering a step row. (Registered as the `flow-progress` route in `src/main.js`, beside `flow-overview` and for the same gate-69 custom-page reason, not as a manifest page. Linked from the flow overview's header: `FlowDetailSidebar.vue` renders the library's `CnFlowSidebar`, an `NcAppSidebar` with no slot for extra content, so a link there needs a slot in @conduction/nextcloud-vue first. Test: `src/views/flows/FlowProgress.spec.js`.)
- [x] 4.2 Add `tests/e2e/ci/flow-progress.spec.ts`: run a two-step flow three times, leave one task overdue, open the progress page and the API, follow the overdue link to the inbox.
  - Written and green (or-12, 5 Dec, Nextcloud 34 + PostgreSQL 16 sandbox, 2 passed; the worker runs through `OR_OCC` or `NC_CONTAINER`). Building it found that a flow's tasks carried no organisation, so every count of the report was 0: `FlowTaskBridge` now stamps the run's organisation on the task (`FlowTaskBridgeTest::testCreationStampsTheRunsOrganisation`, red before). Open: the inbox the overdue link opens does not apply the link's `flow`, `node` and `overdue` filters (it shows the default "Assigned to me" list), so the spec checks the link, not the filtered inbox.
  - Closed (launchpad lane, overflow, 5 Dec): the inbox reads `flow`, `node`, `overdue` and the other declared keys from its address (nextcloud-vue#2853, the tasks source's `queryParams`), and the spec now clicks the overdue link and asserts the inbox lists the one overdue task of step `check` and none of step `decide`. Green live: NC 34 + PostgreSQL 16 (php -S), this branch on nextcloud-vue development 64d785d4, `OR_OCC` set: 2 passed.
- [x] 4.3 Document the report in `docs/features/`, with a screenshot of the progress page.
  - or-12, 5 Dec: `docs/features/flow-progress.md` with `flow-progress.png` (a fictitious two-step flow on the sandbox).

Acceptance:

- The overdue count for a step equals the number of rows `GET /api/flow-tasks?scope=all&flow=&node=&overdue=true` returns to an administrator.
