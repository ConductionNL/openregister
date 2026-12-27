# Lane iafc-wp15-tokens: finish WP15 (flow token semantics, findings 30-34), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

openregister branch `feature/wp15-flow-token-semantics`, head `9f5fa8e5b5d`. It is one commit on top of `feature/wp14-flow-sync-nodes` (#16592), so it merges after #16592. Openspec change `openspec/changes/flow-token-semantics/`.

## Semantics built
- **30, merges.** A node with two or more incoming edges (without `join: true`) waits for every branch that can still reach it, then fires once with all their items.
  - This is WP14's inclusive join: `FlowMergeNodes::waitingNodeIds` feeds `FlowInclusiveJoin`.
  - `merge: "each"` keeps the old rule.
  - The repair step `PinPerArrivalMerges` pins every stored flow's merges to `each` once, using the flag `flow_merge_rule_pinned`.
  - The preflight warns `merge-fires-per-arrival` when a stream-consuming step follows an `each` merge.
- **31, routed exits.** `FlowTokenRouter::elseExit` takes every tagged unconditioned exit.
- **32, leftover tokens.** A firing takes one token per stream it folded in (`FlowStreamWalk::tokensOn`, `FlowFiring::withTokensTaken`, `FlowRunCommit::markingAfter`).
- **33, the harness.** `tests/Unit/Service/Flow/Harness/` holds StoredFlowRunHarness, HarnessRunMapper, HarnessNodeDispatcher and FlowTokenSemanticsEndToEndTest (8 tests).
- **34, branch of origin.** Items carry `branch` in the envelope. Merge and join can write it with `branchField`. The anti-join's `sideField` is optional.

## Verified
- Diff check: clean.
- `unit_ratchet --new-units` against #16592's branch: 0 new findings.
- migration-version: 0. Full lint: 0. Full phpcs: 0.
- phpunit on 6,645 tests (Service/Flow, Repair, Listener, and the flow controller, MCP, worker and binding tests): only the 2 inherited static-call errors.
- Control run: the new tests fail on the old engine.
- WP6 impact: only `jira-reconcile` and `tempo-reconcile` change; their `together` merge now waits for both branches.

## What remains
1. Merge origin/main, and the latest `feature/wp14-flow-sync-nodes`, which lane iafc-wp14-sync-nodes is still fixing.
2. Run the full phpmd, psalm and phpstan, and check:modularity.
3. Open the PR to main. The body holds:
   - "contains #16592; merge it after #16592";
   - the semantics above, the WP6 impact and the inherited reds;
   - the note that WP14's spec sentence "an ordinary step in place of the join runs the tail once per branch" now holds only with `merge: "each"`.
4. Engine finding for the PR body: a stream that reaches an end place keeps status `running`; the harness filters these out.

## Evidence from the local Jira dry run
445 issues produced 446 child runs: one issue's sub-flow ran twice. That fits finding 32 (a leftover token re-firing). Check the new harness covers a sub-flow fan-out with a merge after it.

## Traps
- **Pinned runs:** a run in flight during the upgrade is pinned to its old definition, so its remaining merges follow the new rule.
- **Merge after a `join: true`:** a merge waits on any upstream token, even one in front of a `join: true` that never fires. Such a run can complete without firing the merge.
- **The repair flag:** it is set even when one flow fails to write.
- **The modularity gate:** it refuses `lib/Repair` referencing concrete `lib/Service/Flow` classes, which is why `PerArrivalMergePin` repeats the detection.
- **Config keys:** `FlowNodeConfigVocabularyTest` needs config keys as string literals.
- **Goldens:** re-record `tests/Unit/Service/Flow/Nodes/Golden/LogicNodes.json` by deleting it and running with `OR_GOLDEN_RECORD=1`.
