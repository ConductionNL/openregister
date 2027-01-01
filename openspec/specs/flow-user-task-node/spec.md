# flow-user-task-node Specification

## Purpose
One step type that puts a performer into a flow graph: it creates a task,
parks the run until that task reaches a terminal state, hands the outcome to
the nodes downstream so they can route on it, and terminates its task when
the run or the branch that owns it dies.

## Requirements

### Requirement: A user-task step creates exactly one task and suspends the run

The system SHALL provide a step node type `openregister.user-task`. On its
first firing with items, the node SHALL create ONE task through the
`flow-tasks` task service and SHALL then suspend the run.

The created task SHALL carry the run's uuid and this node's id as
provenance, so the task can be traced back to the step that asked for it and
so cancellation propagation can find it.

The node SHALL NOT create a second task on a later firing of the same node
in the same run. Whether a task already exists SHALL be determined from THIS
node's own resume slot, not from run-level state — a heartbeat wake, a lost
delivery, or a duplicated worker pass MUST NOT produce a second task in
somebody's inbox.

A firing that carries NO items SHALL create no task and SHALL NOT suspend
the run: suspension is a run-level act, and an empty branch reaching this
node is the normal case in a priority-ordered graph.

Task creation SHALL be delegated in full. The node SHALL NOT define a task
field, a lifecycle state, a routing strategy or an authorization rule of its
own; every one of those belongs to `flow-tasks`.

#### Scenario: The first firing produces a task and a suspended run

- **GIVEN** a flow whose graph contains one `openregister.user-task` node
- **WHEN** the run reaches that node carrying one item
- **THEN** exactly one task MUST exist carrying the run's uuid and the node's
  id
- **AND** the run MUST be suspended
- @e2e a flow with a user task suspends and the task appears in the inbox

#### Scenario: A heartbeat wake does not create a second task

- **GIVEN** a run suspended on a user-task node whose task is still open
- **WHEN** the worker wakes it on its heartbeat and the node fires again
- **THEN** the task count for that run and node MUST still be one
- **AND** the run MUST suspend again
- @e2e exclude engine-internal wake, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAHeartbeatWakeCreatesNoSecondTaskAndKeepsAskedAt

#### Scenario: An empty branch creates nothing

- **GIVEN** a routing node that sent every item down a sibling branch
- **WHEN** the user-task node on the empty branch fires with no items
- **THEN** no task MUST be created
- **AND** the run MUST NOT suspend
- @e2e exclude engine-internal suspend rule — covered by UserTaskNode unit
  tests

### Requirement: An assignee read from the item falls back to the declared fallback

When a step's `assignee` is read from the item (it carries a `{{ … }}`
placeholder) and the item names nobody, the step SHALL take its
`routingFallback` as the assignee, provided the step configures no candidate
pool. An unassigned step is open to anyone who can see the run, so leaving
the assignee empty would widen who may answer beyond what the author wrote;
the fallback is who the author named for exactly this case.

A literal empty assignee, an item that does name somebody, and a step with a
candidate pool SHALL keep their behaviour: the fallback applies only where
the item's field was the author's only way of naming the performer.

The task row SHALL store a typed `routingFallback` as its `type:id` string,
never as the cast of an array.

#### Scenario: A case without a handler goes to the declared group

- **GIVEN** a step with `assignee: {type: user, id: "{{ assignee }}"}` and
  `routingFallback: {type: group, id: behandelaars}`
- **WHEN** the run reaches it with a case that has no `assignee`
- **THEN** the task MUST be assigned to the group `behandelaars`
- **AND** only members of `behandelaars` MUST be able to answer it
- @e2e exclude performer resolution and task authorisation, no screen of their own; asserted by phpunit:Service\Flow\UserTaskFallbackGroupScenarioTest::testACaseWithoutAHandlerGoesToTheDeclaredGroupAndOnlyItsMembersMayAnswer (the task is stored as group:behandelaars; two members may complete it, a stranger and the requester may not) and Service\Flow\Nodes\UserTaskItemPerformersTest::testAnEmptyItemAssigneeFallsBackToTheDeclaredFallback

#### Scenario: A case with a handler goes to the handler

