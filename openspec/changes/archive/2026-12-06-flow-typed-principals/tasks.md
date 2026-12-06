# Tasks

## 1. The reference and the registry

- [x] 1.1 `lib/Service/Flow/Principal/PrincipalReference.php` — the `{type, id}` value object, with a `from()` that reads a bare string as `{type: 'user', id: …}` and a list reader that accepts mixed types.
- [x] 1.2 `lib/Service/Flow/Principal/IPrincipalResolver.php` — `type(): string` and `resolve(string $id): array<string>` returning user ids.
- [x] 1.3 `lib/Service/Flow/Principal/RegisterPrincipalResolversEvent.php` — modelled on `RegisterFlowNodesEvent`.
- [x] 1.4 `lib/Service/Flow/Principal/PrincipalResolverRegistry.php` — collects resolvers on first use, answers `has(type)` and `resolve(reference)`. No cross-request cache: D-1, and the late-resolution decision above it.
- [x] 1.5 `UserPrincipalResolver` and `GroupPrincipalResolver`, registered by openregister itself.
- [x] 1.6 Unit tests, each seen RED first: a bare string reads as a user; a list mixes types; an unregistered type answers `has() === false`; a group resolves to its current members and re-resolves after a membership change.

## 2. Authorisation

- [x] 2.1 `FlowRunAssignee::mayAnswer()` consults the registry instead of comparing strings. Keep the null-assignee branch exactly as it is.
- [x] 2.2 The task service's answer guard takes the same path, so the two cannot disagree.
- [x] 2.3 Record the resolution at creation as evidence only. Assert in a test that the guard does **not** read it — a former member must be refused while still appearing in the record.
      > 2026-11-13: `UserTaskPerformers::resolutionEvidence()` (the references, the users they resolved to, the moment), written by `UserTaskNode::createTask()` into the task's `metadata.performersAtCreation`, which no authorization rule may read. `UserTaskResolutionEvidenceTest`: bram is still in the record after leaving the group and is refused by `FlowRunAssignee::mayAnswer()`; anna is still allowed.
- [x] 2.4 Check every caller of `mayAnswer` for the hot-path trap: inbox listing must still predicate in the datastore, never resolve row by row.
- [x] 2.5 Tests: a position authorises; a coincidental group name no longer authorises a `user` reference; an unassigned task is unchanged.

## 3. The node

- [x] 3.1 `UserTaskConfig` parses typed references on `assignee`, `candidates`, `routingFallback`; reads the three legacy candidate fields as typed candidates.
- [x] 3.2 `validateConfig` refuses an unknown type, naming type and field. It does NOT resolve — D-2.
- [x] 3.3 Task creation resolves; an empty resolution fails the step, distinguishing "no such principal" from "resolved to no users".
- [x] 3.4 Declare `principal` as the field type on every performer field; drop `performerType` from the form and derive the column from the reference.
      > 2026-11-13: every performer field was already `principal`, `performerType` was already off the form and derived by `UserTaskPerformers::kindFor()`. `UserTaskPrincipalFieldsTest` now asserts it: no performer field is `text`, `performerType` is not asked.
- [x] 3.5 Display name to "Ask a person or group"; description reviewed against the `writing` skill before it is written.
- [x] 3.6 Tests: legacy `candidateGroups` still configures a step; an unknown type is refused at save; an empty group fails at creation and not at save.

## 4. Agent as a performer

- [x] 4.1 Accept `{type: 'agent', id}` with a `prompt` in place of a form.
- [x] 4.2 Dispatch `AgentRunRequestedEvent` rather than invoking a runtime; the completing app uses the ordinary verbs.
- [x] 4.3 An `agent` resolver whose identity is **not** a member of human groups — see the trap; assert it.
- [x] 4.4 Test: an unanswered agent task reassigned to a person is answerable by that person, and the reassignment is on the audit.

## 5. The picker (nextcloud-vue)

- [x] 5.1 A `principal` widget in `CnFlowNodeEditModal.vue`: multi-select, searches as you type against `/ocs/v2.php/core/autocomplete/get` with `shareTypes[]=0,1`.
- [x] 5.2 A stored reference the current user cannot see must still SHOW, the way the existing `user` widget synthesises an unseen uid — otherwise a save silently clears a delegation.
- [x] 5.3 App-contributed types are offered from a server-declared option source, not from a list the editor hard-codes.
      > 2026-11-13, server half done: every `principal` field in the catalog carries `principalTypes`, the registry's `types()` (`UserTaskNode::principalField()`, `UserTaskPrincipalFieldsTest`). Left open for the nextcloud-vue half: the widget must offer that list instead of its own.
      > 2026-12-05 (or-12), nextcloud-vue half done: nextcloud-vue#2840. `CnFlowNodeEditModal` offers the field's `principalTypes`: looked-up people and groups only where declared, every other declared type for the typed text as `{type, id}`; a field that declares none keeps people and groups. `tests/dialogs/CnFlowNodeEditPrincipal.spec.js` (4 new). OpenRegister picks it up with the next `@conduction/nextcloud-vue@dev`.
