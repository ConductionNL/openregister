# Tasks: object-actions-declared-and-run

Ruben accepted all six recommendations in `proposal.md` (21 Oct 2026); the design is written to them. Each numbered
section is one mergeable build (design D-11).

## 0. Decisions

- [x] 0.1 Ruben answers questions 1-6 in `proposal.md`; the design sections each answer names are amended to match.

## 1. Declaration and validation

- [x] 1.1 `ObjectActionDefinition` (value object) generalising `MacroActionBinding`: keys, kind, body, defaults; `macro: true` read as `flow`.
- [x] 1.2 `ObjectActionValidator` generalising `MacroActionValidator`: one body, transition exists, inputs are a JSON Schema object, `when` is JSONLogic, surfaces vocabulary, `bulk` with `@object` defaults refused.
- [x] 1.3 `ObjectActionDefinitions::forSchema()`: register-level inheritance, resolved at read, schema entry replaces whole.
- [x] 1.4 `elevate` validation: no wildcard, needs an authorization grant, admin saver only.
- [x] 1.5 Unit tests for each refusal and for the unchanged macro declaration.

## 2. List and run

- [x] 2.1 `GET /api/objects/{register}/{schema}/{id}/actions`: declared plus `TransitionEngine::availableActions()`, rights, `when`, inputs translated to JSON Schema; one entry per transition named by a declared action.
- [x] 2.2 `GET /api/object-actions/{register}/{schema}`: bulk-surface actions.
- [x] 2.3 `ObjectActionRunner` (from `MacroActionResolver`): 404/403/409/422 order, input defaults (`@now`, `@user`, `@object.*`), `transition` / `flow` / `steps` dispatch, `context.inputs`, `writeOnly` handling.
- [x] 2.4 `steps` lowering in `FlowDefinitionBuilder`, stored per content hash with a system owner, refusal of branching and suspending nodes.
- [x] 2.5 Async: 202 with run link; sync suspended answers 202 `suspended`.
- [x] 2.6 Selection over 100 hands off to bulk action `openregister:run-action` (`lib/BulkAction/RunActionAction.php`).
- [x] 2.7 Elevation: retry-as-system for listed `(register, schema, verb)` only, audited with `elevatedBy`, `triggeredBy`, `runAs`.
- [x] 2.8 `available-actions` keeps its shape, adds a `Deprecation` header naming the new route.
- [x] 2.9 Routes in `appinfo/routes.php` with auth attributes; `ObjectActionsControllerTest` extended.

## 3. Nodes

- [x] 3.1 `openregister.transition` node with kind and category; unit tests for success and refusal.
- [x] 3.2 `openregister.link-object` node, including `handoff` mode and the `not-available` failure.

## 4. Audit and history

- [x] 4.1 `action.run` entry with `declaredAction`, `kind`, `run`, `inputsDigest`, `changes`, `outcome`.
- [x] 4.2 `GET /api/objects/{register}/{schema}/{id}/actions/history` reading `action.run` and `action.macro`.

## 5. Docs and consumers (recorded here, built elsewhere)

- [x] 5.1 `docs/features/` page for object actions; remove the stale schema-hooks / n8n section of `docs/features/workflow-automation.md`. (main has since split the automation docs: `flows.md` is the built-in engine, `workflow-automation.md` the external-tools page that keeps schema hooks and lifecycles, so that section stays; object actions are linked from `flows.md`, `workflow-automation.md` and the features README.)
- [x] 5.2 nextcloud-vue change: `useObjectActions`, manifest `type: object-action`, `actionsFrom: "openregister"`, input-schema dialog, disabled-with-reason, `CnMacrosWidget` over the same list.
  - Present in nextcloud-vue development (checked 5 Dec 2026, or-05): `composables/useObjectActions.js` (exported), header entries of `type: object-action` built by `CnDetailPage` from `config.actionsFrom: "openregister"` (`actionsInclude` narrows), the input dialog `cn-object-action-dialog` in `CnActionButtons` for an action with an inputs schema, an unavailable action shown disabled with its reason, and `CnMacrosWidget` running the declared `macro: true` actions through the same run route.