- **GIVEN** the same step
- **WHEN** the run reaches it with a case whose `assignee` is `sanne`
- **THEN** the task MUST be assigned to `sanne`
- @e2e exclude performer resolution, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskItemPerformersTest::testTheFallbackIsOnlyForAnEmptyItemAssignee

### Requirement: The run continues on task TERMINALITY, never on a nudge

A suspended user-task node SHALL continue the run only when its task has
reached a terminal state. While the task is non-terminal the node SHALL
suspend again.

The node SHALL read the TASK to decide this. It SHALL NOT accept the run
context's signal slot as an answer: a signal is one slot per run, consumed
by the walk it wakes, and a flow with two user-task nodes would otherwise
have the second read an answer given to the first.

Completing the task SHALL make the run due. The wake SHALL carry the task's
outcome bag (the same bag the node writes onto the items) in the run's signal
slot, never an empty payload: the slot is still not an answer the node reads,
but an empty wake overwrote whatever a leaf app had signalled about the same
completion and left the run's context saying nothing about it. A completion that is delivered
while the run is still mid-walk, or whose delivery fails, SHALL NOT strand
the run: the node SHALL suspend with a heartbeat `resumeAt` so a lost wake
costs one heartbeat interval rather than the flow. The node SHALL NOT
suspend with a null `resumeAt`.

`POST /api/flow-runs/{uuid}/resume` SHALL NOT be able to complete a user
task. That endpoint authorizes only that the caller may run the FLOW; a user
task is completed through the task service's authorized verbs or not at all.
A resume posted against a run suspended on a user-task node SHALL leave the
task and the run's suspension unchanged.

#### Scenario: Completing the task advances the run

- **GIVEN** a run suspended on a user-task node
- **WHEN** the assignee completes the task
- **THEN** the run MUST become due
- **AND** on the next advance the node MUST NOT suspend again
- @e2e completing a task from the inbox advances its flow run

#### Scenario: A claim is not a completion

- **GIVEN** a run suspended on a user-task node whose task is unclaimed
- **WHEN** a pool member claims it
- **THEN** the run MUST remain suspended
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/UserTaskNodeTest.php::testAClaimIsNotACompletion (phpunit)

#### Scenario: The resume endpoint cannot answer for a performer

- **GIVEN** a run suspended on a user-task node, and an authenticated user
  who may run the flow but is not the task's performer
- **WHEN** that user posts a decision to the run's resume endpoint
- **THEN** the task MUST remain non-terminal
- **AND** the run MUST remain suspended

#### Scenario: A suspended user task is reachable by the clock

- **GIVEN** a run suspended on a user-task node
- **WHEN** its persisted resume time is read
- **THEN** it MUST NOT be null
- @e2e exclude engine-internal resume time, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testTheFirstFiringCreatesOneTaskAndSuspendsWithAHeartbeat

#### Scenario: The wake carries the outcome bag
- **GIVEN** a run suspended on a user-task node
- **WHEN** its task is completed with outcome `approved` by `alice`
- **THEN** the run's signal slot SHALL hold the task's outcome bag, with `outcome: approved` and `completedBy: alice`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\FlowTaskBridgeTest::testTheWakeCarriesTheOutcomeBagNotAnEmptyPayload

### Requirement: The outcome is written onto every item, not only onto the run

When the node continues, it SHALL write the task's completion result onto
EVERY item it passes on, under a configurable key defaulting to `task`.

The written value SHALL carry at minimum the outcome, the comment where one
was given, the completing identity, the performer type, and the
`on_behalf_of` identity where the completion was delegated.

Writing it onto the items rather than into run-level context is normative,
not incidental: the steps that follow route PER ITEM, and a switch cannot
branch on something only the run holds.

The node SHALL leave any item that is not a value bag untouched rather than
failing the run.

The outcome bag a user-task step places on its items SHALL include the
performer's form answers, under the key `answers`, taken from the task's
recorded responses.

An empty or absent set of responses SHALL yield an empty `answers`, never a
missing key. A downstream expression reading `answers.reason` must fail the
same way whether the form was skipped or the step declared none, rather than
failing differently and teaching authors to guard for both.

This closes a gap rather than adding a feature: a step could already declare
a form, the values were already validated against the subject schema and
already stored on the task, and the portal-task node already places them on
its bag. Only this node's bag omitted them, so every answer a person typed
was collected and then discarded.

