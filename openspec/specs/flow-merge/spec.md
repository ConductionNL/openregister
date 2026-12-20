# flow-merge Specification

## Purpose
Where items live while a flow runs: per place rather than per run, so branches keep their own items, a merge combines them and a loop batches them.

## Requirements

### Requirement: Items belong to places, not to the run (REQ-FM-001)

The engine SHALL carry an item list per PLACE, not one list for the whole run.
A parallel split SHALL hand each branch the items from the split point; a join
SHALL read the concatenation of every incoming branch's items, in the froms'
declared order.

The buffers SHALL be seeded from the current marking, so a resumed run's stored
items land on the place that holds the token.

#### Scenario: Parallel branches do not see each other

- **GIVEN** a split to two branches from one seed item
- **WHEN** each branch runs
- **THEN** each receives the seed item, not the other branch's output
- @e2e exclude covered by tests/Unit/Service/Flow/FlowMergeTest.php::testParallelBranchesDoNotSeeEachOther (phpunit)

#### Scenario: A join reads every branch

- **GIVEN** two branches that each stamp a distinct marker, converging on a join
- **WHEN** the join fires
- **THEN** it receives one item from each branch
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowMergeTest::testAJoinReadsTheItemsFromEveryBranch

### Requirement: Merge combines branch items (REQ-FM-002)

`openregister.merge` SHALL combine the items the join gave it. `append` keeps
them all; `mergeByKey` groups items sharing a `key` value and shallow-merges
each group, the later branch winning a field collision; `unique` keeps the
first item per `key` value.

A keyed mode with no `key`, or an unknown mode, SHALL be refused at save time.

#### Scenario: mergeByKey enriches

- **GIVEN** two items with the same key carrying different fields
- **WHEN** merged by that key
- **THEN** one item results, carrying both fields
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/MergeNodeTest.php::testMergeByKeyGroupsAndEnriches (phpunit)

### Requirement: Loop batches an item list (REQ-FM-003)

`openregister.loop` SHALL split its items into fixed-size batches, emitting one
item per batch carrying `batchIndex`, `batchCount` and the slice under `items`.
An empty input SHALL yield no batches. A batch size below one SHALL be refused
at save time.

#### Scenario: Seven items in batches of three

- **GIVEN** seven items and a batch size of three
- **WHEN** the loop runs
- **THEN** three batch-items result, sized 3, 3 and 1
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\LoopNodeTest::testItSplitsIntoBatchesOfTheConfiguredSize


### Requirement: An OR-merge place keeps every firing's items

When several steps lead to one node without a declared `join`, every firing of a
predecessor SHALL add its items to the node's input place. A firing SHALL NOT
replace items an earlier firing left there and the node has not yet consumed.
When the node fires it SHALL read every item on its input place and clear it.

#### Scenario: Shards converge on one node

- **GIVEN** a flow where a trigger fans out to three shard steps, and each shard
  leads to one `hits` node without `join`
- **WHEN** the run walks the flow
- **THEN** the `hits` node receives the item of every shard exactly once
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowOrMergeTest::testEveryShardReachesTheConvergingNode

#### Scenario: Two firings onto an occupied place

- **GIVEN** a place holding one unconsumed item from step `s1`
- **WHEN** step `s2` fires one item onto the same place
- **THEN** the place holds both items, `s1`'s first
- **AND** the input places of `s1` and `s2` are cleared
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowOrMergeTest::testASecondFiringOntoAnOccupiedPlaceAppends