- [ ] 5.3 dossiq change: `publish`, `withdraw-publication`, case acts, claim/release, task effects to steps (design D-9).
  - Blocked: dossiq's own lane (its repository); queued in COORDINATOR-QUEUE.md.
  - 5 Dec 2026 (or-x4), dossiq#8360 merged: the case declares `claim` (a `selfAssign` of `assignee`, granted to `dossiq-medewerkers` and the background account) and `release` (one `openregister.object-write` step emptying `assignee`, for the handler only). The routes stay one release with a `Deprecation` header. Live on NC 34 + PG 16: claim 200 then 409 `action-precondition-unmet`, release 200 then 409 with the reason, a colleague 404. Found: an action step's item carries the object as `id`, not `uuid`, so an `object-write` match on the subject reads `{{ id }}`. Seen, not changed: the route's claim also clears `routingNote`; a `selfAssign` body takes nothing else.
  - 5 Dec 2026 (or-x4), dossiq#8364 merged: `hold` and `release-hold`, run by the app node `dossiq.case-hold` over `CaseHoldActs` (inputs `reason`, `until`), granted like `handle`; routes deprecated. Live: hold 422 without a reason, 200 with one, release-hold 200 then 409 "This case is not on hold.". The same PR fixes dossiq's `register()`, which aborted on every request since dossiq#8349 (reading `TermNotExceededGuard::TAG` autoloaded a class implementing an OpenRegister interface before OpenRegister's autoloader exists), so no dossiq flow node was offered and a schema step naming one was refused at import.
  - 5 Dec 2026 (or-x4), dossiq#8366 merged: `record-incompleteness`, run by the app node `dossiq.case-incompleteness` over `CaseIncompleteness` (input `fields`), granted like `handle`. Live: record 200, an empty list clears the mark, a string 422, a colleague 404.
  - 5 Dec 2026 (or-x4), dossiq#8369 merged: `request-approval` (input `act`), run by the app node `dossiq.case-approval` over `ApprovalRequestInterface::raise()` as the caller, granted like `handle`. Live: no act 422, an ungated act 422 with the route's sentence, a colleague 404; a successful raise needs decidiq (unit-tested only).
  - 5 Dec 2026 (or-x4), dossiq#8407 merged: `finish`, `abort` and `archive`, run by the app node `dossiq.case-ending` over `CaseEndingActs` (reason required; finish and abort take `resultTypeId` and `status`), finish/abort when the case has no `endDate`, archive when it has one. Granted like `handle`, archive also to `admin` (archiving falls closed to an administrator when the case type names no archive group). DECISION (or-x4): not `kind: transition`, because the case's lifecycle field references tenant-made status rows, so there is no static list of moves; the app node keeps every guard. Live on NC 34 + PG 16: finish 422 without a reason, 200 with one (endDate, final status, result), again 409 "This case has already ended."; colleague 404; archive on an open case 409; abort 200; archive by a handler without the archive role fails 422 with the route's sentence, by the administrator 200 (marker set).
  - Still open: `publish` / `withdraw-publication` (Woo, OpenCatalogi), `alwaysAvailableActs[]` as the list of declared keys a case type offers, and task effects to steps.
- [x] 5.4 pipelinq change: `hand-over`, `assign-to-me`, article `publish`, remove `contracts/{id}/transition`.
  - 5 Dec 2026 (or-x2), pipelinq#4653 merged: the ticket schema declares `assign-to-me` (`selfAssign` of `assignee`, granted to the staff), TicketDetail offers it through `actionsFrom`, My Work's "Take it on" runs it through OpenRegister, and `/api/tickets/{id}/assign-to-me` stays one release with a `Deprecation` header. Live on Nextcloud 34 + PostgreSQL 16: one colleague's run 200, the second's 409 `action-precondition-unmet` and listed disabled with the reason; the header menu item posts to the action route. The live import also showed that an action needs `name` and `description` before `authorization` may grant it; `docs/features/object-actions.md` said `label` and is corrected.
  - Article `publish`: nothing to declare in pipelinq; marketing articles moved to portaliq (`marketing-articles-move-to-portaliq`), and the pipelinq `article` schema is the legacy copy.
  - 5 Dec 2026 (or-x2), pipelinq#4656 merged: `hand-over` for convert-to-case and send-to-invoicing. ticket declares `convert-to-case` (inputs caseType, keepOpen, informCustomer; when a request is in progress) and salesContract `send-to-invoicing` (when active or expiring). Both run app nodes (`pipelinq.convert-to-case`, `pipelinq.send-to-invoicing`) over a `SemanticHandover` service that holds the routes' logic whole; the routes stay one release with a `Deprecation` header. DECISION (or-x2): app nodes instead of `openregister.link-object` + `openregister.transition`, because the write-back (caseReference, the customer's answer with the case number, keepOpen, the invoice history) has no inline-steps form, and moving it whole keeps the behaviour. Live on NC 34 + PG 16: both imported and listed (unavailable with their reasons on a new request and a draft contract), and both nodes ran and failed with `not-available`, as no case or invoicing app is installed on the sandbox.
  - 5 Dec 2026 (or-x2), pipelinq#4657 merged: ticket declares `convert-to-woo-request` (the `when` mirrors `isConvertible`), run by the node `pipelinq.convert-to-woo-request` over the existing `WooRequestConversionService`; `/api/tickets/{id}/woo-request` stays one release with a `Deprecation` header. Live on NC 34 + PG 16: unavailable with its reason on a plain ticket, available on a question about a dossier, and the run fails with `not-available` without dossiq.
  - 5 Dec 2026 (or-x2), pipelinq#4658 merged: `contracts/{id}/transition` removed. The salesContract lifecycle carries its rules: `renew` has the condition "renewal lead won" and the lifecycle action `RenewedContractSuccessorAction`, `cancel` the condition "a cancellationReason is given", both with nl/en messages. `ContractSuccessorDrafter` drafts once (skips a contract another contract already names as `predecessorContractRef`), and `RenewalEngineService::reconcile()` goes through it, so the engine path, whose save also runs the action, drafts no second successor. Live on NC 34 + PG 16 with OR main: renew without a won lead 422 with the message; with one 200, `renewed`, exactly one successor draft; a direct status edit to `renewed` also one draft; cancel without a reason 422, with one 200. Found: pipelinq's `RenewalWindowJob` cannot save under cron (OpenRegister refuses the update as 'Anonymous'), pre-existing, queued as a NOTE.