#### Scenario: A downstream switch branches on the outcome

- **GIVEN** a user-task node followed by a switch keyed on the outcome
- **WHEN** the task is completed with a rejecting outcome
- **THEN** every item leaving the node MUST carry that outcome under the
  configured key
- **AND** the switch MUST take the rejection edge
- @e2e a rejected task routes the flow down its rejection branch

#### Scenario: A delegated completion names both identities on the item

- **GIVEN** a task completed by a delegate acting on behalf of the assignee
- **WHEN** the run continues
- **THEN** the item payload MUST name the delegate as the completing
  identity and the assignee as the on-behalf-of identity
  completion
- @e2e exclude item payload shape, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testADelegatedCompletionNamesBothIdentities

#### Scenario: A form answer reaches the following step

- **GIVEN** a user-task step declaring the fields `reason` and `amount`
- **WHEN** the performer completes it, filling both
- **THEN** the items leaving the step MUST carry `answers.reason` and
  `answers.amount`
- **AND** a Switch on `answers.reason` MUST be able to route on it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test (the answer and a Switch condition on it); asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testWhatThePerformerFilledInReachesTheFollowingStep

#### Scenario: A step with no form yields an empty answers set

- **GIVEN** a user-task step declaring no form
- **WHEN** it is completed
- **THEN** the bag MUST carry `answers` as an empty set, not omit it
- @e2e exclude item payload shape, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAStepWithNoFormStillCarriesAnEmptyAnswersSet

### Requirement: A rejecting outcome is a branch, not a failure

A task completed with a rejecting or returning outcome SHALL by default
continue the run so the author can route on it. It SHALL NOT fail the run,
and SHALL NOT be recorded as an error.

The node SHALL offer an opt-in setting that turns a rejection into a
deliberate stop for the flows where a no really is a fault. When that
setting is off — the default — the run's status after a rejection SHALL be
indistinguishable from the run's status after an approval.

A task that reached a terminal state WITHOUT a completion — terminated,
expired or cancelled — SHALL be distinguishable downstream from one that was
completed with a rejecting outcome. Both are terminal; only one of them is a
person's decision.

#### Scenario: A rejection carries on by default

- **GIVEN** a user-task node with the fail-on-reject setting off
- **WHEN** its task is completed with a rejecting outcome
- **THEN** the run MUST continue past the node
- **AND** the run MUST NOT be marked failed
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/UserTaskNodeTest.php::testARejectionCarriesOnByDefault (phpunit)

#### Scenario: A flow that opts in stops on a rejection

- **GIVEN** a user-task node with the fail-on-reject setting on
- **WHEN** its task is completed with a rejecting outcome
- **THEN** the run MUST end with a reason naming the rejection
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/UserTaskNodeTest.php::testAFlowThatOptsInStopsOnARejection (phpunit)

#### Scenario: A terminated task is not a rejection

- **GIVEN** a task terminated by expiry rather than completed
- **WHEN** the run continues past the node
- **THEN** the item payload MUST distinguish it from a rejecting completion
- @e2e exclude item payload shape, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testATerminatedTaskIsDistinguishableFromARejection

### Requirement: A withdrawn task fails the step when the step opts in

A task that reaches a terminal state without being completed (terminated,
disabled) was withdrawn: nobody answered. By default the node SHALL continue
with the outcome bag saying so (`decided: false`), so the flow routes on it.

A step configured with `failOnWithdraw: true` SHALL instead fail with an
error naming the task and its state. A case flow uses it so a case never
moves past a question nobody answered. `failOnWithdraw` SHALL NOT change what
a completed task does, and SHALL be off by default.

#### Scenario: A cancelled task fails an opted-in step

- **GIVEN** a run suspended on a user-task node with `failOnWithdraw: true`
- **WHEN** its task is cancelled and the run re-enters the step
- **THEN** the step MUST fail with an error naming the task as withdrawn
- @e2e exclude engine-internal step failure, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAFlowThatOptsInStopsOnAWithdrawnTask

#### Scenario: A cancelled task continues a step that did not opt in

