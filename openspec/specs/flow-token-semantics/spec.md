# flow-token-semantics Specification

## Purpose
How tokens move through a flow with forks, routing exits and merges: a merge fires once with every branch, a routing step takes every tagged exit, a firing takes every folded token, and each item records the branch it came from.

## Requirements

### Requirement: A merge waits for every branch that can still reach it

A node that two or more edges lead to, and that does not declare `join: true`, is a merge. The engine SHALL NOT fire a merge while a marked place other than its own input place can still reach that input place, unless that place is itself reachable from the merge (a loop through the merge). A branch whose token a routing step withdrew SHALL NOT be waited for. When the merge fires, it SHALL receive the items of every branch that reached it. A stream pass SHALL NOT count a waiting merge as work left, so a run whose other branch is parked suspends instead of being re-queued.

A node that declares `merge: "each"` SHALL instead fire once per arriving branch, as merges did before this change.

#### Scenario: An aggregate after a merge sees every branch once

- **GIVEN** a stored flow that forks into a branch of one step and a branch of two steps, both leading to an aggregate step, followed by a tail step
- **WHEN** the run is advanced until it settles
- **THEN** the aggregate fires once with the items of both branches, and the tail fires once
- **AND** no token is left on any place but an end place
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAnAggregateAfterAMergeSeesEveryBranchOnce` (phpunit)

#### Scenario: A merge waits for a parked branch

- **GIVEN** the same flow, where the longer branch parks on its second step
- **WHEN** the first pass ends
- **THEN** the run is suspended and the aggregate has not fired
- **AND** once the branch resumes, the aggregate fires once with the items of both branches
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAMergeWaitsForAParkedBranch` (phpunit)

#### Scenario: A merge does not wait for a branch a route did not take

- **GIVEN** a route with exits `bugs` and `rest` whose branches meet at an aggregate, and only items for `bugs`
- **WHEN** the run is advanced
- **THEN** the aggregate fires once with the `bugs` items and the run completes
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAMergeDoesNotWaitForABranchARouteDidNotTake` (phpunit)

#### Scenario: A per-arrival merge keeps the older rule

- **GIVEN** the forked flow with `merge: "each"` on the node both branches lead to
- **WHEN** the run is advanced
- **THEN** that node fires once per arriving branch, every record arrives, and no firing has 0 items
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAPerArrivalMergeStillFiresOncePerBranch` (phpunit)

### Requirement: Flows stored before this change keep their merge rule

A repair step SHALL write `merge: "each"` on every merge of every stored flow that does not declare `merge`, and SHALL NOT write it on a join step. It SHALL run once, recorded by the app config flag `flow_merge_rule_pinned`, so that a flow saved after the upgrade keeps the new rule; a fresh install SHALL set the flag. When the flows cannot be read, the step SHALL warn and leave the flag unset. A flow that cannot be written SHALL be named in a warning and adopt the new rule, and the step SHALL go on with the other flows. The step SHALL reach stored flows through a Processes contract in the Kernel that sees the flows of every organisation, not through the flow storage itself.

The preflight SHALL warn, with reason `merge-fires-per-arrival`, about every aggregate, anti-join or collect step that a merge with `merge: "each"` reaches without a waiting merge or join in between.

#### Scenario: The first upgrade pins, a later one does not

- **GIVEN** a stored flow with a merge and a stored flow without one
- **WHEN** the repair step runs for the first time
- **THEN** only the first flow is written, with `merge: "each"` on its merge, and the flag is set
- **AND** when the step runs again, no flow is written
- @e2e exclude repair step without a screen; covered by `tests/Unit/Repair/PinPerArrivalMergesTest.php::testItPinsTheMergesOfStoredFlowsOnceAndSetsTheFlag` and `::testASecondUpgradeLeavesFlowsSavedSinceAlone` (phpunit)

#### Scenario: The preflight names a stream-consuming step after a per-arrival merge

- **GIVEN** a merge with `merge: "each"` followed by an aggregate
- **WHEN** the flow is inspected
- **THEN** a warning names the aggregate and the merge
- @e2e exclude preflight rule without a screen of its own; covered by `tests/Unit/Service/Flow/FlowMergeNodesTest.php::testAPerArrivalMergeBeforeAStreamConsumerIsWarnedAbout` (phpunit)

