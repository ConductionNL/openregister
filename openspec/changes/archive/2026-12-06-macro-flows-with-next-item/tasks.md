# Tasks: macro-flows-with-next-item

## 1. Binding

- [x] 1.1 `flow` and `macro` on declared actions with the three refusals at schema save.
- [x] 1.2 `next` on the manual trigger node config and on end nodes; effective `next` in the run result. (`MacroActionResolver::nextForRun()` reads the end node the run reached from the run log; `testTheEndNodeTheRunReachedOverridesTheHint`, red before.)

## 2. Execution

- [x] 2.1 Single-object action route queueing the flow with subject and attribution, sync by default, answering run id, outcome, `next`; audit entry. (Audit entry `action.macro` via `MacroActionResolver::recordRun()`; `testAMacroRunWritesAnAuditEntryNamingTheActionAndTheRun`, red before.)
- [x] 2.2 Selection route with a per-object summary: `POST /api/object-actions/{register}/{schema}/{action}` (`ObjectActionsController::invokeOnSelection()`), at most 100 ids, each through the single-object path (right per object, audit per object). Not a BulkJob: a bulk job is a previewed, asynchronous commit, and the spec asks for the summary in the answer. Tests `testASelectionReportsPerObject`, `testASelectionChecksTheRightPerObject`, `testAnEmptyOrOversizedSelectionIsRefused`.

## 3. Consumers

- [x] 3.1 Manifest action schema accepts `macro` so a host renders it in the actions menu and bulk bar (nextcloud-vue). (or-07, 5 Dec: a macro is a declared action OpenRegister lists like any other, so `type: "object-action"` and `actionsFrom: "openregister"` already render and run it on the detail page, the row menu and the bulk bar; the missing half was `next`, built in nextcloud-vue#2839: the dispatcher publishes `next`/`list` and `CnDetailPage` steps to the next record and emits `action-next`.)

## 4. Tests

- [x] 4.1 `tests/e2e/ci/macro-action.spec.ts`: invoke a macro from a list, see the changes and land on the next item.
  - Blocked (or-07, 5 Dec): OpenRegister's own object pages neither render declared actions (`actionsFrom`) nor pass `listNavigation`, so there is no list-to-next host in this repository; the e2e belongs with the first host app that does (dossiq), once nextcloud-vue@dev carries #2839.
  - Re-checked 6 Dec 2026 (or-x2): nextcloud-vue@dev carries #2839 (dev.23 and later) and dossiq development locks dev.23 with `listNavigation: true` on CaseDetail, and dossiq's case schema declares two macros (`finish-woo-request`, `suspend-for-supplement`). Still no host for this scenario: both macro flows end with `next: "stay"`, they run from the case's own Macro's card (AI-toezicht, case-dashboard-view), and no dossiq page renders `actionsFrom: "openregister"` on a list. The e2e needs a host app with a macro whose run steps on (`next` other than `stay`) offered from a list or a list-navigated detail page; that is the host app's product call, not OpenRegister work.
  - 6 Dec 2026 10:15Z (live-4): re-checked, unchanged. dossiq development's two macro flows still end with `next: "stay"`.
  - Done 6 Dec 2026 (helper-pipelinq-2), on the reference app petstore (coordinator decision 6 Dec 10:12Z, leaf surfaces are verified on petstore): petstore#106 declares the flow 'Mark sold' (`x-openregister-flows`, manual trigger with `next: "next"`, one object write) and `mark-sold` bound to it, and makes its pet page list-navigated. The spec adopts the shipped flow (an unowned flow never runs), opens a pet from the pet list, runs the macro from the header's Actions menu, reads `next: "next"` and the pet `sold`, sees the page land on the next pet of the same list, and one history line naming the action and the run. `1 passed` three times (and twice beside `object-actions.spec.ts`, 7 passed), NC 34.0.6 + PostgreSQL 16, OpenRegister main, nextcloud-vue 2.312.0-dev.37.
- [x] 4.2 Unit tests for the validator, authorisation, sync result, bulk summary and `next` (`ObjectActionsControllerTest`, 15).

## Status, 2026-09-18

**Built: the binding and its refusals (1.1), and the hint's vocabulary (1.2's
declaration half).**