- **GIVEN** a run suspended on a user-task node without `failOnWithdraw`
- **WHEN** its task is cancelled and the run re-enters the step
- **THEN** the run MUST continue with `decided: false` in the outcome bag
- @e2e exclude engine-internal continuation (terminated task without failOnWithdraw continues with decided false); asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testATerminatedTaskIsDistinguishableFromARejection

### Requirement: Several user-task nodes in one flow keep independent state

A flow containing more than one `openregister.user-task` node SHALL keep
each node's task reference, question and progress in that node's own resume
slot.

One node's task SHALL NOT be readable or overwritable by another node, and
completing one node's task SHALL NOT continue a different node. A flow with
two sequential approvals SHALL require two completions.

The record of WHEN each task was created SHALL be written once and SHALL NOT
be restamped by a heartbeat wake. A creation time that resets every
heartbeat would report every long-waiting task as minutes old — which is
exactly the reading that stops anyone chasing it.

#### Scenario: Two approvals require two answers

- **GIVEN** a flow with two sequential user-task nodes
- **WHEN** the first node's task is completed
- **THEN** the run MUST suspend again on the second node
- **AND** a second, distinct task MUST exist
- @e2e a two-approval flow requires both approvals

#### Scenario: A heartbeat does not restamp the asked-at time

- **GIVEN** a user-task node suspended for several heartbeat intervals
- **WHEN** the node's recorded creation time is read
- **THEN** it MUST equal the time the task was created
- @e2e exclude covered by a clock-controlled unit test

### Requirement: The advance budget says how far a completion may push the run

The node SHALL accept an `advance` budget with exactly three shapes:

- `0` — the DEFAULT. The completion parks the run as due and returns; the
  worker advances it on its next pass.
- a positive integer `N` — the completing request continues the run for at
  most N transitions, then leaves the remainder to the worker.
- the string `"all"` — the completing request continues until the run
  suspends again, reaches another user task, or ends.

Unlimited SHALL be spelled `"all"`. The system SHALL NOT accept `null`,
an empty string, or an absent value as a synonym for unlimited, and SHALL
reject `null` at config validation naming the value. A missing budget SHALL
mean `0`.

Every budget SHALL remain bounded by the engine's existing transition
ceiling and by the pre-hop oversight check. An in-request continuation SHALL
be subject to the SAME oversight veto as a worker-driven one, and an
oversight check that cannot complete SHALL refuse the hop rather than be
skipped because the caller was in a hurry.

An error raised while continuing in-request SHALL NOT lose the completion:
the task SHALL remain completed and the run SHALL remain advanceable by the
worker. The completing caller SHALL be told that the task was accepted even
when the continuation did not finish.

#### Scenario: The default parks for the worker

- **GIVEN** a user-task node with no `advance` configured
- **WHEN** its task is completed
- **THEN** the completing request MUST return with the run still suspended
  and due
- **AND** the run MUST advance on the next worker pass
- @e2e exclude covered by unit tests over the completion listener

#### Scenario: A budget of "all" runs to the next stopping point

- **GIVEN** a user-task node with `advance` set to `"all"`, followed by two
  ordinary steps and an end node
- **WHEN** its task is completed
- **THEN** the completing request MUST return the run already ended
- @e2e completing a task with an "all" budget finishes the run in one request

#### Scenario: null is refused, not read as unlimited

- **GIVEN** a flow saved with `advance` set to `null` on a user-task node
- **WHEN** the node's configuration is validated
- **THEN** validation MUST fail with an error naming the value and stating
- @e2e exclude configuration validation with no screen of its own; asserted by phpunit:Service\Flow\FlowAdvanceBudgetTest::testNullIsRefusedAsNullNotReadAsUnlimited (message names the null value and that unlimited is spelled "all")
  that unlimited is spelled `"all"`

#### Scenario: An oversight veto still applies in-request

- **GIVEN** a user-task node with `advance` set to `"all"` and an oversight
  check that vetoes the next hop
- **WHEN** its task is completed
- **THEN** the run MUST stop with the veto's reason and the check's id
- **AND** the hop MUST NOT be taken

#### Scenario: A failed continuation does not lose the answer

- **GIVEN** a user-task node with a positive `advance` budget and a
  downstream step that throws
