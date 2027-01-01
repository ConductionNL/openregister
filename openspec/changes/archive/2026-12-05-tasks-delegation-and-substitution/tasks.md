# Tasks: tasks-delegation-and-substitution

## 1. Mandate on the task

- [x] 1.1 Migration adding `required_mandate` and `mandate_evidence` to `openregister_tasks` and `mandate_evidence` to `openregister_task_audit`; entity fields and serialisation. Verify: `tests/Unit/Db/TaskEntitiesTest.php` round-trips both fields.
- [x] 1.2 `TaskBuilder` reads `requiredMandate` and refuses a verb the catalogue does not know; `UserTaskNode` gains the config key. Verify: a new `tests/Unit/Service/Task/TaskBuilderTest.php` for a known verb, an unknown verb (400 message names it) and none.

## 2. Delegation check

- [x] 2.1 `TaskMandateGuard::assertHolds()` with the three cases of D-2 and evidence from `ProvenanceResolver`. Verify: `tests/Unit/Service/Task/TaskMandateGuardTest.php` with a holder, a non-holder, a custom verb decided by a stubbed vote, a missing subject and a throwing check (all fail closed).
- [x] 2.2 Call the guard in `TaskService::delegate()`, store the evidence, audit it; map `TaskMandateRefusedException` to 422 in `TaskController`. Verify: `TaskServiceTest` delegate cases; `POST /api/flow-tasks/{uuid}/delegate` to a non-holder answers 422 naming the verb.

## 3. Substitution

- [x] 3.1 `TaskSubstitution::routeIfAbsent()` reading the Nextcloud absence and applying D-4 and D-6. Verify: `tests/Unit/Service/Task/TaskSubstitutionTest.php` for absent with replacement, absent without, absence not in effect, feature disabled, stand-in without mandate.
- [x] 3.2 Call it on create, import, assign, reassign, offer routing and claim fallback; drop absent members in `TaskPerformerResolver`. Verify: `TaskServiceTest` and `TaskPerformerResolverTest` cases.
- [x] 3.3 Listener for `OutOfOfficeStartedEvent` and `OutOfOfficeEndedEvent` queuing `TaskSubstitutionJob`, bounded to 200 per run with a watermark; the return rule of D-5. Verify: `TaskSubstitutionJobTest` for start, end with an untouched task, end with a touched task, and 450 tasks over three runs.
- [x] 3.4 `assigneeAbsent` and `absentUntil` on the inbox row. Verify: `TaskInboxServiceTest`.

## 4. Tests and docs

- [x] 4.1 Add `tests/e2e/ci/task-delegation-mandate.spec.ts`: delegate to a holder and a non-holder, set an absence with a replacement through the Nextcloud absence API, create a task for the absent user, read the task and its audit.
  - done as Newman, not Playwright (every step is an API call; gate-19): `tests/integration/openregister-task-delegation-mandate.postman_collection.json`, registered as `task-delegation-mandate` in `tests/newman/run-all.sh`; 30 requests, 45 assertions, 0 failed against a live Nextcloud 34 on PostgreSQL. Unknown verb 400; delegation to a non-holder 422 naming user and verb, without a mandate 400, to a holder 200 with the mandate and the evidence in the audit; an absence set through Nextcloud's out-of-office API routes a new task to a stand-in who holds the mandate (`substitute` by `absence:<id>`) and keeps it with the absent user when the stand-in does not (`substitute-refused`).
- [x] 4.2 Document delegation with a mandate and substitution in `docs/features/`, with a screenshot of the audit tab showing a `substitute` entry.
  - Documented (or-12, 5 Dec): `docs/features/task-delegation-and-substitution.md`, with a `substitute` audit entry read from `GET /api/flow-tasks/{uuid}/audit` on the sandbox. The task page (`FlowTaskDetail.vue`) had no audit, so it now lists `GET /api/flow-tasks/{uuid}/audit` under its details (date, action, user with on-behalf-of, reason).
  - Screenshot (or-12, 5 Dec, sandbox Nextcloud 34 + PostgreSQL 16): `docs/features/task-delegation-audit.png`, a fictitious task for an absent user handed to the stand-in, with its `substitute` row.

Acceptance:

- A delegation to someone without the task's `requiredMandate` changes nothing and answers 422.
- Every substituted task shows `onBehalfOf` and a `substitute` audit entry with the absence period.
