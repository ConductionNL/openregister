# Tasks: flow-error-branch-and-step-retry

## 1. Engine

- [x] 1.1 `FlowErrorPolicy::for()` used by both walks and `FlowRunWorker`; behaviour unchanged for stop, continue and dead_letter. Verify: existing `FlowEngineTest` cases pass unchanged, plus one per policy through the helper.
- [x] 1.2 Step retry through `FlowSuspension` with the attempt on the resume state, fixed and exponential delay, caps refused at save. Verify: `tests/Unit/Service/Flow/FlowEngineRetryTest.php` fails twice then succeeds, and a fourth failure with `attempts: 3` counts as failed.
- [x] 1.3 `ON_ERROR_BRANCH` with `errorTo`, failed items carrying `json.error`, preflight refusal without an `error` edge. Verify: `tests/Unit/Service/Flow/FlowEngineErrorBranchTest.php` with a per-item node where one of three items fails.

## 2. Trace, proof and docs

- [x] 2.1 Trace entries per attempt and the `branched` outcome. Verify: unit test reads the step report.
- [x] 2.2 Add `tests/e2e/ci/flow-error-branch.spec.ts`: a flow whose HTTP step calls an unreachable host, with `retry` 2 and an error branch that writes a note; assert the note and three attempts in the trace. (live pass, decision 139)
  - 5 Dec 2026: live on Nextcloud 34 + PostgreSQL 16 (OpenRegister main), 1 passed (3.8 min). OpenRegister's node catalogue has no HTTP node (that is openconnector's), so the failing step is an object write refused by validation, the same on every try. The trace holds attempts 1, 2, 3 with outcomes `retrying`, `retrying`, `branched`; the error branch writes one note; the refused write stored nothing. Each retry waits for the once-a-minute run worker, so the spec drives `/cron.php` for up to six minutes.
- [x] 2.3 Document retry and the error branch in `docs/`, with the idempotency warning.
  - `docs/features/flows.md`: "Errors per node" names `branch`, "Retrying a step" (keys, caps, suspension, the idempotency warning, the log entries) and "The error branch" (`fromExit: "error"`, `json.error`, per-item, refused before any step runs without an edge). Found on the way: both refusals run in `FlowDefinitionBuilder::build()`, which only `FlowEngine` calls when a run starts; no save or publish path calls it, so the Acceptance line "refused at publish" is not met yet. Not changed here.
- [x] 2.4 Open a nextcloud-vue issue for drawing the `error` output on `CnFlowCanvas`, and link it here. (ConductionNL/nextcloud-vue#2833, 5 Dec 2026: draw the `error` handle on `CnGraphCanvas`/`CnFlowNode`, store `fromExit: "error"`, and flag a branch without an edge in the canvas check.)

Acceptance:
- A retry never blocks a worker.
- A branch with no edge is refused at publish, not discovered at run time.