- **WHEN** its task is completed
- **THEN** the task MUST remain completed
- **AND** the completing caller MUST be told the task was accepted
- @e2e exclude the failing downstream step is an engine fault, not a screen; covered by FlowTaskBridgeTest::testAFailedContinuationLeavesTheRunDueAndDoesNotThrow (phpunit)

### Requirement: A task whose run or branch has died is terminated, not orphaned

When a run reaches a terminal status, every non-terminal task created by any
user-task node in that run SHALL be terminated with a reason naming the run
and its terminal status.

When a branch decision makes a user-task node unreachable — a competing
branch settled the choice, or the stage the node belonged to closed — that
node's non-terminal task SHALL be terminated with a reason naming the
branch.

A terminated task SHALL disappear from every inbox as actionable work, and
SHALL NOT be deleted: its audit trail records who or what terminated it.

Propagation SHALL be idempotent. Run terminality can be observed more than
once — by the completing request and by the worker's reaper — and a second
observation SHALL be a no-op rather than a second termination entry.

Propagation SHALL NEVER reach a task that carries no run uuid.

#### Scenario: Stopping a run empties its inboxes

- **GIVEN** a run suspended on two user-task nodes with two open tasks
  assigned to two people
- **WHEN** the run is stopped
- **THEN** both tasks MUST be terminated with a reason naming the run
- **AND** neither MUST appear as actionable in its assignee's inbox
- @e2e exclude {no screen stops a run, and the task termination happens in the run-terminal listener; PHPUnit UserTaskCancellationPropagationTest::testStoppingARunTerminatesItsTasksOnceAcrossTwoObservations}

#### Scenario: A losing parallel branch takes its task with it

- **GIVEN** a flow with two parallel branches, each with a user-task node,
  where settling either branch makes the other moot
- **WHEN** the first branch's task is completed
- **THEN** the second branch's task MUST be terminated with a reason naming
  the branch
- @e2e exclude covered by tests/Unit/Service/Flow/FlowTaskMootnessTest.php::testALosingBranchTakesItsTaskWithIt (phpunit)

#### Scenario: Observing terminality twice terminates once

- **GIVEN** a stopped run whose task was already terminated by propagation
- **WHEN** the worker observes the run's terminality again
- **THEN** no second termination MUST be recorded
- @e2e exclude worker-internal, no screen of its own; asserted by phpunit:Service\Flow\UserTaskCancellationPropagationTest::testStoppingARunTerminatesItsTasksOnceAcrossTwoObservations

### Requirement: The node describes its own form, served from the node catalog

The step type `openregister.user-task` SHALL describe itself to the node
catalog, and the editor SHALL draw its configuration from that description
rather than from anything the editor knows about this node.

The node's display name SHALL be **"Ask a person or group"**. The node has
accepted group performers since it existed and its name said only "person",
which is why authors reached for a free-text box and typed a role name into
a field they believed took one user.

Every field that names a performer — `assignee`, `candidateUsers`,
`candidateGroups`, `candidateRole` and `routingFallback` — SHALL be declared
with the field type `principal`, not `text`.

`candidateUsers`, `candidateGroups` and `candidateRole` SHALL be superseded
by a single `candidates` field of type `principal` accepting several
references. The three separate fields exist only because a text box cannot
express a type; a typed reference can, and three fields that differ only in
the kind of thing typed into them is the API asking the author to do the
type system's job. The three SHALL keep working as input, read as candidates
of type `user`, `group` and `role` respectively.

`performerType` SHALL be removed from the config form. It duplicated, as a
free-typed word, the type that each reference now carries.

The node SHALL continue to serve its full field list from the catalog, and
the editor SHALL continue to need no change to draw a field the node adds.

#### Scenario: The catalog serves the node with typed performer fields

- **WHEN** the node catalog is read
- **THEN** the entry for `openregister.user-task` MUST be named "Ask a person
  or group"
- **AND** its `assignee` and `candidates` fields MUST declare the type
  `principal`
- **AND** no performer field MUST declare the type `text`
- @e2e exclude the catalog entry is an API shape with no screen of its own; asserted by phpunit:Service\Flow\UserTaskAgentPerformerTest::testTheStepNamesItselfInThePalette (the name "Ask a person or group") and phpunit:Service\Flow\Nodes\UserTaskConfigFormTest::testNoPerformerFieldIsPlainText (`assignee` and `candidates` are `principal` fields and no performer field is `text`)