- A declared action may carry `macro: true` and `flow`. `MacroActionBinding`
  owns the SHAPE — a macro with no flow, a flow with `macro` not true, a
  non-string flow — and `MacroActionValidator` owns the three questions about
  the flow itself: it exists, it is published, it has a manual trigger. The
  schema save refuses, naming the action.
- All three flow refusals are SILENT at run time, which is why they are
  refused at save. An action bound to a missing flow appears in the menu, does
  nothing when clicked, and looks exactly like a flow that ran and changed
  nothing. The handler cannot tell those apart and cannot fix either.
- `next` is now the manual trigger's only config key and one of the end node's,
  and `FlowNextHint` resolves the effective value: the end node the run reached
  wins when it declares one, and an end node that declares NOTHING is silence
  rather than an override to `stay`. A word outside the vocabulary is refused
  at authoring time rather than quietly read as the default — read as `stay`, a
  typed `nextItem` would author, save and behave like a setting nobody made.
- `flow` holds the flow's **uuid**. Flows carry no slug; the proposal's word
  was aspirational and the identifier the system actually has is the uuid.

**Two existing tests changed, because this change changes their contract:** the
manual trigger's vocabulary was asserted as empty, and the palette's end-node
vocabulary as `['error', 'message']`. Both now assert the new contract, and the
manual trigger gained a test that its refusal fires.

**Not built:**

- **1.2's second half, the effective `next` in the run RESULT.** `FlowNextHint`
  answers it; nothing puts it in the envelope yet, because the envelope is
  written by the run path that section 2 adds.
- **2.1 and 2.2, the action routes**, single and bulk. There is no
  `/actions/{action}` route on objects at all today, so this is a controller,
  a route pair and the bulk-write path, not a repair.
- **3.1**, the manifest action schema accepting `macro` — nextcloud-vue's, and
  it is inert until the routes exist.
- **4.1**, the e2e, which the spec already excludes until a host honours
  `next`.
- **4.2 is partial**: the validator and the hint are covered; the
  authorisation, sync result and bulk summary are covered by nothing, because
  they are not built.

## Status of section 2, 2026-09-18

**2.1 is built, minus its audit entry.** `POST
/api/objects/{register}/{schema}/{id}/actions/{action}` resolves the object,
checks the caller holds the DECLARED action's own right on it, reads the
binding off the schema, runs the flow with the object as subject, and answers
the run id, the run's outcome and `next`.

- **The right is checked before anything is queued.** Being able to see the
  button is not being allowed to press it, and a run started and then refused
  inside has already written.
- **The right checked is the ACTION's own**, not `update`. Checking a CRUD verb
  would let anyone who may edit a case run every macro bound to it, which is
  the whole point of declaring an action.
- **The caller does not name the flow; the schema does.** An action with no
  binding, or one whose declaration names a flow without `macro: true`, is a
  404 and runs nothing.
- Synchronous by default (D-2): a handler who presses "close and notify"
  expects the case closed when the page refreshes, not a row saying `queued`.
- Attribution is `FlowService::run()`'s, so the run acts as the person
  (ADR-099) and every write inside it is checked against their rights too.
- A refused flow answers 422 with its reason rather than a 500.
- A hint that cannot be read answers `stay`: the only value that cannot move
  somebody somewhere they did not ask to go.

**The audit entry naming the action and the run is NOT written.** The run
itself is recorded and the object writes inside it audit as usual, so nothing
happens unrecorded; what is missing is the row that ties the two together by
name. It belongs with the bulk path, which needs the same entry per object.

**2.2, the bulk route, is not built, and it is bigger than it looks.** It goes
through the bulk object-write path, which owns concurrency, per-item reporting
and its own refusals; wiring a macro into it is that path's change, not this
controller's. Said plainly rather than half-built: a selection route that
looped over this endpoint would have none of those properties while looking
like it did.

**1.2's second half** — the effective `next` in the RUN RESULT — is still open.
This route answers the hint from the flow's manual trigger, which is the
declared value; an end node's override lives in the run envelope, and the
envelope is the run path's to change.
