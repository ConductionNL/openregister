# Flow token semantics

## Why

The sync packages of `integrations-as-flow-configuration` (integriq #4995) run fork, branch and merge flows on the engine. Five engine findings (30 to 34, work package 15) showed that the engine's token rules for those shapes were never written down, and were wrong in four places:

- **30.** Two or more edges into one ordinary node (an OR-merge) fired that node once per arriving branch. An aggregate, collect or anti-join after the merge worked on one branch's items, and the run reported `completed`. `jira-reconcile` and `tempo-reconcile` depend on this not happening.
- **31.** A routing step with declared `exits` sent its token down one exit only, even when its items were tagged for several exits. The items for every other exit were dropped.
- **32.** When two branches reached a merge before it fired, the merge took all their items but only one token. The second token stayed on the merge place, so a later pass fired the merge and everything after it again with 0 items.
- **33.** No test ran a stored flow with parallel streams through the real engine and a persisted run, so these rules were only tested method by method.
- **34.** A merge joined the items of its branches without recording which branch each came from, so an anti-join needed a side field set by hand on every branch before the merge.

## What changes

- **A merge waits for every branch that can still reach it, then fires once with all their items.** A merge is any node two or more edges lead to (not a declared AND-join, `join: true`). This is the inclusive join the join step (`openregister.join`, WP14) already used, now the rule for every merge. A branch a route did not take holds no token and is not waited for, so it never deadlocks the way `join: true` does.
- **`merge: "each"` on a node keeps the older rule** of firing once per arriving branch, for a flow that relies on it.
- **A repair step writes `merge: "each"` on every merge of every flow stored before the upgrade, once** (an app config flag), so no deployed flow changes behaviour. A flow saved or imported after the upgrade gets the new rule. The preflight warns about an aggregate, anti-join or collect after a merge that fires per arrival.
- **A firing takes every token whose items it received.** A merge that fires once for two arrivals leaves no token behind, so nothing fires again with 0 items.
- **A routing step takes every exit its items are tagged for.** Items for an exit go to that exit only. When no item is tagged, the first unconditioned exit is the else, as before.
- **Items that land on a merge record the branch they came from** in the item envelope (`branch`): the edge's `branch` label, or the id of the node the edge leaves. Merge and join keep it on their output and write it into the record with `branchField`. The anti-join reads it when no `sideField` is set.
- **An end-to-end harness** (`tests/Unit/Service/Flow/Harness/`) runs a flow document as a stored run through the real engine, stream walk and firing commit, pass by pass, over a persisted run row, and reads back the step rows, streams, marking and items.

## Why waiting, not a save-time refusal

The brief offered two options: wait for every branch, or refuse or warn at save time when a step that reads its whole input sits after an unjoined merge. Waiting is the safer one:

- A refusal makes every such flow fail to import, and pushes the same fix onto every author, while every other merge would still fire per arrival.
- Waiting is what an author means by drawing two edges into one step. For a step that handles items one by one it changes nothing but the number of firings: the step sees the same items, once.
- The rule is already proven by the join step (WP14), so the engine gains no new mechanism, only a wider use of it.
- The old rule stays available per node (`merge: "each"`), the repair step keeps every stored flow on it, and the preflight warning names the risk wherever it stays.

## Impact

- Engine: `FlowMergeNodes` and `FlowPerArrivalMerges` (new), `FlowInclusiveJoin`, `FlowItemPlacement`, `FlowHopRouting`, `FlowTokenRouter`, `FlowStreamWalk`, `FlowFiring`, `FlowRunCommit`, `FlowItemShape`, `FlowNodePreflight`.
- Steps: merge, join and anti-join keep and read the branch. Nothing provider-specific.
- Repair: `PinPerArrivalMerges` and `PerArrivalMergePin` (post-migration and install).
- Modifies `flow-engine-sync-nodes-2` (WP14): its scenario "the same flow with an ordinary step in place of the join runs the tail once per branch" now holds only with `merge: "each"`.
- A run that is in flight during the upgrade is pinned to the definition it started with, which carries no `merge` key, so its remaining merges follow the new rule.
- integriq packages: see the PR for the flows of `configurations/atlassian-jira-tempo/` that change behaviour.