#### Scenario: The three old candidate fields still configure a step

- **GIVEN** a step saved before this change with `candidateGroups: "juristen"`
- **WHEN** the step is loaded
- **THEN** its candidates MUST include `{type: 'group', id: 'juristen'}`
- @e2e exclude config reading, no screen of its own; asserted by phpunit:Service\Flow\UserTaskTypedPerformersTest::testTheLegacyCandidateFieldsAreReadAsTheirOwnTypes

#### Scenario: The catalog serves the node's form

- **GIVEN** an authenticated caller requesting the flow node catalog
- **WHEN** the response is read
- **THEN** it MUST contain an entry for `openregister.user-task` carrying a
  non-empty form description
- @e2e the node catalog offers the user-task node with its form

#### Scenario: A task with no possible performer is refused at save time

- **GIVEN** a user-task node configured with no candidate user, group or role
  and no routing fallback
- **WHEN** its configuration is validated
- **THEN** validation MUST fail with an error saying no performer can be
  resolved
- @e2e exclude save-time validation message, asserted at the node; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAConfigWithNoPossiblePerformerIsRefused

### Requirement: The signal node keeps machine-to-machine work

`openregister.await-signal` SHALL remain available and SHALL be unchanged by
this capability. Its heartbeat, its nudge-is-not-an-answer rule and its
opt-in fail-on-reject SHALL keep working exactly as before.

The division SHALL be stated in both nodes' palette descriptions so an
author picks correctly without reading the source: a signal is for a system
that will call back; a user task is for a performer who has to be found,
told, and allowed to say no.

A flow MAY contain both. A signal delivered to a run suspended on a
user-task node SHALL NOT continue that node, and completing a task SHALL NOT
continue an awaiting signal node.

#### Scenario: An existing signal flow is unaffected

- **GIVEN** a flow using `openregister.await-signal` that worked before this
  capability
- **WHEN** it is run and signalled
- **THEN** it MUST behave identically to before
- @e2e exclude a machine-to-machine wait with no screen of its own; asserted by phpunit:Service\Flow\Nodes\AwaitSignalNodeTest::testItSuspendsWhenNothingHasAnswered, testAnAnswerPassesTheItemsThroughCarryingTheDecision, testAResumeWithoutADecisionKeepsWaiting and testFailOnRejectStopsTheRunWithTheReason, which hold the signal node's suspension, answer, nudge and fail-on-reject behaviour

#### Scenario: The two wait mechanisms do not answer each other

- **GIVEN** a flow containing both an awaiting signal node and a user-task
  node
- **WHEN** the run is suspended on the user-task node and a signal is
  delivered
- **THEN** the user task MUST remain non-terminal and the run MUST remain
  suspended
- @e2e exclude engine wait behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testASignalForTheSignalNodeLeavesTheTaskOpenAndTheRunSuspended (the node suspends again, the task keeps its state and no outcome, nothing is created or recorded) and Service\Flow\RegistryStepDispatcherResumeTest::testAnotherNodesHeldSlotDoesNotDeliverTheSignalHere

### Requirement: A step may attach its task to a declared subject

A user-task step SHALL accept an `attachTo` naming a subject role of its run.
When it is given, the created task SHALL be anchored to that entry through the
task's existing object fields.

Naming a role the run does not hold SHALL fail the step, per the subject
capability. It SHALL NOT create an unattached task: a task attached to nothing
is exactly the task an author believed was attached to the case.

A step naming no `attachTo` SHALL create the task with no object anchor, as it
does today.

The anchor SHALL use the task row's existing object fields rather than a new
one, so the subject-anchored inbox read, the case sidebar and the portal
visibility rule all keep working with no change.

#### Scenario: A go is recorded against the case, the run and the person

- **GIVEN** a run holding a case under the role `case`
- **AND** a user-task step with `attachTo: case`
- **WHEN** the step creates its task
- **THEN** the task MUST carry the run uuid, the node id, and the case's
  register, schema and uuid
