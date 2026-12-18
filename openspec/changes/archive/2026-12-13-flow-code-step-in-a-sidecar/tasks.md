# Tasks: flow-code-step-in-a-sidecar

## 1. Runner

- [x] 1.1 Runner ExApp `flow-code-runner`: Node 22, `isolated-vm`, `POST /run` and `GET /health`, limits from the request, no file system mounts. Verify: the runner's own test suite runs a per-item and an all-items script, a timeout, a memory overrun and a refused `fetch` to an undeclared host.
  > Done 5 Dec: `exapps/flow-code-runner/` (Node 22, `isolated-vm` 5.0.4, one isolate per call, `node:http` with AppAPI's `AUTHORIZATION-APP-API` signature on every route but `/heartbeat`; `Dockerfile` runs as `node` with no volumes; `appinfo/info.xml` for AppAPI; `make flow-code-runner`). Limits come from the request and are refused above the runner's own ceiling (`RUNNER_MAX_TIMEOUT_MS`, `RUNNER_MAX_MEMORY_MB`); `fetch` exists only with egress hosts, never to a private or loopback address, no redirects followed. `npm test`: 21 pass (per item, all items, timeout, an unsettled await, memory overrun, a refused fetch to an undeclared host and to a private address, the signed HTTP surface). Found on the way: AppAPI cuts an ExApp request at 3 s by default, so `CodeRunnerClient::run()` now passes the step's own time limit plus 5 s (`CodeRunnerClientTest::testARunWaitsForTheCodesTimeLimitNotAppApisDefault`).
- [x] 1.2 Pinned image built in CI with a published digest. Verify: the workflow run shows the digest and the install docs name it.
  > Blocked 5 Dec: lanes may not trigger or add GitHub workflows (NO CI AT ALL, 2 Dec). The image builds with `make flow-code-runner`; a release workflow that pushes it and publishes the digest is the coordinator's.
  > 11 Dec 2026 (or-r1), per Ruben's answer of 10 Dec (a lane writes the release workflow; it runs in the next release window): `.github/workflows/flow-code-runner-image.yml`, manual dispatch only. It checks that info.xml and package.json carry the same version, runs the runner's tests, builds `exapps/flow-code-runner`, pushes `ghcr.io/conductionnl/flow-code-runner:<version>` and writes `<image>:<version>@<digest>` to the job summary. The runner README names it. Open until a release-window run shows the digest (RELEASE WINDOW line queued); then name the digest in the install docs and tick.
  > Done 13 Dec 2026 (ovf-n1): release-window run 49087202116 (main 18b661a3, success) pushed `ghcr.io/conductionnl/flow-code-runner:1.0.0@sha256:c73680922452ace32caa1f4c1c717c68ef2a388c8c82a30539afc11daa6f4dc3`; `exapps/flow-code-runner/README.md` and `docs/features/flows.md` name it.

## 2. Node

- [x] 2.1 `CodeRunnerClient` over AppAPI with a cached health probe, in the shape of `AnonymisationBackendService`. Verify: unit test with a fake `PublicFunctions` for up, down and error answers.
- [x] 2.2 `CodeNode` (`openregister.code`) with `validateConfig()` for language, mode, limits against the instance ceiling and egress hosts; registered in `FlowNodeRegistrationListener`. Verify: `tests/Unit/Service/Flow/Nodes/CodeNodeTest.php`.
- [x] 2.3 Preflight refusal without the runner, and the step report with source, hash, items and logs. Verify: unit tests on `FlowNodePreflight` and on the report. (`IFlowNodeRuntime`, implemented by `CodeNode::unavailableReason()`; `FlowNodePreflight` blocks with `node-runtime-unavailable` naming `flow-code-runner`; `CodeNode::execute()` puts `code` (source, hash, mode) and `runner` (duration, counts) on the step report with the runner's log lines, also on failure. `CodeNodeRunnerAndRightTest`.)
- [x] 2.4 `flow.code` right seeded for administrators, checked on flow save. Verify: `FlowControllerTest` saves a code node without the right and reads 403. (`CodeNode` implements `IFlowNodeRequiresRight` with `flow.code`; `lib/actions.seed.json` seeds it to `admin`; `FlowControllerCodeStepRightTest` through the real `FlowNodeRightsGuard`.)

- [x] 2.5 `POST /api/flow-code/test` (`FlowCodeTestController`): try a code step on sample items outside any flow, for composers such as buildiq's script step; needs `flow.code`, 503 without the runner, 422 with the logs when the code fails, no egress, nothing stored. Verify: `tests/Unit/Controller/FlowCodeTestControllerTest.php`.

## 3. Proof and docs

- [x] 3.1 Add `tests/e2e/ci/flow-code-step.spec.ts` on a stack with the runner: a flow with a code step that upper-cases a field, run it, and read the trace. (live pass, decision 139)
  > Done 5 Dec (or-06, run 3) on Nextcloud 34 with PostgreSQL 16: AppAPI's manual-install daemon on 127.0.0.1 with the runner started from `exapps/flow-code-runner` (`node lib/server.js`, no Docker daemon here). The run found that the step could never be available: `CodeRunnerClient` asked Nextcloud's `IAppManager` whether `flow-code-runner` is enabled, and an ExApp is never in that list (it lives in AppAPI's `oc_ex_apps`). It now asks AppAPI (`PublicFunctions::getExApp()['enabled']`); `CodeRunnerClientTest` 13 pass, 8 fail on the old client. `flow-code-step.spec.ts`: a manual flow upper-cases `naam`, the run item comes out upper-cased, and `GET /api/flow-runs/{uuid}` has the code step's trace entry with source, SHA-256, mode, runner counts and the logged line. `1 passed`. It skips, naming why, on a stack without the runner.
- [x] 3.2 Document the node, the runner install and the limits in `docs/`. (`docs/features/flows.md`, `openregister.code`.)

Acceptance:
- No authored code runs in the Nextcloud process.
- Without the runner the node is hidden and a flow using it refuses to run.
