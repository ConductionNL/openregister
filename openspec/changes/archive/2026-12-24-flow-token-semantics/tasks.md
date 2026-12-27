# Tasks

- [x] 1. `FlowMergeNodes` (merge points, `merge: "each"`, branch labels) and `FlowPerArrivalMerges` (per-arrival warnings); `FlowInclusiveJoin` waits on every merge (finding 30), with tests (`FlowMergeNodesTest`, `FlowInclusiveJoinTest`).
- [x] 2. A firing takes every folded token off its input place (`FlowStreamWalk::tokensOn()`, `FlowFiring::withTokensTaken()`, `FlowRunCommit::markingAfter()`) (finding 32), with an end-to-end test.
- [x] 3. A routing step takes every tagged exit (`FlowTokenRouter::elseExit()`) (finding 31), with an end-to-end test.
- [x] 4. Branch recording: item envelope `branch`, `ItemFiring::$branches`, merge and join `branchField`, anti-join side from the branch (finding 34), with tests (`FlowBranchRecordingTest`).
- [x] 5. Stored-run harness and end-to-end tests (`Harness/StoredFlowRunHarness`, `FlowTokenSemanticsEndToEndTest`) (finding 33).
- [x] 6. Repair step `PinPerArrivalMerges` (with `PerArrivalMergePin`, self-contained so the repair area does not reach into the flow engine) and the preflight warning, with tests (`PinPerArrivalMergesTest`).
- [x] 6b. The repair step reads and writes stored flows only through the Kernel contract `Processes\FlowGraphMaintenanceInterface` (implemented by `Service\Flow\FlowGraphMaintenance`, bound in `ProcessesServiceBindings`), never through the flow mapper (ADR-013 Rule 1; `ComponentDependencyRulesTest`), with tests (`FlowGraphMaintenanceTest`, `PinPerArrivalMergesTest`).
- [x] 7. integriq: drop the hand-set `side` fields of `jira-reconcile` and `tempo-reconcile` once this lands, or keep them (they still work). Decided (24 Dec): keep them. They now sit in integriq's mappings `jira-issue-listed` and `jira-case-stored` (the reconcile flows themselves set none), they still work, and removing them is a package change with no gain for the engine.