- **AND** the task MUST appear in the case's subject-anchored task list
- @e2e exclude {attachTo resolving a run subject role into the task anchor is engine internals that need a run holding a case role; PHPUnit UserTaskAttachToTest::testAttachingPutsTheTaskOnTheDeclaredSubject}

#### Scenario: Attaching to a role the run never recorded fails the step

- **GIVEN** a run holding no `case` entry
- **AND** a step with `attachTo: case`
- **WHEN** the run reaches it
- **THEN** the step MUST fail naming the role
- **AND** no task MUST be created
- @e2e exclude {a user-task step failing on a role the run never recorded is engine internals of a background run, and the missing task has nothing to show; PHPUnit UserTaskAttachToTest::testAnUnheldRoleFailsTheStepAndCreatesNoTask and ::testARunHoldingNothingRefusesToo}

### Requirement: An agent is a performer of this node, asked with a prompt

The node SHALL accept a performer reference of type `agent`, and a step whose
performer is an agent SHALL declare a `prompt` instead of a form.

An agent step SHALL produce a task row exactly as a human step does: the same
provenance, the same audit, the same lifecycle verbs, the same outcome bag.
The consequence that matters is that an agent's answer is reviewable and
re-assignable — a task an agent has not yet answered can be handed to a
person, and a person can see what was asked.

The engine SHALL NOT invoke an agent runtime. It SHALL dispatch the request
as an event, and a consuming app performs the turn and completes the task
through the ordinary verbs. This is the same boundary the node already keeps
with every other performer, and the one gate-27 and ADR-022 require.

The separate step type for running an agent turn SHALL remain, unchanged. A
turn that is not a question to be answered is not a task, and forcing it
through an inbox would put a row in front of a person for something nobody
was ever asked.

#### Scenario: An agent answers through the same verbs a person uses

- **GIVEN** a step whose performer is `{type: 'agent', id: <uuid>}` with a
  prompt
- **WHEN** the run reaches it
- **THEN** a task MUST exist carrying the run and node provenance
- **AND** the run MUST suspend until that task is terminal
- **AND** the outcome MUST reach the following steps in the ordinary outcome
  bag
- @e2e exclude an agent performer with no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAnAgentAnswersThroughTheTaskAndItsOutcomeReachesTheNextSteps (one task created with run-1 and node ask, the run suspends while the task is open, the agent's outcome lands in json.task) and Service\Flow\UserTaskAgentPerformerTest::testTheEventCarriesTheTaskTheAgentMustComplete

#### Scenario: An unanswered agent task can be given to a person

- **GIVEN** an open task whose performer is an agent
- **WHEN** it is reassigned to `{type: 'user', id: 'alice'}`
- **THEN** alice MUST be able to answer it
- **AND** the reassignment MUST be recorded on the task's audit
- @e2e exclude covered by tests/Unit/Service/Flow/FlowRunAssigneeTypedTest.php::testAnAgentTaskReassignedToAPersonIsAnswerableByThatPerson and tests/Unit/Service/Task/TaskServiceVerbGoldenTest.php::testReassignActivatesAndClearsTheDelegation (phpunit)

### Requirement: A step that names nobody is refused before it can run

`validateConfig` SHALL refuse a performer reference whose type has no
registered resolver, naming the type and the field.

The node SHALL continue to refuse a step that names no performer at all. The
existing reason is unchanged and still correct: a task nobody is assigned can
be completed by anyone.

The node SHALL NOT resolve references during validation. Whether a group has
members is a fact about the instance at run time, not about the document
being saved, and refusing a save because a committee is temporarily empty
would make a flow unauthorable for a reason that has nothing to do with it.

#### Scenario: Validation refuses an unknown type but not an empty group

- **GIVEN** an instance with no resolver for `gremium`
- **WHEN** a step naming `{type: 'gremium', id: 'raad'}` is saved
- **THEN** the save MUST be refused
- **AND** a step naming an existing but empty group MUST save without
  complaint
- @e2e exclude save-time validation, asserted at the performer reader; asserted by phpunit:Service\Flow\UserTaskTypedPerformersTest::testAnUnknownTypeIsRefusedAtSaveNamingTypeAndId and Service\Flow\UserTaskTypedPerformersTest::testAKnownTypeThatResolvesToNobodyStillSaves
