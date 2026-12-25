# flow-sync-nodes-2 Specification

## Purpose
Flow steps that sync packages need to bring routed branches back together, gather a stream into one item, read the state another app configures, and refuse an anti-join whose source side came back empty. They came from building the Jira, Tempo and GitHub sync packages as flows (change `flow-engine-sync-nodes-2`).

## Requirements

### Requirement: A join step rejoins conditional branches

The flow engine SHALL offer a step `openregister.join`. Several edges MAY lead to it; they share its input place, so every branch that runs adds its items there. The engine SHALL NOT fire a join step while a marked place other than its own input place can still reach that input place, unless that place is itself reachable from the join (a loop through the join). A branch whose token a routing step withdrew SHALL NOT be waited for.

With an empty `key` the step SHALL pass on every item it received. With a `key` (a dotted path) it SHALL merge the records that share a scalar, non-empty value at that path into one record, field by field, the later record winning a value both set, in first-arrival order; a record without a value SHALL be passed on unmerged. The step SHALL be side-effect free.

A stream pass SHALL NOT count a join step that waits on a token upstream as work left, so a run whose upstream branch is parked suspends instead of being re-queued.

#### Scenario: The tail after a join runs once with both branches

- **GIVEN** a flow that splits into a short and a long branch that meet at a join step, followed by a tail step
- **WHEN** the run walks the flow
- **THEN** the join fires once with the items of both branches, and the tail runs once with both
- **AND** the same flow with an ordinary step in place of the join runs the tail once per branch
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (FlowInclusiveJoinTest)

#### Scenario: A branch the route did not take is not waited for

- **GIVEN** a route whose condition sends the item to the high branch, and both branches meet at a join step
- **WHEN** the run walks the flow
- **THEN** the low branch never runs, and the tail runs once with the high branch's item
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (FlowInclusiveJoinTest)

#### Scenario: Records of the same item are merged

- **GIVEN** a join step with `key: case.uuid` receiving `{case: {uuid: c-1}, title: from a}` and later `{case: {uuid: c-1}, title: from b, contract: {id: k}}`
- **WHEN** it runs
- **THEN** it emits one record for `c-1` with `title: from b` and the `contract`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (JoinNodeTest)

### Requirement: A collect step gathers the stream into one item

The flow engine SHALL offer a step `openregister.collect` with the config `into` (default `items`), `groupBy` (optional dotted path), `cap` (optional whole number of at least 1), `onCap` (`fail`, the default, or `truncate`) and `emitEmpty` (default false). Without `groupBy` it SHALL emit one item `{<into>: [records], count}`; with `groupBy` one item per distinct scalar value `{key, <into>, count}` in first-seen order, leaving out items without a value. When a list holds more records than `cap`, the step SHALL fail with the count and the cap under `fail`, and under `truncate` keep the first `cap` records and add `total` and `truncated: true`. With no input items it SHALL emit nothing, unless `emitEmpty` is true and there is no `groupBy`, when it SHALL emit one item with an empty list. The step SHALL be side-effect free and SHALL refuse an invalid `cap`, `onCap` or `emitEmpty`.

#### Scenario: A stream past its cap fails the step

- **GIVEN** a collect step with `cap: 3`
- **WHEN** four items reach it
- **THEN** the step fails, naming 4 records and the cap of 3
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (CollectNodeTest)

#### Scenario: One item per project

- **WHEN** items of projects A, B and A, and one without a project, reach a collect step with `groupBy: project.key`
- **THEN** it emits an item for A with two records and an item for B with one
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (CollectNodeTest)

### Requirement: A flow reads another app's entity state through a registered reader

OpenRegister SHALL dispatch `RegisterFlowEntityReadersEvent`, once per request, on which an app registers a reader for an entity type named `<app>.<entity>`; the first registration of a type SHALL win and a malformed type SHALL be refused with a warning. A reader SHALL receive a `FlowEntityReadRequest` (entity type, reference, and the account the run acts as: `runAs`, else who triggered it, else empty) and SHALL return the entity's state as an array, or null when the run may not see an entity by that reference. The state lands in items and run logs, so a reader SHALL NOT return credentials or other secrets.

The flow engine SHALL offer a step `openregister.entity-read` with `entity`, `reference` (a template over the item), `output` (default `entity`) and `onMissing` (`null`, the default, `skip` or `fail`). It SHALL put the state on `output` for every item, read each distinct reference once per step run, fail when a reference renders empty, when no app reads the entity type, or when the reader fails, and treat a missing entity as `onMissing` says. The step SHALL be side-effect free.

#### Scenario: A flow reads a source's webhook state

- **GIVEN** an app registered a reader for `testapp.source` that knows `jira-cloud`
- **WHEN** an entity-read step with `reference: "{{src}}"` runs on two items whose `src` is `jira-cloud`
- **THEN** both items carry the source's state under `entity`
- **AND** the reader was asked once, with the account the run acts as
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (EntityReadNodeTest, FlowEntityReadersTest)

#### Scenario: An entity type no app reads fails the step

- **WHEN** an entity-read step names `otherapp.thing`
- **THEN** the step fails and names the entity types that can be read
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (EntityReadNodeTest)

### Requirement: An anti-join can refuse an empty right side

The anti-join step SHALL accept `refuseEmptyRight` (true or false, default false). When it is true and no item on the right side arrives, the step SHALL fail with a reason that names the side field, the right value and how many left items would have counted as missing, instead of emitting the left items. A right item without a key value SHALL still count as a right side.

#### Scenario: An empty source read does not mark every case removed

- **GIVEN** an anti-join with `refuseEmptyRight: true` and two register items on the left
- **WHEN** no source item arrives on the right
- **THEN** the step fails, saying all 2 left items would count as missing
- **AND** without `refuseEmptyRight` the same input emits both left items
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AntiJoinNodeTest)