### Requirement: A firing takes every token whose items it received

A firing SHALL take off each input place one token for every stream standing on that place (at least one), because it receives every item on that place. Two branches that reach a merge before it fires SHALL leave no token on the merge's place after it fires, under either merge rule, and no step SHALL fire again with 0 items because of a leftover token.

#### Scenario: Arrivals merged into one firing leave no token behind

- **GIVEN** a stored flow whose two one-step branches both reach a merge before it fires
- **WHEN** the run is advanced, with the merge on either rule
- **THEN** neither the merge nor the step after it fires with 0 items, and no token remains on the merge's place
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testArrivalsMergedIntoOneFiringLeaveNoTokenBehind` (phpunit)

### Requirement: A routing step takes every exit its items are tagged for

When a node declares `exits` and no conditioned exit holds, the engine SHALL take every unconditioned exit that an item is tagged for (by exit id or target place), and SHALL send each item only to the exit it is tagged for. When no item is tagged for any exit, it SHALL take the first unconditioned exit, as before. An exit no item is tagged for SHALL NOT be taken.

#### Scenario: Items for two exits reach both

- **GIVEN** a route with exits `bugs`, `stories` and `rest`, and two items tagged `bugs` and one tagged `stories`
- **WHEN** the run is advanced
- **THEN** the `bugs` branch fires once with two items, the `stories` branch once with one item, and the `rest` branch does not fire
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testARouteTakesEveryExitItsItemsAreTaggedFor` (phpunit)

### Requirement: A merge records which branch each item came from

Items that land on a merge, a join step or a declared AND-join SHALL carry the branch they arrived over in the item envelope key `branch`: the arriving edge's `branch` label, or, without one, the id of the node the edge leaves. Item normalisation SHALL keep the key. The merge and join steps SHALL keep the branch on each output item that came from one branch, and with `branchField` (a dotted path) SHALL write it into the record: the branch, or the list of branches of a record merged from several. Without `branchField` the record SHALL NOT change.

The anti-join's `sideField` SHALL be optional. Without it, an item's side SHALL be its recorded branch, so `rightValue` names the right branch.

#### Scenario: An anti-join after a merge needs no side field

- **GIVEN** a merge of a listed branch and a stored branch, followed by an anti-join with `leftKey` and `rightValue` set to the stored branch's last step id, and no `sideField`
- **WHEN** the run is advanced
- **THEN** the anti-join emits the left items without a match on the stored branch
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAnAntiJoinReadsTheBranchTheMergeRecorded` and `tests/Unit/Service/Flow/FlowBranchRecordingTest.php::testAnAntiJoinWithoutASideFieldSplitsOnTheBranch` (phpunit)

#### Scenario: An edge label names the branch

- **GIVEN** edges labelled `branch: source` and `branch: register` into a join step with `branchField: origin`
- **WHEN** the run is advanced
- **THEN** every record after the join has `origin` set to the label of the edge it arrived over
- @e2e exclude engine behaviour without a screen of its own; covered by `tests/Unit/Service/Flow/FlowTokenSemanticsEndToEndTest.php::testAnEdgeLabelNamesTheBranchAndBranchFieldRecordsIt` (phpunit)

### Requirement: Token semantics are tested on stored runs

The test suite SHALL include a harness that runs a flow document as a stored run through the real engine, the real stream walk and the real firing commit, advancing it pass by pass as the worker does, over a run row that is read and written as the database would. It SHALL expose the step rows, the streams, the final marking and the items each step received. Fork, branch, merge, join, route and aggregate semantics SHALL be tested through it.

#### Scenario: The harness reads back what a stored run wrote

- **GIVEN** a forked flow with a merge and an aggregate
- **WHEN** the harness runs it
- **THEN** the test reads the firings per step from the step rows and the marking from the stored run row
- @e2e exclude test infrastructure; it is the PHPUnit harness itself (`tests/Unit/Service/Flow/Harness/StoredFlowRunHarness.php`, used by FlowTokenSemanticsEndToEndTest)
