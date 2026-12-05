# Tasks: task-inbox-open-first

- [x] 1.1 Tests: TaskMapperQueriesTest::testFindInboxCanPutOpenTasksFirst, TaskControllerTest::testIndexPassesOpenFirstIntoTheCriteria (red first).
- [x] 1.2 Criteria flag, mapper order, controller parameter.
- [x] 1.3 nextcloud-vue tasks source sends `openFirst` (feat/tasks-source-open-first).
  - Verified (5 Dec, or-11): on nextcloud-vue development `indexSources.js` sends `{sort, openFirst: true}` and `useTaskInboxStore` forwards `openFirst`; `tests/components/tasksSourceSortsOnServer.spec.js` green.