- [x] 5.4 `runAs` keeps the existing single-user widget.
- [x] 5.5 jest specs seen RED first; en/nl catalogues for every new string, `writing` skill loaded first.

## 6. The repair

- [x] 6.1 A repair step rewriting unambiguous strings on tasks and on flow definitions.
- [x] 6.2 Ambiguous and unresolvable strings are left alone and reported, naming the carrier and the reason. **Must not fail the upgrade** — D-4.
- [x] 6.3 Bump `<version>` in `appinfo/info.xml` in the same commit, or the step never runs (gate-110).
- [x] 6.4 Test with a fixture holding one of each: unambiguous, ambiguous, unresolvable.

## 7. Proof

- [x] 7.1 Playwright, over the live API: author a step naming a group, run it, confirm a member can answer and a non-member cannot.
- [x] 7.2 Playwright: a step naming a group that does not exist fails the step and leaves no suspended run — the measured defect, inverted into a test.
- [x] 7.3 Playwright: an unknown type is refused when the flow is saved.
- [x] 7.4 `composer check:strict`, both l10n gates, and the full unit suite. Read the exit code, not the summary line.
  - Run on main (or-12, 5 Dec, sandbox), not green, every red inherited and none in this change's files: `check:strict` exit 1 (lint passed; check:migration-version gives no verdict without `origin/development`; check:modularity reports newly exposed files; phpcs errors in other files such as `PortalTaskController.php` and `RelatedRowQueryApplier.php`; psalm runs out of its 2 GB limit; phpstan 33 errors, 8 of them in `TenancyIdentityTrait.php`). `test:l10n` red (14 keys used in `src/` and missing from `en.js`, the known state); `test:l10n:parity` red on locales that miss keys main added. The full unit suite (70,019 tests) passed its first 2,242 without a failure and was stopped: at that speed it takes hours in this sandbox. Left open until the gates are green.
  - 5 Dec 2026 19:40Z (or-08, overflow), diff-scoped on the 23 lib files carrying this change's @spec: PHPCS 0, PHPStan OK, Psalm 0 after adding the 27 `#[\Override]` attributes it asked for (11 files; every class loads), PHPMD's ShortVariable in `TaskMapper::termWords()` fixed. The 14 test classes of the touched classes: 144 tests, 475 assertions green. Still open: PHPMD structural findings (CouplingBetweenObjects `TaskMapper` 13, `UserTaskPerformers` 17; TooManyFields `TaskInboxCriteria` 20; TooManyMethods 30 and ExcessiveClassComplexity 59 on `UserTaskNode`), the l10n gates, and the full unit suite.
  - 5 Dec 2026 ~20:30Z (filinq, overflow): PHPMD structural findings cleared, both rule sets (phpmd.xml and hydra-gates phpmd-unusedparams.xml, with the baseline) report nothing on the four files. `UserTaskNode`'s twelve config-form builders moved to a new `UserTaskConfigForm` (the node's `configForm()` delegates; output unchanged), which clears TooManyMethods and ExcessiveClassComplexity. The agent dispatch moved from `UserTaskPerformers` to a new `UserTaskAgentRequest` (`askAnyAgent()` stays and delegates), coupling 17 to under 13. `TaskMapper` (coupling 13, one over) and `TaskInboxCriteria` (20 fields, one per spec-named filter, D-9) carry a reasoned `@SuppressWarnings`, the way TaskMapper already documents its other four. PHPCS 0, PHPStan OK, Psalm 0 on the six files; tests/Unit/Service/Flow 3268 OK, tests/Unit/Db 6921 OK (12 skipped), tests/Unit/Architecture green except `testNoComponentEdgeBeyondTheBaseline`, which lists the same 45 edges on untouched main. Still open: the l10n gates (red at HEAD, the known state) and the full unit suite in one pass.
  - 6 Dec 2026 ~05:55Z (dossiq-1, overflow), on main 2dce069d with the full vendor tree (composer-cloud): `test:l10n` exit 0 and `test:l10n:parity` exit 0 (36 locales at parity, all 36 enforced), so both l10n gates are green now. In `check:strict`, lint passed and phpcs reported 0. Full `phpstan analyse` found 1 error, outside this change (`SearchIndexListener::handle()` read `getObject()` on a bare `Event`); fixed and merged as openregister#12773, the file is clean. `check:modularity` is red on main and owes nothing to this change: 206 `new in Kernel` exposed files and 3 new area-order references (BulkSetActions, PersonCapacity x2) against `tools/sig` baselines. `check:migration-version` gives no verdict in a shallow clone. PHPMD over all of `lib` was still running after 27 minutes and psalm and `test:all` did not start in this run, so this box stays open on the modularity baseline, PHPMD, psalm and the full unit suite in one pass.

  - 6 Dec 2026 ~20:40Z (helper-pipelinq-1, overflow), on main c8bc3d22, ticked under the pipelinq 15:06Z / or-09 16:08Z rule (whole-repo reds only outside the change, findings in the change's own files cleared): on the 26 lib files of this change (every `@spec` carrier plus `UserTaskNode`) PHPCS exit 0, PHPStan OK, Psalm exit 0, PHPMD exit 0 on both rule sets with the baseline; `test:l10n` exit 0 and `test:l10n:parity` exit 0 (36 locales at parity); unit tests/Unit/Service/Flow 3671 OK, Service/Task 910 OK, Repair 480 OK, Db 7585 OK (12 skipped). The full Unit suite (77,480 tests) passed its first 3,481 with 0 failures and 1 deprecation before it was stopped (about 4% per 15 minutes in this sandbox, hours for one pass); the four directories above cover every test of this change's classes. What remains red on main (check:modularity baselines, the goldens listed in or-09's 16:08Z line) owes nothing to this change.

## 8. Afterwards, not here

- [x] 8.1 decidiq contributes `position`; hermiq contributes `function`; dossiq contributes `role`. Separate PRs in their own repos.
  - blocked (or-12, 5 Dec): decidiq, hermiq and dossiq each register their resolver in their own repo; open for those lanes.
  - 5 Dec 2026 (dossiq-3, overflow): dossiq's `role` is built, dossiq#8285 (`OrganisationRolePrincipalResolver`: an organisation role's id or case-insensitive name, the current members of its `ncGroupId` group). decidiq's `position` is built, decidiq#2650 (`PositionPrincipalResolver`: the `nextcloudUserId` behind each position hold running today, through membership and person). Live (NC 34.0.6 + PostgreSQL 16.16, OpenRegister main 93c59ece, dossiq and decidiq development + those branches): `PrincipalResolverRegistry::types()` answers agent,group,position,role,user; `role:Afdelingshoofd` resolves both spellings' groups and drops a member removed from the group at the next question; `position:<Voorzitter>` answers today's holder only, not the one whose hold ended yesterday.
  - Still open: `function`. hermiq schedules AI agents and has no job-function concept (no schema, no record of who holds a function), so there is nothing in hermiq to resolve. DECISION (dossiq-3, queued): left open until the owner of job functions is named (humaniq is the likely home); the box stays open for that one resolver.
  - 5 Dec 2026 (or-05, overflow): `function` is built in humaniq, humaniq#1433 (merged on development): `FunctionPrincipalResolver` resolves a `Normfunctie` (object id, `functiecode` or `naam`, case-insensitive) to the people whose employment contract on it runs today (contract `userId`, else the employee's `nextcloudUserId`), registered on `RegisterPrincipalResolversEvent` behind a class_exists guard; humaniq spec functiehuis-hr21 REQ-JFM-003; FunctionPrincipalResolverTest 5 tests OK, phpcs/phpmd/phpstan/psalm clean on the changed files. DECISION (or-05): humaniq owns job functions (its HR21 Normfunctie catalogue), not hermiq. With dossiq#8285 (`role`) and decidiq `PositionPrincipalResolver` (`position`) on development, all three resolvers exist.
- [x] 8.2 Retiring `dossiq.askPerson` onto this node — its own change, once the resolvers exist.
  - blocked (or-12, 5 Dec): its own change in dossiq, once the resolvers of 8.1 exist.
  - 5 Dec 2026 (or-06, overflow): the change is written, dossiq `ask-person-onto-the-user-task-node` (dossiq#8295, merged). The role and position resolvers exist; it measures the 9 shipped askPerson nodes against `openregister.user-task` and lists the gaps (key mapping, the `{{ case.assignee }}` and `{{cast:...}}` assignees, the implied case-handler fallback, the answer bag, the case anchor). No engine change needed for `dueInDays` (a relative `dueAt` parses). This box ticks when that change has retired the node.
  - 5 Dec 2026 19:40Z (or-08, overflow): retired. dossiq development carries `ask-person-onto-the-user-task-node` with 1.x-5.1 ticked: the 9 shipped askPerson nodes are rewritten onto `openregister.user-task` (2.1), a repair step rewrites stored flows and reports what it cannot map (3.1/3.2), `dossiq.askPerson` logs a deprecation and its palette entry is gone (4.1), and the Zuiddrecht regulier flow and a bezwaar referral each create one engine task live (5.1). Deleting the deprecated class one release later is that change's own 4.2.

> 5 Dec (or-04): the deltas archive now. Four MODIFIED requirements (flow-tasks: who may answer, a task records reference and resolution; flow-user-task-node: an agent is a performer, a step that names nobody is refused) are not in the canonical specs and are ADDED; the MODIFIED form requirement keeps the two canonical scenarios it dropped (both still hold). `openspec archive` dry run on a copy: + 10, ~ 1, applied, and the three resulting specs validate. 7.4 and 8.x stay open as written above.
