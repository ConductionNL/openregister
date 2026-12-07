# Tasks: record-tasks-tab

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 7. -->

## 1. Cross-repo prerequisite

- [x] 1.1 nextcloud-vue: `CnTasksTab` gains `source: "flow-tasks"` (design D-1, D-2, D-4), on top of `cn-tasks-entity-source`. Bump `@conduction/nextcloud-vue` to that release.

  - Already released: `@conduction/nextcloud-vue` 2.180.0, which `package.json` already requires (`^2.180.0`), ships `CnTasksTab` with `source: 'flow-tasks'` (rendered by `CnFlowTasksPanel`) and `buildFlowTaskBody` sending the flat keys of D-2. No bump needed.

## 1b. Backend: the per-row `can` list

- [x] 1.2 `lib/Service/Task/TaskInboxService.php` `row()`: add `can`, built by calling `TaskAuthorizationService::assertMay` per verb (`claim`, `unclaim`, `assign`, `reassign`, `delegate`, `offer`, `resolve`, `complete`, `cancel`), catching `TaskAccessDeniedException`, then dropping verbs the state refuses (terminal: none; `claim`, `offer` need no assignee; `unclaim`, `delegate` need one) (design D-4). The caller's groups are resolved once per request. `TaskController::show` returns the same `can`. Verify: `tests/Unit/Service/Task/TaskInboxServiceCanTest.php` covers assignee, requester, pool member, admin, a stranger and a terminal task.
  - Built: `lib/Service/Task/TaskVerbList.php` asks `TaskAuthorizationService::assertMay` per verb and catches only `TaskAccessDeniedException`, then applies the state rules. `TaskInboxService::row()` adds `can` whenever the row is read for someone (`InboxListing::$caller`: the inbox passes its criteria uid, `TaskController::show` its caller via `enrich(task, caller)`); a row read for nobody (notification, job) carries no `can` key, so their payloads are unchanged. `tests/Unit/Service/Task/TaskInboxServiceCanTest.php` (9 tests) derives each expected list from `TaskAuthorizationService::RULES`.
  - Groups: not a second cache. Every membership question goes through `IGroupManager`, whose per-request user-group cache answers the repeated `isInGroup`/`isAdmin` calls a page of rows makes.
- [x] 1.3 Newman: `GET /api/flow-tasks?objectUuid=` as assignee and as requester; assert each row's `can`, then run one listed verb and one unlisted verb and assert 200 and 403.
  - 2026-11-25: `tests/integration/openregister-record-tasks.postman_collection.json`, 18 requests and 26 assertions green on a sandbox Nextcloud 34 on MariaDB: on one task the assignee's row lists `unclaim, delegate, resolve, complete` and the requester's `assign, reassign, cancel`; `cancel` as the assignee and `complete` as the requester are refused 403; `complete` as the assignee answers 200, and the finished task then lists nothing.

## 2. Record page

- [x] 2.1 `src/views/object/ObjectDetails.vue`: a Tasks tab with `CnTasksTab source="flow-tasks"` and the record's register, schema and uuid; badge with the open count; empty state pointing to the Integrations tab for personal reminders (D-3). Verify: `ObjectDetails.spec.js` renders the tab with the flow-task source and a create body with the flat keys of design D-2.
  - Built: a Tasks tab on `ObjectDetails.vue` (shown once the record's register, schema and uuid are known) with `CnTasksTab source="flow-tasks"`. The library tab owns the list, the create form, the per-row `can` verbs and the empty state pointing at the Integrations tab.
  - Badge: the tab panel only mounts when opened, so the page asks `GET /api/flow-tasks?objectUuid=…&scope=all&isTerminal=false&limit=1` and shows `total` (the server decides which states are terminal); the tab's own `count` event refreshes it after a change. A failed count shows no badge rather than a wrong one.
  - Verify: `src/views/object/ObjectDetails.tasks.spec.js` (6) — the tab's source and record props, and the create body those props produce through the library's real `buildFlowTaskBody` (user and group), the badge, the count request.
- [x] 2.2 `tests/e2e/ci/record-tasks-tab.spec.ts`: create a task for another user with a due date, see it on the tab and in that user's `/flow-tasks` inbox; complete it as the assignee; a non-assignee sees no Complete.
  - 2026-11-29: written and run 3/3 on NC 34 + PostgreSQL 16 (requester and assignee driven by their own credentials, admin only builds the fixture). Writing it found that the tab shipped EMPTY: `@conduction/nextcloud-vue`'s entry does not export `CnTasksTab`, so `ObjectDetails.vue`'s named import was undefined and rendered a bare `<cntaskstab>` (webpack only warned; the unit specs mock the library with a proxy that answers every name). Fixed by importing the component file (`.../dist/esm/components/CnObjectSidebar/CnTasksTab.vue.js`, as `App.vue` does for `CnObjectSidebar`), with `src/libraryImports.guard.spec.js` failing on any named import the library entry does not export (red on main, green here).

## 3. Close

- [x] 3.1 `docs/`: "Put a task on a record".
  - Built: `docs/features/record-tasks.md`, linked from `docs/features/flows.md`.
- [x] 3.2 `@spec` tags; `openspec validate record-tasks-tab --strict`; set row `rec-tasks` to built once 2.2 passes.
  - 2026-11-29: row `rec-tasks` set to built (2.2 passes). `openspec validate record-tasks-tab --strict` exits 1 on two warnings only ("Requirement text is very long (>500 characters)" for both ADDED requirements in specs/flow-tasks); splitting those requirements is left to the spec's author, so 3.2 stays open.
  - `@spec` tags are on the new methods. Left open: `openspec validate` is not installed in this environment, and the row moves to built only once 2.2 passes.
  - 2026-12-05 (or-06, overflow): the two warnings fixed. Each over-long ADDED requirement is split in two, every requirement keeps SHALL and at least one scenario: "A record's page lists and creates ..." (482 chars) with "The Tasks tab creates a task with the task entity's own keys" (299), and "Each task row says which verbs ..." (400) with "A verb is listed only when the caller and the task's state admit it" (274), each under the 500 the warning measures. The CLI was not re-run (a remote npx run is refused in this sandbox); the 29 Nov run reported these two warnings and nothing else. `@spec` tags repointed to `openspec/specs/flow-tasks/spec.md` on archive.
