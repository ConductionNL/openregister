# Tasks: a-portal-task-names-the-app-that-completes-it

- [x] 1.1 `PortalTaskService::COMPLETE_VIA` + `completeVia(Task)`: whole `{app, action}` or null (`tests/Unit/Service/Portal/PortalTaskServiceTest.php::testOnlyAWholeCompleteViaCounts`)
- [x] 1.2 `PortalTaskService::complete(viaApp:)` refuses a task naming another app after authorization, before storing (`testATaskNamingItsAppIsCompletedByThatAppOnly`)
- [x] 1.3 `TaskCompleteViaAppException` carries the route (`tests/Unit/Exception/TaskCompleteViaAppExceptionTest.php`)
- [x] 1.4 `PortalTaskController::complete` answers 409 `complete-via-app` with `completeVia` (`tests/Unit/Controller/PortalTaskControllerTest.php::testACompletionPastTheNamedAppNamesTheAction`)
- [x] 2.1 Live: a dossiq checklist task is refused at the seam and completes through dossiq's portal action (live pass, decision 139)
  > 5 Dec 2026 (or-x5): live on NC 34 + PostgreSQL 16, OpenRegister main, dossiq development. A Bouwtoezicht fase 1 inspection assigned to an external party through dossiq: the task lists for that party with `completeVia {dossiq, completeChecklistTask}`; `PortalTaskService::complete()` without viaApp throws TaskCompleteViaAppException ('completed through the completeChecklistTask action of dossiq'); dossiq's action with the four answers returns 200 and the party has no open task left. In-process calls; portaliq's signed X-Portal-Subject hop was not part of this run.
  > Archived 5 Dec 2026 (opencatalogi lane, overflow): flow-portal-task was archived in #11963, so its capability spec exists; this requirement is synced into openspec/specs/flow-portal-task.