- [x] 5.5 learniq change: `publish` (store), `sign` (issue credential), matrix rules as `action:learniq.*`.
  - 5 Dec 2026 (or-x2): built in learniq's change `publish-and-sign-as-object-actions`: shared services (learniq#3136), then learniq#3138: nodes `learniq.store-package` / `learniq.issue-credential` through `RegisterFlowNodesEvent`, `x-openregister-action.publish` on `course` and `.sign` on `external-training-record`, granted to the seed groups of the matrix rights `course-package.share` / `external-training.issue-credential`, the detail pages on `actionsFrom: "openregister"`, the old routes deprecated. Live on NC 34 + PG 16 with OR main: OpenRegister imported both declarations, listed them, and ran the app node from the action route (its refusal came back as 422 with one `action.run`). learniq's own 5.1 stays open there: a published run needs a course registry, a live `sign` needs an evidence upload, which needs files_antivirus.
  - Blocked: learniq's own lane (its repository); queued in COORDINATOR-QUEUE.md.
  - 5 Dec 2026 (or-05): the migration is written as learniq's own openspec change `publish-and-sign-as-object-actions` (learniq#3125, queued for merge): shared services, the nodes `learniq.store-package` and `learniq.issue-credential` through `RegisterFlowNodesEvent`, the two `x-openregister-action` declarations with the action-matrix rights, the page buttons as `type: object-action`, and the old routes kept one release. The build is learniq's lane's.

## 6. Tests

- [ ] 6.1 `tests/e2e/ci/object-actions.spec.ts`: list, run with inputs through a dialog, precondition reason, history line (needs the nextcloud-vue half).
  - Blocked 5 Dec 2026 (or-05): no OpenRegister page renders object actions (`actionsFrom` is a consuming app's manifest config); it can run once dossiq or pipelinq ships 5.3/5.4 on the CI stack. The routes are covered by the Newman collection (6.2).
- [x] 6.2 Newman collection for the five routes, including the refusal order.
  - 2026-11-25: `tests/integration/openregister-object-actions.postman_collection.json`, 25 requests and 36 assertions green on a sandbox Nextcloud 34 on MariaDB; with main's code 19 assertions fail. Its first run found two defects, fixed in the same PR: both run routes named their parameter `{action}`, which Nextcloud's router keeps for the controller method, so the key reached the controller as null and every run answered 400 with an empty body (now `{key}`, same URL shape, with `RouteParametersAvoidRouterKeysTest`); and inline steps end at an End node, which stops the run cleanly, while the action path asked the run's status, so every steps action answered 422 "The run ended stopped." (now the run's outcome, as `FlowRun::getOutcome()` reads it). Seen, not changed: an entry is a grantable key only with `name` and `description` (`DeclaredActions::isDeclared()`), which the documented `label` shape lacks, so a documented action named in `authorization` is refused at save; the docs example's `set-fields` step uses `fields` (the node reads `set`) and changes only the item, so it writes nothing; a refused declaration (`DeclaredActionCheck`) answers 500, not 422; the 409 carries its code in `error`, not `code`.
