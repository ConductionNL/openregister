---
status: in-progress
---

# flow-engine Specification

**OpenSpec changes**
- `or-delegated-identity` (active) — a run records the identity it EXECUTES AS (`runAs`) separately from what CAUSED it (`triggeredBy`); a run's identity comes from its trigger node rather than from the flow definition, so a schedule trigger must declare a resolvable user or fail to save; and identity is re-resolved at every fire and resume rather than snapshotted (ADR-099).

- `or-delegation-grants` (active) — turns a DECLARED acting identity into an AUTHORIZED one: a delegation grant record with a consent lifecycle, refusal at save and at every fire when the author holds no grant for the user they named, and an `awaiting_consent` run state deduped on (principal, actingAs, scope) (ADR-099).

- `flow-object-attribution` (active) — the dispatcher establishes an ambient run context before every step and clears it unconditionally afterwards, including when the step throws or suspends, so every write caused by a step is attributed to that run and node; a sub-flow restores its parent's frame rather than clearing it; and a run can report the objects it touched alongside its step history.

## Purpose
Defines how OpenRegister reads a flow document and turns it into a run: what carries behaviour (the node), what carries sequence (the edge), when converging paths merge versus synchronise, how a path is allowed to end, and what a flow records about its own runnability and its last run. This is the fleet's single flow engine (ADR-065) — openconnector and hermiq contribute node types to it and do not implement their own.

## Requirements

### Requirement: A NODE carries the behaviour and an EDGE carries only sequence @e2e exclude engine-internal document lowering — covered by FlowDefinitionBuilder unit tests

A flow document consists of `nodes[]` and `edges[]`. Each node MUST carry the `type` and `config` of the step it performs; each edge MUST carry only `from`, `to` and optional display text. `FlowDefinitionBuilder::build()` MUST lower each node to one transition carrying that node's `type`/`config`, and `FlowTokenRouter::stepFor()` MUST resolve a transition name to its NODE rather than to an entry in `edges[]`. `RegistryStepDispatcher` MUST read `type` and `config` off the node it is given.

#### Scenario: A step is read from the node, not the edge
- **GIVEN** a node `find-work` with `type: openregister.object-read` and an edge leaving it that carries no `type`
- **WHEN** the run reaches the transition named `find-work`
- **THEN** the dispatcher MUST execute `openregister.object-read` with that node's `config`
- **AND** the edge MUST contribute only the target place
- @e2e exclude engine-internal behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowEngineTest::testAStepIsReadFromTheNodeAndTheEdgeOnlyNamesTheTarget

### Requirement: A pre-inversion document MUST be refused, never reinterpreted @e2e exclude engine-internal refusal — covered by FlowDefinitionBuilder unit tests

A document is pre-inversion if and only if any EDGE carries a non-empty `type`. `FlowDefinitionBuilder` MUST refuse such a document with a message naming the offending edge and the migration to run. It MUST NOT attempt to read the step off the edge, and MUST NOT repair the document in place.

#### Scenario: A half-migrated flow is refused rather than partly run
- **GIVEN** a document in which one edge still carries `type: openregister.set-fields`
- **WHEN** the engine is asked to build it
- **THEN** it MUST throw, naming that edge
- **AND** it MUST NOT run the remaining nodes, because a flow that runs while skipping the step nobody claimed would report success having not done the work
- @e2e exclude covered by tests/Unit/Service/Flow/FlowDefinitionBuilderTest.php::testAnEdgeCarryingAStepIsRefusedAsPreInversionRatherThanReinterpreted (phpunit)

### Requirement: Converging edges MERGE by default; synchronising requires `join: true` @e2e exclude engine-internal lowering semantics — covered by FlowMergeTest

Where several edges converge on a node, the lowering MUST give that node ONE shared input place, so the node fires when ANY predecessor delivers a token (an OR-merge). A node that MUST wait for every predecessor MUST declare `join: true`, which lowers to one input place per incoming edge, all required (an AND-join).

#### Scenario: Three mutually exclusive paths converge and fire once
- **GIVEN** a routing node whose three branches all lead to `done`, and `done` does not declare `join`
- **WHEN** exactly one branch is taken and its token reaches `done`
- **THEN** `done` MUST fire on that single token
- **AND** the run MUST NOT wait for the two branches that were never taken
- @e2e exclude engine-internal graph and status logic with no screen of its own; asserted by phpunit:Service\Flow\FlowDefinitionBuilderTest::testConvergingEdgesAreAMergeSoTheNodeFiresAfterOnePredecessor

#### Scenario: A declared join waits for all of its predecessors
- **GIVEN** a node declaring `join: true` with two incoming edges
- **WHEN** a token arrives on one edge only
- **THEN** the node MUST NOT fire
- **AND** it MUST fire once a token has arrived on both
- @e2e exclude engine-internal graph and status logic with no screen of its own; asserted by phpunit:Service\Flow\FlowDefinitionBuilderTest::testADeclaredJoinWaitsForEveryIncomingEdge

### Requirement: A path MUST end deliberately, and a dead end MUST be reported @e2e exclude engine-internal connectivity check — covered by FlowDeadEndTest

A node with no outgoing edge is a dead end unless it ends the path deliberately. It ends deliberately if EITHER its type is registered as an end (the type implements `IFlowEndNode`, resolved through `FlowNodeRegistry::isEnd()`) OR the node itself declares `exit: true`. The two MUST be OR-ed, never AND-ed, so a migrated flow whose sink carries an ordinary action type is not refused, and a contributed end type needs no OpenRegister change.

`FlowNodePreflight` MUST report every dead end as a WARNING carrying `reason: node-dead-end` and naming the node. It MUST NOT report a node whose `type` is empty — that node is already refused by name in `FlowDefinitionBuilder`, and two findings on one node for one defect is how a warning list becomes noise.

#### Scenario: A forgotten sink is named
- **GIVEN** a document whose node `forgotten` carries an ordinary step type, has no outgoing edge and no `exit` flag
- **WHEN** the document is inspected
- **THEN** the report MUST contain a `node-dead-end` warning naming `forgotten`
- **AND** `blocking` MUST remain empty, because a dead end never blocks a save
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowDeadEndTest::testSinkNodeIsReported

#### Scenario: A wired graph reports nothing
- **GIVEN** the same document with `forgotten` connected onward to an end node
- **WHEN** the document is inspected
- **THEN** it MUST produce no `node-dead-end` warning
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowDeadEndTest::testWiredGraphIsSilent

#### Scenario: `exit: true` ends a path whose type is not terminal
- **GIVEN** a single node carrying `type: openregister.set-fields` and `exit: true`, with no edges
- **WHEN** the document is inspected
- **THEN** it MUST produce no `node-dead-end` warning
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowDeadEndTest::testExitFlagIsHonouredForAnOrdinaryType

### Requirement: Creating, editing and running a flow are named rights

`flow.create`, `flow.update`, `flow.delete` and `flow.run` MUST exist in the
action matrix and MUST be enforced by `FlowController`. Before them the flow
endpoints were `@NoAdminRequired` and scoped only by organisation, so any member
could do all four and no admin could narrow it.

`flow.read` guards a flow's version history, a past version, its preview and
its BPMN export, and MUST be seeded the same way: anyone who may edit a flow
could always read it.

They MUST be seeded `@authenticated` — the explicit "any signed-in user" grant —
because that is exactly the access that already exists. The seed repair MUST add
a seeded action that an existing matrix lacks, and MUST NOT change an entry the
matrix already has, so an instance seeded before a right existed gains it on
upgrade and an admin's narrowing survives. A seed defaulting to
admin-only would lock out every non-admin flow author on upgrade: a breaking
change wearing a feature's clothes.

`@authenticated` MUST NOT become a default. An action with no entry MUST still
deny, or the matrix turns from fail-closed to fail-open on the strength of a
convenience.

Refusal MUST be a 403 response, never an escaping OCS exception: that surfaces
as a 500 from a plain `Controller`, and a right that reads as a server fault is
one nobody can act on.

#### Scenario: The shipped seed does not lock out existing authors
- **GIVEN** an instance upgrading to the release that adds these rights
- **WHEN** a non-admin member of an organisation creates a flow
- **THEN** it MUST succeed exactly as before
- @e2e exclude covered by `ActionAuthEveryoneTest`, which asserts against the
  shipped seed file itself

#### Scenario: An unlisted action still denies
- **GIVEN** an action with no entry in the matrix
- **WHEN** a non-admin invokes it
- **THEN** it MUST be refused
- @e2e exclude covered by `ActionAuthEveryoneTest`, with a positive control that
  makes absence mean open and turns the assertion red

#### Scenario: A narrowed right refuses the write itself
- **GIVEN** `flow.create` narrowed to a group the caller is not in
- **WHEN** they call the create endpoint
- **THEN** it MUST answer 403 and the flow service MUST NOT be reached
- @e2e exclude covered by `FlowControllerTest`

### Requirement: A flow MUST have a trigger and an end

Every flow MUST carry at least one TRIGGER node and at least one END node.
Without a trigger nothing can ever start it, and the flow sits fully authored
and never runs with no run record to say why. Without an end node no path
finishes deliberately, so every path stops somewhere the author did not mark
while the run is still reported completed.

Both MUST be decided by the node's TYPE, never by its position in the graph.

A flow may end in SUCCESS or in ERROR — `openregister.end` carries an `error`
flag — and both are deliberate ends. Failing is an outcome, not the absence of
one.

`exit: true` MUST NOT satisfy this. The flag is a per-instance escape that ends
one PATH for a migrated document; it is not a node saying the flow finishes
here.

Both MUST be WARNINGS rather than blocking, for the same reason a dead end is: a
flow mid-authoring is legitimately missing both, and refusing the save would
force the author to build in an order where the document is never incomplete.
The editor MUST surface them as an error banner.

#### Scenario: A flow with no trigger is reported
- **GIVEN** a document with a step and an end node but no trigger node
- **WHEN** it is inspected
- **THEN** a `flow-has-no-trigger` warning MUST be reported
- **AND** `blocking` MUST remain empty
- @e2e exclude engine-internal check — covered by `FlowEntryAndExitTest`

#### Scenario: Graph position is not a role
- **GIVEN** two ordinary steps wired `a → b`, so `a` has nothing pointing at it
  and `b` has no outgoing edge
- **WHEN** the document is inspected
- **THEN** BOTH `flow-has-no-trigger` and `flow-has-no-end` MUST be reported,
  because neither node's TYPE says it can start or end a run
- @e2e exclude engine-internal check — covered by `FlowEntryAndExitTest`, with a
  positive control that reads the graph shape instead and turns it red

#### Scenario: An end that fails still counts
- **GIVEN** a flow whose only end node carries `config.error: true`
- **WHEN** it is inspected
- **THEN** no `flow-has-no-end` warning MUST be reported
- @e2e exclude engine-internal check — covered by `FlowEntryAndExitTest`

### Requirement: Saving a half-wired flow MUST succeed and warn; running one MUST be refused @e2e exclude API contract — covered by Newman and by FlowDeadEndTest

`POST` and `PUT /api/flows` MUST store the flow and return the stored document with a `warnings` array alongside its own fields. Saving MUST NOT be refused for a dead end: a disconnected graph is the normal state of one being authored, and refusing it would require the author to build the graph in an order that is never disconnected.

Running MUST be refused. The guard MUST sit in `FlowRunService::queue()`, which every dispatch path passes through — manual, trigger, schedule, MCP, the workflow-engine operation and a sub-flow call — because a guard on the manual path alone would leave cron-fired flows unguarded. On refusal NO `FlowRun` MUST be created, the flow's `status` MUST become `error` and `status_message` MUST name the offending nodes. When a run IS accepted, a previous `error` status MUST be cleared back to `ok`.

The schedule sweep MUST catch the refusal PER FLOW, so one unrunnable flow does not stop later due flows from firing.

#### Scenario: A dead-ended flow is stored, then refused at run time
<!-- @e2e exclude covered by PHPUnit FlowNodePreflight golden fixtures (save carries node-dead-end), FlowRunVersionPinGoldenTest::testATestRunOfADeadEndedDraftIsRefused (refused before any run is queued, flow set to error naming the node), FlowDeadEndVerdictTest::testDeadEndsMarkTheFlowInError and FlowControllerCrudRefusalsTest::testRunningADeadEndFlowNamesTheNodes (phpunit). -->
- **GIVEN** a flow whose node `forgotten` is a dead end
- **WHEN** it is saved
- **THEN** the save MUST succeed and the response MUST carry a `node-dead-end` warning naming `forgotten`
- **WHEN** it is then run, by any dispatch path
- **THEN** no `FlowRun` MUST be created
- **AND** the flow's `status` MUST be `error` with `status_message` naming `forgotten`

#### Scenario: One unrunnable flow does not disable the schedule
- **GIVEN** two due scheduled flows, the first of which is dead-ended
- **WHEN** the sweep runs
- **THEN** the first MUST be skipped with its refusal recorded on the flow
- **AND** the second MUST still fire
- @e2e exclude a background sweep with no screen of its own; asserted by phpunit:Service\Flow\FlowScheduleRefusalsGoldenTest::testADeadEndFlowIsSkippedAndReported (the dead-ended flow is skipped and reported, the flows after it fire) and Service\Flow\FlowDeadEndVerdictTest::testDeadEndsMarkTheFlowInError (the refusal is stored on the flow as status error naming the nodes)

### Requirement: A flow MUST record its last run @e2e exclude persistence contract — covered by unit tests and Newman

`Flow` MUST carry `status`, `statusMessage`, `lastRunUuid`, `lastRunStatus`, `lastRunMessage` and `lastRunAt`, all nullable, exposed in camelCase by `jsonSerialize()`. `FlowRunService` MUST write the last-run fields when a run reaches a TERMINAL state (`completed`, `stopped`, `failed`, `dead_letter`) — not per step, and not on queue.

A null `lastRunAt` MUST mean "has never run". The migration adding these columns MUST NOT backfill them, because a value derived from run history would assert a history the column did not record.

#### Scenario: A queued run does not overwrite the last run
- **GIVEN** a flow whose last run completed yesterday
- **WHEN** a new run is queued and is still `queued`
- **THEN** `lastRunAt` MUST still be yesterday's timestamp
- @e2e exclude no screen of its own; asserted by phpunit:Service\Flow\FlowRunServiceLastRunTest::testANonTerminalRunDoesNotOverwriteTheLastRun

#### Scenario: A refused flow is distinguishable from one that never ran
- **GIVEN** a flow refused for a dead end, which therefore has no `FlowRun` at all
- **WHEN** the flow is read
- **THEN** `status` MUST be `error` with a message naming the nodes
- **AND** `lastRunAt` MUST be null, and the two MUST be distinguishable without reading run history
- @e2e exclude engine-internal graph and status logic with no screen of its own; asserted by phpunit:Service\Flow\FlowDeadEndVerdictTest::testDeadEndsMarkTheFlowInError

### Requirement: A node declares whether it triggers or ends a path

One concept, one word: a node's role is `trigger`, `step` or `end`. That
vocabulary MUST be the same in the node ids, in the engine's code, in the
palette API and in the editor's badges.

A type declares its role by implementing `IFlowTriggerNode` or `IFlowEndNode` —
marker interfaces, because the role is a property of the TYPE and there is
nothing to pass and nothing to answer. Neither is a `step`. `FlowNodeRegistry`
resolves both and MUST ship the resulting `role` on every palette entry.

A node's role MUST come from its TYPE and never from its position in the graph.
"Nothing points at this node" and "this node has no outgoing edge" are facts
about one drawing, and reading them as roles calls an unconnected step a
trigger.

No consumer may INFER the role from the node's id. A convention like
`id.includes('.trigger-')` mis-labels every node another app contributes under
a name that does not fit the pattern — which is the hardcoded list
`FlowNodeRegistry::isEnd()` exists to avoid, reintroduced one layer up. The
engine knows; it says so.

The word "terminal" is deliberately NOT used for a node. It remains the word for
a RUN that has reached a final status (`FlowRun::isTerminal()`,
`SyncRecordStatus::isTerminal()`), and one word cannot carry both questions.

#### Scenario: A contributed node's role comes from what it declares
- **GIVEN** a node from another app whose id matches no naming convention, which
  implements `IFlowStartNode`
- **WHEN** the palette is built
- **THEN** its entry MUST report `role: "trigger"`
- @e2e exclude engine-internal registry behaviour — covered by
  `FlowNodeRegistryTest`, with a positive control that reverts to inferring the
  role from the id and turns the assertion red

#### Scenario: Every palette entry carries a role
- **GIVEN** any registered node type
- **WHEN** the palette is built
- **THEN** `role` MUST be present and MUST be one of `trigger`, `step`, `end`
- **AND** a type that declares neither marker MUST be `step`
- @e2e exclude engine-internal registry behaviour — covered by `FlowNodeRegistryTest`

#### Scenario: An unregistered type is a step, not a guess
- **GIVEN** a type no app has registered
- **WHEN** its role is asked for
- **THEN** it MUST be `step`, because its own preflight finding already reports
  that it is unknown
- @e2e exclude engine-internal registry behaviour — covered by `FlowNodeRegistryTest`

### Requirement: A TRIGGER is a node, and a flow may carry several

What starts a flow is a node on the graph, not a property of the flow row. The
engine MUST offer three trigger node types — `openregister.trigger-object`,
`openregister.trigger-schedule`, `openregister.trigger-manual` — registered
through the same `RegisterFlowNodesEvent` as every other node, so the palette
offers them and the preflight checks their config.

A trigger is an ENTRY POINT, not work. `execute()` MUST pass its items through
unchanged: by the time a run exists the trigger has already fired. It MUST NOT
re-check its own subject — the resolver decided this flow wanted this event
before the run was queued, and a second copy of that rule is one that can
drift, dropping legitimate runs or admitting rejected ones.

A flow MAY carry several trigger nodes, and each is an independent entry point.
This is the capability the flow row could not express: `trigger`,
`triggerRegister`, `triggerSchema` and `cron` are four columns holding exactly
one trigger between them, so "on a schedule AND when an object changes" had no
representation and was worked around by duplicating the flow.

#### Scenario: An object trigger names exactly one event, register and schema
- **GIVEN** a node of type `openregister.trigger-object`
- **WHEN** its config is validated
- **THEN** `event`, `register` and `schema` MUST each be present and non-empty
- **AND** `event` MUST be one of `object.created`, `object.updated`, `object.deleted`
- @e2e exclude engine-internal config validation — covered by the node's unit tests

#### Scenario: A trigger with no subject is refused rather than defaulted
- **GIVEN** an object trigger whose `schema` is missing
- **WHEN** its config is validated
- **THEN** it MUST throw, naming the missing key
- **AND** it MUST NOT default: a trigger with no subject either matches nothing
  and never fires, or matches everything and fires on every object — and both
  are silent
- @e2e exclude engine-internal config validation — covered by the node's unit tests

#### Scenario: Two schemas require two triggers, not one wider trigger
- **GIVEN** a flow that must react to objects of two different schemas
- **WHEN** it is authored
- **THEN** it MUST carry one trigger node per schema
- **AND** differing JSON shapes MUST be normalised by a mapping node downstream,
  because a single trigger admitting both would hand the next node two shapes
  under one name and it would read the fields the two happen to share
- @e2e exclude an authoring constraint with no engine-side assertion — covered by
  the canvas tests

#### Scenario: A schedule trigger carries a five-field cron expression
- **GIVEN** a node of type `openregister.trigger-schedule`
- **WHEN** its config is validated
- **THEN** `cron` MUST be present and MUST have five space-separated fields
- **AND** the semantics are NOT checked — whether an expression ever matches a
  real minute is the scheduler's question, not the node's
- @e2e exclude engine-internal config validation — covered by the node's unit tests

#### Scenario: A manual trigger says out loud that a person starts the flow
- **GIVEN** a node of type `openregister.trigger-manual`
- **WHEN** its config is validated
- **THEN** it MUST accept no configuration keys at all
- **AND** it MUST remain distinguishable from a flow with NO trigger node, which
  is an unfinished flow rather than a deliberate on-demand one
- @e2e exclude engine-internal config validation — covered by the node's unit tests

### Requirement: The cutover from trigger COLUMNS to trigger NODES MUST be proven per flow

The four columns remain AUTHORITATIVE for matching until every flow's node set
is shown to fire on the same events. `FlowTriggerDerivation` is the single place
that maps between the two, and `compare()` answers the question per flow —
never in aggregate, because "most flows agree" is not a basis for changing which
flows run.

A divergence MUST be reported in the direction it breaks: a column trigger with
no node means the flow WOULD STOP firing; a node trigger with no column means
the flow does NOT fire today and the cutover would START it. Both are behaviour
changes an operator has to be told about, and a single "not equivalent" hides
which one happened.

**Measured on the development instance, 2026-08-10.** All 16 flows carry ZERO
trigger nodes — every flow is authored purely on the columns. Switching the
resolver to nodes ALONE would therefore have stopped all 16, and 4 of the 5
object-triggered flows cannot be represented as nodes at all: they are scoped to
any register and any schema, which `openregister.trigger-object` deliberately
refuses to express.

**The cutover ships as nodes-first WITH a column fallback.** A flow that has any
row in the derived index is matched by its NODES alone; a flow with no rows keeps
matching through its columns. This is what makes the change safe to ship without
re-authoring anything: the backfill converted 0 flows on the development instance
and the resolver's output was byte-identical before and after.

The fallback is the DEPRECATION SURFACE, not a permanent second path. Of the 16,
12 convert by simply being re-authored with a trigger node (8 `manual`,
3 `schedule`, 1 scoped `object.created`); only the 4 unscoped object triggers are
genuinely blocked, and each needs one trigger node per register/schema pair.
Widening the node to accept a wildcard would contradict the scenario above.

#### Scenario: An unconverted flow keeps firing through its columns

- **GIVEN** a flow with no rows in the derived trigger index
- **WHEN** an object event fires that its trigger columns match
- **THEN** the flow MUST still be started
- **AND** this MUST hold when the index is UNREADABLE — during the upgrade that
  creates it, every flow falls back, because answering "no flow was interested"
  there would silence the whole engine and look exactly like a quiet afternoon
- @e2e exclude engine-internal resolution — covered by `FlowLocatorTriggerCutoverTest`

#### Scenario: A converted flow does NOT fire from its stale columns

- **GIVEN** a flow that HAS rows in the index, whose trigger column still names
  an event its nodes no longer declare
- **WHEN** that event fires
- **THEN** the flow MUST NOT be started
- **AND** the reason is that deleting a trigger node has to actually unsubscribe
  the flow — consulting the columns for a converted flow would let a removed node
  keep firing through a column nobody edits
- @e2e exclude engine-internal resolution — covered by `FlowLocatorTriggerCutoverTest`

#### Scenario: A flow matched by both sources is started once

- **GIVEN** a flow matched by both its index rows and its trigger columns
- **WHEN** the event fires
- **THEN** it MUST be started exactly once
- @e2e exclude engine-internal resolution — covered by `FlowLocatorTriggerCutoverTest`

#### Scenario: The backfill distinguishes "not yet re-authored" from "cannot be expressed"

- **GIVEN** flows whose columns name `manual`, `schedule` and an unscoped
  `object.updated`
- **WHEN** the backfill reports what it could not convert
- **THEN** the manual and schedule flows MUST be reported as merely awaiting
  re-authoring, and only the unscoped OBJECT trigger as blocked
- **AND** the reason is that `register` and `schema` are meaningless for a manual
  or schedule trigger, so reporting them as "unscoped" would name 15 flows as
  blocked when 11 of them convert by adding one node
- @e2e exclude engine-internal reporting — covered by the backfill's own output

#### Scenario: An unscoped column trigger is never reported as reproducible by a node

- **GIVEN** a flow whose `triggerRegister` and `triggerSchema` are empty (any/any)
- **WHEN** it is compared against a node naming the same event
- **THEN** the verdict MUST be NOT equivalent, naming the unscoped trigger
- **AND** the reason is that the two do not match the same set of events: the
  column form fires on registers the node form does not
- @e2e exclude an engine-internal comparison — covered by `FlowTriggerDerivationTest`

#### Scenario: A half-authored trigger node subscribes to nothing, never to everything

- **GIVEN** an object trigger node missing its `register`
- **WHEN** the flow's trigger set is derived
- **THEN** that node MUST contribute NO trigger
- **AND** it MUST NOT be widened to "any register", which would subscribe the
  flow to every object event in the instance
- @e2e exclude an engine-internal derivation — covered by `FlowTriggerDerivationTest`

#### Scenario: The same trigger authored twice is one subscription

- **GIVEN** a flow carrying two identical object trigger nodes
- **WHEN** its trigger set is derived
- **THEN** exactly one trigger MUST result, so one event starts one run
- @e2e exclude an engine-internal derivation — covered by `FlowTriggerDerivationTest`

### Requirement: Trigger matching MUST NOT scale with the number of flows

An object event fires inside the dispatch of a user action — a save, an
upload, a delete. Whatever the engine does to decide which flows want that
event is therefore paid by the person who performed the action, on every
action, forever.

Resolving flows for an event MUST NOT open flow documents. It MUST match on an
indexed projection of the trigger nodes — the exact `(event, register, schema)`
triple each object trigger declares — so the cost is one indexed lookup
regardless of how many flows exist or how many nodes each contains.

The single-subject rule on `openregister.trigger-object` is what makes this an
exact-match lookup rather than a set intersection. That is a consequence of the
rule and not its justification: the reason for one subject per trigger is that
objects of different schemas carry different JSON.

A flow whose triggers cannot be projected MUST be reported, not silently
skipped: a trigger that never matches is indistinguishable from a flow with
nothing to do.

**Measured 2026-08-10, on the column-based path that is still authoritative.**
`FlowMapper::findByTrigger()` is an INDEX SCAN on `or_flow_trigger_idx
(enabled, trigger)` — it does not table-scan, and it does not parse any flow's
nodes to decide a match. That half of the requirement already holds.

What it does do is `SELECT *`, so every candidate row arrives carrying its
`nodes` and `edges` JSON: row width 2418 against 51 for `id, uuid, owner`, and
the documents themselves average 3,068 bytes with a worst case of 14,232 on
this instance. The resolver needs the id, the uuid and the owner — it reads the
document for nothing.

At sixteen flows that is 0.08 ms and invisible. It is recorded because the cost
is per MATCHING flow and is paid inside the dispatch of every user's save, so
it grows with exactly the thing this requirement exists to bound. The fix is a
narrow projection in the mapper, not a cache.

#### Scenario: Firing an event does not read flow documents
- **GIVEN** an instance with many flows, each carrying several trigger nodes
- **WHEN** an object event fires
- **THEN** the resolver MUST answer from the indexed projection
- **AND** it MUST NOT load flow documents to inspect their nodes
- @e2e exclude a performance invariant measured by a query-count assertion in the
  trigger tests, not through a browser

### Requirement: The engine preserves graph annotations and never executes them

A flow document MAY carry `annotations[]` — free-placed notes an author pins to
the canvas, each with its own position and text, belonging to no node and no
edge. They are the third element of the document, alongside `nodes[]` and
`edges[]`.

The engine MUST ignore them when building a definition and MUST preserve them
across a save. `FlowDefinitionBuilder` reads `nodes` and `edges` by key and
does not enumerate the document, so ignoring is already the behaviour;
preserving is the part that needs a store that keeps them.

They MUST NOT be called `notes` at the document root. `Flow` already has a
`notes` column of type STRING — the flow's own prose — and an array under the
same name would either overwrite it or be silently coerced. A note about the
whole flow and a note pinned at a point on the canvas are different things and
must not share a name.

An annotation MUST NOT be expressible as a node. A node is lowered to a
transition and becomes something the run moves through; an annotation that
arrived as a node would be built, marked, and waited on, which is how a comment
would come to deadlock a flow.

#### Scenario: Annotations survive a round-trip through the editor
- **GIVEN** a flow carrying two annotations
- **WHEN** it is loaded, edited and saved
- **THEN** both annotations MUST come back with their text and positions intact
- @e2e exclude a persistence invariant — covered by the flow store's tests

#### Scenario: An annotation contributes nothing to the definition
- **GIVEN** a flow with one node and one annotation
- **WHEN** the definition is built
- **THEN** it MUST contain exactly the places and transitions the node implies
- **AND** the annotation MUST contribute no place, no transition and no marking
- @e2e exclude engine-internal lowering — covered by FlowDefinitionBuilder tests

### Requirement: A node type declares its own form, and its own run-log actions

A node's behaviour is contributed by an app; so is everything an operator needs
in order to configure it and to understand what it did. The engine SHALL let a
node type declare both, through optional interfaces alongside `IFlowNode`:

- **A config form.** A declarative field list — key, label, type, help, and
  where a value comes from (a literal, or a lookup the providing app resolves).
  A type that declares none keeps the raw-JSON pane, which is the honest
  fallback rather than a typed pane over guessed keys.
- **Run-log actions.** Given one log entry, the links that entry earns: for an
  openconnector call node, the contract or the source it used; for an agent
  node, the session it created. Each is a label, an href and an icon.

The engine SHALL NOT hard-code any app's fields or links. The reason is the one
the catalogue already proves: `RegisterFlowNodesEvent` exists so an app can add
a node without OpenRegister knowing about it, and a form registry that only
OpenRegister could extend would put the form of every contributed node back
into the engine.

A form declaration SHALL be data, not markup. A node that shipped a component
would tie the engine's rendering to that app's build, and a canvas rendered in
one app would be asked to mount a component from another.

Actions SHALL be derived from a log entry rather than stored on it. An href
frozen into a log at write time is a link that rots when the target moves, and
a run log is kept for months.

**Every built-in node type SHALL implement `IFlowNodeConfigForm`.** The
optional interface stays optional for CONTRIBUTED types — an app may ship a
node before its form, and the raw pane covers the gap — but the engine's own
nineteen types set the floor. A built-in node on the raw pane is not a
fallback, it is the engine declining to describe keys it defined itself.

Every declared field SHALL name a key the node actually reads — one declared
through `IFlowNodeConfigKeys` — because a field over an ignored key looks like
it works and changes nothing. A node whose configuration is deliberately empty
(`openregister.trigger-manual`) SHALL declare an EMPTY form, so the editor can
say "this node takes no configuration" instead of offering an empty JSON
object to puzzle over.

A field whose value set is a live catalogue — the event list, registers,
schemas, flows — SHALL use `optionsFrom` with a reference the engine resolves
at render time, never an inline snapshot of today's list.

#### Scenario: A node type with no form declaration still configures

- **GIVEN** a CONTRIBUTED node type that declares no config form
- **WHEN** an operator edits a node of that type
- **THEN** the raw-JSON configuration pane MUST be offered

#### Scenario: A contributed node's form comes from its own app

- **GIVEN** an app contributing a node type that declares a form
- **WHEN** the editor renders that node's configuration
- **THEN** the fields MUST come from the declaration, and the engine MUST NOT
  carry any knowledge of that app's keys

#### Scenario: A log entry offers the links its node earns

- **GIVEN** a run log entry written by an openconnector call node
- **WHEN** the entry is displayed
- **THEN** the actions that node type declares MUST be offered against it
- **AND** each action's href MUST be resolved at display time, not read from
  the stored entry

#### Scenario: Every built-in type declares a form

- **GIVEN** the palette built from the engine's own registrations
- **WHEN** each entry whose type id starts with `openregister.` is inspected
- **THEN** every one MUST carry a form declaration
- **AND** the assertion enumerates the registry, not a hand-kept list, so a
  node added later without a form turns this red rather than silently joining
  the raw-pane set
- @e2e exclude engine-internal registry sweep — covered by `FlowNodeRegistryTest`

#### Scenario: A form field maps to a key the node reads

- **GIVEN** any built-in node's form declaration
- **WHEN** its fields are compared against that node's `configKeys()`
- **THEN** every field's `key` MUST appear in `configKeys()`
- @e2e exclude engine-internal — covered by a per-node unit test

#### Scenario: An event select is fed by the live catalogue

- **GIVEN** the form for `openregister.trigger-object`
- **WHEN** its `event` field is rendered
- **THEN** the options MUST come from the event catalogue via `optionsFrom`
- **AND** an event added to `EventCatalogService` MUST appear without the
  node's declaration changing

### Requirement: A run records what each node received, returned and logged

Every node execution MUST record its input items, its output items, and its own
log lines, against the run and the node that produced them.

This is what makes a run inspectable rather than merely scored. A run that
records only a status per step answers "did it work" and nothing else; the
question actually asked of a failed run is "what did it get, and what did it do
with it".

Agent nodes MUST log to the same shape as every other node. An agent's reasoning
is longer and less structured, which is the argument for a defined shape rather
than against one: a free-form dump is the format that cannot be read next to
anything else.

An agent node MUST record the identifier of the session it created, so the run
log can offer a link to it. It MUST NOT copy the session's content into the log
— the session is the record, and a copy diverges from it.

Recording MUST be bounded. A node that returns ten thousand items MUST NOT put
ten thousand items in a log; the record MUST carry a bounded sample and the true
count, and MUST say that it is a sample. An unbounded log is one that fills a
disk and is then deleted wholesale, taking the runs that mattered with it.

#### Scenario: A failed step says what it received
- **GIVEN** a run in which one node failed
- **WHEN** its log entry is inspected
- **THEN** the input it received, the output it produced (if any) and its log
  lines MUST all be available

#### Scenario: A large item list is sampled, and says so
- **GIVEN** a node that returns more items than the record's bound
- **WHEN** its entry is written
- **THEN** the entry MUST carry a bounded sample, the true count, and a marker
  that it is a sample
- @e2e exclude {no screen: the bounded sample is a storage rule of the run-log writer; asserted by the engine's run-log tests}

#### Scenario: An agent node points at its session rather than copying it
- **GIVEN** an agent node that created a session
- **WHEN** its log entry is written
- **THEN** the entry MUST carry the session identifier
- **AND** it MUST NOT contain a copy of the session's messages
- @e2e exclude covered by the agent node's tests

### Requirement: A node that calls out per item MUST be able to do so concurrently

The engine dispatches a node once with the whole item list, and a node that
performs one outbound call per item currently loops. For N items that is N
sequential round-trips, and the wall-clock is N times one call's latency
regardless of how idle the machine is.

**Measured 2026-08-10.** `SourceCallNode::execute()` is a `foreach` over items
calling `performCall()` in turn. openconnector's own synchronisation reader —
the code a flow-based openconnector replaces — does the opposite:
`Each::ofLimit()` with an admission gate enforcing a concurrency cap
(`FETCH_CONCURRENCY_DEFAULT` 5, `FETCH_CONCURRENCY_MAX` 20) AND an in-flight
byte budget, per-item failure isolation, and saves pipelined behind the fetch
window. The difference is structural, not marginal: N serial round-trips
against ceil(N/5) waves. A flow-based reader that keeps the loop is slower than
the thing it replaces, by a factor that grows with the list.

The engine MUST therefore let a node declare that its per-item work is
concurrency-safe, and run it within a bound. The bound is not optional: an
unbounded fan-out turns one flow over a large list into a burst against an
upstream that did nothing to deserve it, which is why the reader being replaced
caps by COUNT and by BYTES — ten 5 MB attachments are trivial where ten 2 GB
exports are not.

Concurrency MUST NOT change what the run records. `pairedItem` already ties an
output back to the input that produced it, and the run log's `input`/`output`
sample MUST stay in input order — a log whose order depends on which call
returned first is not comparable between two runs of the same flow.

One item's failure MUST NOT abort the others, and MUST still reach the step's
`onError` policy. Losing per-item isolation to gain speed would trade a
correctness property the serial loop has for a performance one.

#### Scenario: A per-item caller runs within a bound, not one at a time
- **GIVEN** a node declaring its per-item work concurrency-safe, and 20 items
- **WHEN** the step runs with a cap of 5
- **THEN** at most 5 calls MUST be in flight at once
- **AND** the wall-clock MUST be closer to 4 waves than to 20 round-trips
- @e2e exclude a timing property — covered by the dispatcher's tests with a
  stubbed transport

#### Scenario: Concurrency does not reorder the record
- **GIVEN** a concurrent step whose calls return out of order
- **WHEN** the run log is written
- **THEN** the recorded items MUST be in INPUT order
- **AND** each output's `pairedItem` MUST name the input that produced it
- @e2e exclude {engine-internal: the concurrent dispatcher's record order has no screen of its own; asserted by the dispatcher's tests}

#### Scenario: One item's failure does not take the others
- **GIVEN** a concurrent step where one of five calls fails
- **WHEN** the step completes
- **THEN** the other four results MUST be present
- **AND** the failure MUST reach the step's `onError` policy exactly as it does
  from the serial loop
- @e2e exclude {engine-internal: failure isolation inside a concurrent step has no screen of its own; asserted by the dispatcher's tests}

### Requirement: A node MUST be able to resume from where it stopped

`FlowSuspension` lets a node pause a run, and the engine already preserves what
the RUN was carrying: the marking is not advanced, items and context are stored,
and `FlowToken` is rehydrated on the way back in. What a resumed node learned
about ITSELF was one boolean, `context.resuming`.

That is sufficient for `WaitNode`, whose wait is over by construction, and
insufficient for every other reason to pause. A synchronisation parked on a rate
limit must come back to its page and its shard; a step awaiting an answer must
come back knowing which question it asked. Without somewhere to record that, such
a node restarts — and a resume that restarts is a retry wearing the wrong name.

**Measured 2026-08-13.** A twelve-shard crawl whose early shards spent the whole
`code_search` budget cancelled the rest. Three consecutive runs, 65 s apart, each
returned the same 641 repositories: the starved shards were never reached because
every run began again at the first one.

The engine MUST therefore carry per-node resume state across a suspension, and it
MUST be scoped per node: a flow may hold two nodes of the same type, and one flat
bag would have them overwrite each other's position — a defect that appears only
on the second node.

A node MUST NOT be able to read or write another node's slot. `context.resuming`
answers a question about the RUN and is true for every node downstream of a
suspension; whether THIS node has somewhere to continue from is the thing worth
branching on, and MUST be answerable separately.

Resume state MUST live from a suspension to the resume that answers it, and no
longer. A node that returns normally has finished, so its slot MUST be dropped —
otherwise the next pass through that node, inside a loop or on a later scheduled
tick, is handed a finished node's cursor.

#### Scenario: A node continues from where it stopped
- **GIVEN** a node that records its page and then suspends
- **WHEN** the run resumes and the node runs again
- **THEN** the node MUST read back the page it recorded
- @e2e exclude engine-internal — covered by RegistryStepDispatcherResumeTest

#### Scenario: Two nodes do not share a position
- **GIVEN** two nodes in one flow, each recording a page under the same key
- **WHEN** both have suspended
- **THEN** each MUST read back its OWN page
- @e2e exclude engine-internal — covered by FlowResumeStateTest

#### Scenario: A finished node keeps nothing
- **GIVEN** a node that records a position and then returns normally
- **WHEN** the step completes
- **THEN** its resume slot MUST be empty
- @e2e exclude engine-internal — covered by RegistryStepDispatcherResumeTest

### Requirement: A run suspended on an external signal MUST be reachable

`FlowSuspension` has always documented a null `resumeAt` as "waits for an
external signal". Nothing could deliver one. `FlowRunMapper::findDue()`
deliberately excludes runs with no `resume_at` — correctly, since waking them on
a clock would run them before their answer arrived — `findStale()` reads only
`running`, and no endpoint existed to say the signal had come.

The consequence was worse than an unusable feature. `hasActiveRun()` counts
`suspended`, so a run waiting on a signal it could never receive also stopped its
flow from ever being scheduled again. The documented case silently retired the
flow that used it.

The engine MUST provide a way to deliver that signal, guarded by the same
ownership check as retry — resuming another user's run is the same IDOR as
re-running it. The payload MUST reach the node that suspended, and MUST be
consumed by the walk it wakes: a signal answers ONE question, and a flow with two
awaiting steps MUST NOT have the second read the answer given to the first.

A node that suspends waiting on a signal MUST ALSO carry a heartbeat `resumeAt`.
A delivery can fail, and can arrive while the run is still mid-walk and has not
suspended yet; either loses the only wake-up the run would ever get. The
heartbeat costs a no-op wake per interval and bounds the damage of a lost signal
to that interval instead of to the flow.

A signal that never arrives MUST eventually be reaped rather than left forever,
and MUST be FAILED rather than resumed: resuming would run the awaiting node as
though it had been answered, when what happened is that nobody answered.

#### Scenario: An answer wakes the run
- **GIVEN** a run suspended awaiting an answer
- **WHEN** the resume endpoint is posted a decision
- **THEN** the run MUST become due, and the awaiting node MUST receive the decision
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunServiceTest::testAnAnswerWakesTheRunAndTheAwaitingNodeReceivesTheDecision

#### Scenario: A nudge is not an answer
- **GIVEN** a run suspended awaiting an answer
- **WHEN** the resume endpoint is posted with no decision
- **THEN** the run MUST remain suspended
- @e2e exclude node-internal — covered by AwaitSignalNodeTest

#### Scenario: An answer is consumed once
- **GIVEN** a flow with two awaiting steps, the first already answered
- **WHEN** the second suspends
- **THEN** it MUST NOT read the first step's answer
- @e2e exclude engine-internal — covered by FlowRunService's persist path

#### Scenario: A signal that never comes does not retire the flow
- **GIVEN** a run suspended on a signal past the configured wait
- **WHEN** the worker passes
- **THEN** the run MUST be failed with a reason naming the missing signal
- **AND** its flow MUST become schedulable again
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunWorkerPassTrailTest::testOnePassTrail; gap: flow becoming schedulable again not asserted

### Requirement: A flow may declare the virtual-app it belongs to, and be listed by it

A flow MAY carry an `applicationSlug`, identifying the OpenBuild virtual-app
it belongs to. It is optional and defaults to absent: a flow with no
`applicationSlug` MUST remain a fully valid, ordinary flow, and existing
flows MUST NOT be backfilled with one as part of adding the field.

`applicationSlug` is independent of `app`. `app` is the owning Nextcloud app
(e.g. `hermiq`); `applicationSlug` is narrower — one Nextcloud app may host
several virtual apps, each with its own flows, and `app=hermiq` alone
cannot distinguish between them.

`GET /apps/openregister/api/flows` MUST accept an optional
`applicationSlug` query parameter. When supplied, the result MUST be
restricted to flows whose stored `applicationSlug` equals it exactly; when
omitted or empty, the endpoint MUST behave exactly as it does today —
every flow visible to the caller, regardless of `applicationSlug`. The two
filters compose: passing both `app` and `applicationSlug` MUST narrow by
both.

`applicationSlug` MUST be a client-editable field on create and update,
alongside the other descriptive string fields (e.g. `name`, `description`).
It MUST NOT be treated as a stamped/server-owned field the way `owner` and
`organisation` are: any caller permitted to create or update a flow may set
or clear it.

#### Scenario: A flow with no applicationSlug is listed and served unchanged

- **GIVEN** a flow that has never had `applicationSlug` set
- **WHEN** it is read via `GET /apps/openregister/api/flows/{id}` or listed
  via `GET /apps/openregister/api/flows` with no `applicationSlug` filter
- **THEN** it is returned exactly as before, with `applicationSlug: null`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowApplicationSlugRoundTripTest::testAFlowWithNoApplicationSlugStaysNull; gap: GET/list endpoints not exercised

#### Scenario: Filtering narrows to exactly the matching virtual-app's flows

- **GIVEN** flows with `applicationSlug` values `"hydra"`, `"other-app"`,
  and one flow with no `applicationSlug` at all
- **WHEN** `GET /apps/openregister/api/flows?applicationSlug=hydra` is called
- **THEN** only the flow(s) with `applicationSlug: "hydra"` are returned
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowMapperApplicationSlugTest::testFindAllFlowsAppliesTheApplicationSlugPredicateWhenGiven; gap: SQL predicate only, not the returned rows

#### Scenario: An absent or empty filter returns every flow, matching current behaviour

- **GIVEN** a mix of flows, some with `applicationSlug` set and some without
- **WHEN** `GET /apps/openregister/api/flows` is called with no
  `applicationSlug` parameter
- **THEN** every flow visible to the caller is returned, unaffected by
  whether it carries an `applicationSlug`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowMapperApplicationSlugTest::testFindAllFlowsAppliesNoApplicationSlugPredicateWhenAbsent; gap: SQL predicate only, not the returned rows

#### Scenario: The app and applicationSlug filters compose

- **GIVEN** flows across several Nextcloud apps, some sharing the same
  `applicationSlug`
- **WHEN** `GET /apps/openregister/api/flows?app=hermiq&applicationSlug=hydra`
  is called
- **THEN** only flows with `app: "hermiq"` AND `applicationSlug: "hydra"`
  are returned
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowMapperApplicationSlugTest::testFindAllFlowsComposesTheAppAndApplicationSlugPredicates; gap: SQL predicates only, not the returned rows

#### Scenario: A partial update that omits applicationSlug leaves it unchanged

- **GIVEN** a stored flow with `applicationSlug: "hydra"`
- **WHEN** it is updated with a payload that omits the `applicationSlug` key
- **THEN** the stored `applicationSlug` remains `"hydra"`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowApplicationSlugRoundTripTest::testAPartialUpdateDoesNotClearTheStoredApplicationSlug

#### Scenario: An explicit null clears applicationSlug

- **GIVEN** a stored flow with `applicationSlug: "hydra"`
- **WHEN** it is updated with `applicationSlug: null`
- **THEN** the stored `applicationSlug` becomes null
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowApplicationSlugRoundTripTest::testAnExplicitNullClearsTheApplicationSlug

### Requirement: A condition reads an allowlisted value source through integriq

A condition SHALL accept a `{"source": "<prefix>:<key>"}` node wherever it
takes an operand, in both the JSONLogic and the JSON AST dialect. The node
SHALL be resolved through integriq's `ExpressionValueSourceRegistry` and never
by reading the environment. When the registry refuses the reference, or
integriq is not installed, the condition SHALL NOT hold, and the log line SHALL
name the reference and SHALL NOT contain its value. A calculation (computed
value) SHALL refuse a `source` node, because its result is stored.

#### Scenario: a transition condition compares with an allowlisted variable

- **GIVEN** integriq resolves `env:INTAKE_REGION` to `north`
- **WHEN** a condition `{"eq": [{"prop": "object.region"}, {"source": "env:INTAKE_REGION"}]}` is evaluated for an object whose region is `north`
- **THEN** the condition MUST hold
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:ExpressionValueSourcesTest::testAnAstTransitionConditionReadsAnAllowlistedVariable

#### Scenario: a refused reference fails closed

- **GIVEN** integriq refuses `env:NOT_LISTED`
- **WHEN** a condition reading `{"source": "env:NOT_LISTED"}` is evaluated
- **THEN** the condition MUST NOT hold
- **AND** the log MUST name `env:NOT_LISTED` and MUST NOT contain a value
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:ExpressionValueSourcesTest::testARefusedReferenceFailsClosedAndLogsNoValue

#### Scenario: without integriq nothing resolves

- **GIVEN** integriq is not installed
- **WHEN** a condition reading `{"source": "env:INTAKE_REGION"}` is evaluated
- **THEN** the condition MUST NOT hold
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:ExpressionValueSourcesTest::testWithoutIntegriqNothingResolves

#### Scenario: a calculation cannot read a value source

- **WHEN** a calculation containing `{"source": "env:INTAKE_REGION"}` is evaluated
- **THEN** the evaluation MUST be refused with a message naming the reference
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:ExpressionValueSourcesTest::testACalculationRefusesAValueSource

### Requirement: Trigger matching speaks slugs on both sides

The `(event, register, schema)` triple is matched as SLUGS. The trigger index
SHALL store the register slug and schema slug for every derived row, whatever
identifier the trigger node's config holds — an imported declaration's slug
and a builder select's numeric id MUST produce the same row. The fired
subject's register and schema SHALL be resolved to slugs before matching, so
an object event carrying numeric ids matches a trigger declared with slugs
and vice versa.

An identifier that resolves to no register or schema SHALL pass through
unchanged rather than being dropped or blanked: an unresolvable identifier
that silently became an empty value would unsubscribe the flow, which is the
silence this rule exists to end.

The resolution SHALL live in exactly one implementation, used by the listener
and by the index writer alike — a second answer to "what does this triple look
like" would diverge on exactly the flows nobody looks at.

#### Scenario: An imported flow fires on an object event

- **GIVEN** a flow imported from `x-openregister-flows` whose trigger node
  names its register and schema by slug
- **WHEN** an object of that register and schema is created, the event
  carrying the object's numeric ids
- **THEN** the flow MUST match and a run MUST be queued
- @e2e exclude engine-internal matching seam — covered by
  `FlowTriggerIdSlugMatchTest` end to end and `FlowTriggerListenerTest` at the
  listener

#### Scenario: A trigger node holding numeric ids indexes as slugs

- **GIVEN** a flow whose published trigger node config holds a numeric
  register id and schema id
- **WHEN** its trigger rows are derived
- **THEN** the written rows MUST hold the register and schema SLUGS
- @e2e exclude engine-internal index write — covered by
  `FlowTriggerIndexSlugNormalisationTest`

#### Scenario: The registered repair rewrites pre-fix rows

- **GIVEN** an instance whose trigger index still holds rows in the id
  vocabulary, written before this rule
- **WHEN** the `BackfillFlowTriggerIndex` repair step runs on upgrade
- **THEN** every flow's rows MUST be rebuilt through the normalising writer,
  so already-imported flows start firing without being re-saved
- @e2e exclude an upgrade-time repair — covered by
  `FlowTriggerIndexSlugNormalisationTest` through the same rebuild path

#### Scenario: An unresolvable identifier is matched as-is

- **WHEN** a subject or trigger names a register that no longer resolves
- **THEN** the value MUST pass through unchanged rather than becoming empty
- @e2e exclude engine-internal resolver behaviour — covered by
  `FlowTriggerSlugsTest`

### Requirement: A run MUST carry the identity it executes as, distinct from what caused it

A run records two identity values. `triggeredBy` names what caused the run and is
provenance: it is immutable and MUST NOT be consulted to decide access. `runAs`
names the user whose rights the run's steps execute with, and is the only value
an access decision reads.

They are allowed to differ, and for a scheduled run they always do: the cause is
a schedule, the acting identity is a person.

A run MUST NOT be queued with an absent `runAs`. A dispatch path that cannot
resolve one MUST refuse to queue rather than record a run that every
attribution-requiring node will later reject one step at a time.

#### Scenario: A run records both values
- **GIVEN** any dispatch path — manual, object event, schedule, sub-flow, MCP or
  workflow engine
- **WHEN** a run is queued
- **THEN** the run carries a non-empty `runAs`
- **AND** it carries a `triggeredBy` describing what caused it
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunAttributionTest::testARunRecordsBothValuesOnEveryDispatchPath (manual, event, schedule)

#### Scenario: Access decisions read runAs, not triggeredBy
- **GIVEN** a run whose `runAs` and `triggeredBy` differ
- **WHEN** a node performs a read or a write
- **THEN** the access decision answers for `runAs`
- **AND** changing `triggeredBy` does not change what the node may read or write
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:RegistryStepDispatcherRunAsTest::testAContributedNodesWorkExecutesAsTheRunOwner; gap: triggeredBy is never varied to show it has no effect

#### Scenario: An unattributable dispatch is refused at the queue, not at the node
- **GIVEN** a dispatch path that cannot resolve an acting identity
- **WHEN** it attempts to queue a run
- **THEN** the queue is refused with a reason naming the missing identity
- **AND** no run row is created
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunQueueAccessGoldenTest::testAnUnattributedRunIsRefusedAndRecorded; gap: refusal wording naming the missing identity is only in FlowUnattributedMessageTest

### Requirement: A run's acting identity comes from its trigger, never from the flow

A flow MUST NOT carry an acting identity. `owner` and `organisation` on a flow
express ownership of the DEFINITION — who may edit it and which tenant it belongs
to — and MUST continue to be required and enforced on write. Neither MUST be read
as a mandate to execute as that user.

Because a flow may carry several trigger nodes, and each is an independent entry
point, a single flow can start under several different identities. The identity
therefore resolves per trigger:

| trigger | acting identity |
|---|---|
| manual | the acting session user |
| object event | the user whose action raised the event |
| schedule | the `runAs` declared on that trigger node |
| sub-flow | the calling run's `runAs` |

Where a caller is present, the caller wins: a manual run is the acting user's
act, and attributing it to the flow's author would be a worse answer than none.
Where no caller is present, the trigger's declared identity answers, and its
absence MUST fail closed.

Tenancy resolves independently of identity and keeps its own fallback: a run
whose caller has no resolvable organisation is still scoped to the flow's
organisation. The mixed case — a resolvable caller with an unresolvable tenant —
MUST yield a run scoped to the flow's tenant rather than to none.

#### Scenario: A manual run acts as the caller, not the flow's author
- **GIVEN** a flow owned by user A
- **WHEN** user B runs it manually
- **THEN** the run's `runAs` is B
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunAttributionTest::testAManualRunByAnotherUserIsNeverTheOwnersRun

#### Scenario: A scheduled run acts as its trigger's declared identity
- **GIVEN** a flow owned by user A whose schedule trigger declares `runAs` C
- **WHEN** the schedule fires
- **THEN** the run's `runAs` is C
- **AND** it is not A
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunAttributionTest::testAScheduledRunActsAsItsTriggersDeclaredIdentity

#### Scenario: Identity and tenancy resolve independently
- **GIVEN** a resolvable acting identity whose active organisation cannot be
  resolved
- **WHEN** a run is queued
- **THEN** the run's acting identity is the caller
- **AND** its organisation is the flow's organisation
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunAttributionOutcomesGoldenTest::testEveryAttributionOutcome

### Requirement: A schedule trigger MUST declare a resolvable acting identity or fail to save

A node of type `openregister.trigger-schedule` MUST declare a `runAs` naming a
user that resolves. Validation MUST refuse the save when it is missing, empty, or
names a user that does not exist — alongside the cron-expression check the node
already performs.

The registration that makes the schedule fire and the identity it fires under
MUST derive from the same node, so that the two cannot disagree.

This closes a defect class in which a scheduled run was queued with no identity
and then refused one node at a time, reported by `ObjectWriteNode` as "this flow
run has no owner" — leaving a natively scheduled flow silently incapable of
writing anything.

#### Scenario: A schedule trigger without runAs is refused at save
- **GIVEN** a node of type `openregister.trigger-schedule` with a valid cron
  expression and no `runAs`
- **WHEN** its config is validated
- **THEN** the save MUST be refused, naming the missing `runAs`
- **AND** the flow MUST NOT be stored
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowTriggerValidatorTest::testADisabledFlowsScheduleTriggerSavesWithoutRunAsButCannotBeEnabled (the validator throws, so nothing is stored)

#### Scenario: A schedule trigger naming a non-existent user is refused at save
- **GIVEN** a schedule trigger whose `runAs` names a user that does not resolve
- **WHEN** its config is validated
- **THEN** the save MUST be refused, naming the unresolvable user
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowTriggerValidatorTest::testAScheduleTriggerNamingAGhostIsRefusedNamingTheUser

#### Scenario: A disabled flow's schedule trigger may wait for its runAs
- **GIVEN** a flow saved with `enabled` false whose schedule trigger has a valid
  cron expression and an empty or absent `runAs` (a published app's schedule
  flow, which cannot know a user of the instance it is installed on)
- **WHEN** the flow is saved
- **THEN** the save MUST succeed, and the flow MUST NOT fire while disabled
- **AND** a malformed cron or timezone, or a `runAs` naming a user that does not
  resolve, MUST still be refused
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowTriggerValidatorTest::testADisabledFlowsScheduleTriggerSavesWithoutRunAsButCannotBeEnabled, testADisabledFlowsScheduleTriggerIsOtherwiseStillChecked
- **AND** saving the same flow with `enabled` true MUST be refused, naming the
  missing `runAs`, until an administrator names the account

#### Scenario: Save-time validation is not the only control
- **GIVEN** a stored schedule trigger whose `runAs` resolved when it was saved
- **WHEN** the schedule fires after that user has been disabled or removed
- **THEN** the firing MUST be refused
- **AND** passing validation at save time MUST NOT be treated as standing
  authorization
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:RegistryStepDispatcherRunAsTest::testADisabledIdentityRefusesLoudly; gap: refusal at node dispatch, not at the schedule firing

### Requirement: A resumed run MUST re-resolve its acting identity before it continues

A run that suspended — on a wait, on an external signal, or in a queue — MUST
resolve its acting identity again when it resumes, and apply the rights that
identity holds at resumption. It MUST NOT apply rights captured when the run was
queued or suspended.

A run whose recorded identity no longer resolves to an enabled user MUST fail
with a reason naming it, rather than continuing under any fallback.

#### Scenario: Rights revoked during a suspension take effect on resume
- **GIVEN** a run suspended while acting as user C, who could write to a schema
- **AND** C's permission on that schema is removed while the run is suspended
- **WHEN** the run resumes and reaches a write to that schema
- **THEN** the write is refused

#### Scenario: A run whose identity has gone fails closed on resume
- **GIVEN** a suspended run whose `runAs` names a user since removed
- **WHEN** the run resumes
- **THEN** the run fails with a reason naming the unresolvable identity
- **AND** no further step executes
- @e2e exclude {no screen: the refusal happens when a background resume walks a step under a removed or disabled runAs; asserted by RegistryStepDispatcherRunAsTest::testAnUnresolvableIdentityRefusesLoudly and RegistryStepDispatcherRunAsTest::testADisabledIdentityRefusesLoudly}

#### Scenario: A schedule whose identity has gone is disabled and surfaced
- **GIVEN** a registered schedule whose declared `runAs` no longer resolves to an
  enabled user
- **WHEN** the schedule would next fire
- **THEN** the schedule is disabled
- **AND** the owner of the flow definition is notified
- **AND** the schedule does not remain enabled while silently firing nothing
- @e2e exclude {no screen: the schedule is switched off on a background tick; the owner's notification (subject flow_schedule_disabled, editable template in the notification template list) is asserted by FlowRunServiceLastRunTest::testAScheduleSwitchedOffTellsTheFlowOwner and FlowSubjectRendererTest}

### Requirement: A run says how it ended

A run and the `lastRun` of `GET /api/flow-runs/summary` SHALL carry `outcome` beside `status`. `outcome` SHALL equal
`status`, except that a `stopped` run whose stop came from an End step SHALL read `completed`. A stop from an oversight
check names itself in the log entry's `checkId` and keeps `stopped`, as does a `stopped` run with no stop in its log.
`outcome` SHALL be derived from the stored log when read, so runs stored before it existed read the same way.
`status` SHALL NOT change.

#### Scenario: A run that reached its End step

- **GIVEN** a stored run with status `stopped` whose last log entry is an End step with status `stopped` and no `checkId`
- **WHEN** it is read
- **THEN** `outcome` is `completed` and `status` is `stopped`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunMapperLightListTest::testAStopAtAnEndStepReadsAsCompleted

#### Scenario: A run an oversight check stopped

- **GIVEN** a stored run with status `stopped` whose log entry has status `stopped` and a `checkId`
- **WHEN** it is read
- **THEN** `outcome` is `stopped`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunMapperLightListTest::testAStopByACheckStaysStopped

### Requirement: A flow can be tried against an object without effect

`POST /api/flows/{id}/dry-run` SHALL walk the flow's graph through the engine against the named object and answer the
steps reached, in order, each with `nodeId`, `type`, `label`, `status`, `error`, `itemsIn`, `itemsOut` and a `preview`,
plus the end `status`. It SHALL perform only steps that declare `IFlowSideEffectFree`; every other step SHALL be
described and not performed, and a described step whose `validateConfig()` refuses its configuration SHALL fail with
that message, under the step's `onError` policy, as it would in a run. It SHALL write no run, object, audit trail entry or message and SHALL deliver nothing. It SHALL be
refused without a session (401), without the `flow.update` right (403), for a flow the caller cannot see (404) and for
an object the caller cannot read (404). A body with `payload` in place of an object SHALL walk the flow the same way
with that data as the object, reading no object; a `payload` that is not a JSON object SHALL be refused (400).

#### Scenario: A step the run would fail

- **GIVEN** a flow with an object-write step that has no `operation`
- **WHEN** it is tried against an object
- **THEN** that step has status `failed` and an `error` naming the missing operation
- **AND** the end `status` is `failed`, as it is in a real run
- @e2e exclude OpenRegister's flow page draws its editor in the nextcloud look, which has no trial-run screen (the Test dialog is board-look only); covered with the real steps by tests/integration/openregister-flow-dry-run.postman_collection.json and by FlowDryRunServiceTest::testReportsAStepThatRefusesItsConfigurationAsTheRealRunWould

#### Scenario: Example payload

- **GIVEN** the same flow
- **WHEN** it is tried with the payload `{"amount": 5000}`
- **THEN** the steps are the switch and the send-email, as for an object with amount 5000
- **AND** no object is read, no mail is sent and no run is stored
- @e2e exclude OpenRegister's flow page draws its editor in the nextcloud look, which has no trial-run screen (the Test dialog is board-look only); covered with the real steps by tests/integration/openregister-flow-dry-run.postman_collection.json and by FlowDryRunServiceTest::testWalksAnExamplePayloadAsItWouldAnObject

#### Scenario: Branch and message

- **GIVEN** a flow that switches on `json.amount > 1000` to a send-email step, else to a set-fields step
- **WHEN** it is tried against an object with amount 5000
- **THEN** the steps are the switch and the send-email, the email's preview names its recipients and subject
- **AND** no mail is sent and no run is stored
- @e2e exclude OpenRegister's flow page draws its editor in the nextcloud look, which has no trial-run screen (the Test dialog is board-look only); covered with the real steps by tests/integration/openregister-flow-dry-run.postman_collection.json and by FlowDryRunServiceTest::testTakesTheBranchTheObjectLeadsToAndPerformsNoSideEffect

### Requirement: A node can say what it would do

A node MAY implement `IFlowNodePreview::preview(items, config, context)` and SHALL answer an array with any of
`summary` (one sentence), `changes` (`[{field, value}]`) and `messages` (`[{channel, to, subject}]`), computing it
without side effects. object-write SHALL preview its operation and fields; send-email, send-notification and
send-talk-message SHALL preview their composed recipients and text.

#### Scenario: Object write

- **GIVEN** an object-write step setting `status` to `closed`
- **THEN** its preview has the change `{field: status, value: closed}` and the object is not written
- @e2e exclude OpenRegister's flow page draws its editor in the nextcloud look, which has no trial-run screen (the Test dialog is board-look only); covered with the real object-write step by tests/integration/openregister-flow-dry-run.postman_collection.json and by PreviewStepDispatcherTest::testAsksANodeThatPreviewsWhatItWouldDo

### Requirement: The rule inventory can be asked for the rules of one scope

A rule declaration MAY carry `scope: { property, value }`. The inventory SHALL return each descriptor's scope, and
SHALL accept `scope[<property>]=<value>`, returning the rules with exactly that scope and the rules without a scope.

#### Scenario: Two kinds of object in one schema

- **GIVEN** a schema with a calculation without a scope, a state field block scoped to `caseType` `a` and a flow whose
  object trigger node is scoped to `caseType` `b`
- **WHEN** the inventory is asked with `scope[caseType]=a`
- **THEN** it lists the calculation and the state field block, and not the flow
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Rules\RuleInventoryServiceTest::testAScopeFilterKeepsThatScopeAndTheSchemaWideRules

#### Scenario: No filter

- **GIVEN** the same schema
- **WHEN** the inventory is asked without a scope
- **THEN** it lists all three rules, each with its scope or `null`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Rules\RuleInventoryServiceTest::testWithoutAFilterEveryRuleIsListedWithItsScope

### Requirement: A trigger naming another user MUST be refused without a grant

A schedule trigger whose `runAs` names a user other than the flow's author MUST
fail to save unless the author holds a live delegation grant for that user.

Naming yourself remains free. `or-delegated-identity` already requires the field
to be present and resolvable; this adds that the author must be entitled to it.

#### Scenario: A trigger naming an ungranted user is refused at save

- **GIVEN** an author holding no grant for another user
- **WHEN** they save a flow whose schedule trigger names that user
- **THEN** the save is refused, naming both parties
- **AND** the flow is not stored
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowTriggerValidatorTest::testAnUngrantedTriggerRefusalNamesBothPartiesAndStampsNothing

#### Scenario: A trigger naming the author is unaffected

- **WHEN** an author saves a schedule trigger naming themselves
- **THEN** the save succeeds without consulting the grant store
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowTriggerValidatorTest::testNamingYourselfNeedsNoGrant, testNamingYourselfSavesEvenWhenTheGrantStoreIsDown

### Requirement: A run MUST be able to park awaiting consent

A run that requires a grant nobody has yet given MUST enter `awaiting_consent`
rather than failing outright, so that answering the request resumes it.

This state MUST be distinct from a wait on a signal or a timer: the thing that
resumes it is a grant record changing state, and an operator must be able to tell
the two apart.

On resume the identity and the grant MUST both be re-resolved, per
`delegated-identity`.

#### Scenario: A run needing consent parks rather than failing

- **WHEN** a run reaches a step requiring an ungranted identity, and a consent
  request can be raised
- **THEN** the run enters `awaiting_consent`
- **AND** it names the pending grant
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunServiceConsentParkingTest::testRunWithParkInstructionsIsParkedAwaitingConsent, FlowConsentParkingTest::testParkingRecordsWhoItWaitsOnAndSetsNoTimer

#### Scenario: Granting consent resumes the parked run

- **GIVEN** a run parked on a pending grant
- **WHEN** the grant is granted
- **THEN** the run becomes resumable
- **AND** on resume it re-resolves both the identity and the grant
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowConsentParkingTest::testAGrantedDelegationReleasesTheRun; gap: re-resolution of identity on resume not asserted

### Requirement: Every rule that can act on a schema is listed in evaluation order (REQ-REO-001)

The system SHALL publish, per schema, every rule that can act on its
objects: lifecycle conditions, state field blocks, declared calculations
and the flows its objects trigger. The list SHALL be in the order the save
pipeline evaluates them, and each entry SHALL name its source annotation,
its last run, its last error and whether it is enabled. The list SHALL be
derived from the schema and the flow definitions and SHALL NOT be stored
separately. A rule SHALL be switched off and on from this surface, and the
switch SHALL be recorded in the audit trail with the actor.

#### Scenario: an administrator reads what will run

- **GIVEN** a schema with one lifecycle condition, one state field block and two triggering flows
- **WHEN** the rule inventory for that schema is read
- **THEN** four entries are returned in evaluation order
- **AND** each names its source annotation and whether it is enabled
- @e2e exclude rule inventory asserted in unit tests, no screen of its own; asserted by phpunit:Service\Rules\RuleInventoryServiceTest::testAnAdministratorReadsWhatWillRunInEvaluationOrder

#### Scenario: a removed annotation leaves the inventory

- **GIVEN** the same schema with the lifecycle condition removed and saved
- **WHEN** the inventory is read again
- **THEN** three entries are returned and the condition is absent
- @e2e exclude covered by tests/Unit/Service/Rules/RuleInventoryServiceTest.php::testARemovedAnnotationLeavesTheInventory (phpunit)

#### Scenario: switching a rule off is an audited act

- **GIVEN** an enabled calculation on a schema
- **WHEN** an administrator disables it from the inventory
- **THEN** the entry reports it disabled, the calculation does not run on the next save
- **AND** an audit trail entry names the actor and the rule

### Requirement: A rule evaluation records the operand that decided it (REQ-REO-002)

Every rule evaluation SHALL record the rule, the object, the verdict
(`fired`, `no_match`, `refused`, `error`) and, when the verdict is
`no_match` or `refused`, the first operand that decided it with the value
it read. The log SHALL be readable per rule with filters on verdict and
period. A rule with no run inside the configured window SHALL be reported
as such in the inventory. The log SHALL be pruned by the daily retention
pass under its own configured period, and the inventory SHALL keep the
last run and the last error after the detail rows are pruned.

#### Scenario: a rule that did not fire says why

- **GIVEN** a lifecycle condition requiring `bedrag` above 500 and an object whose `bedrag` is 120
- **WHEN** the object is saved and the rule is evaluated
- **THEN** the run log records verdict `no_match` for that rule and object
- **AND** the entry names `bedrag` and the value 120
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Rules\RuleRunRecorderTest::testARefusalIsRecordedWithItsDecidingOperand

#### Scenario: a calculation over an absent operand says which one

- **GIVEN** a calculation `dateAdd` over `{"prop": "ontvangstdatum"}` and an object without `ontvangstdatum`
- **WHEN** the object is saved, or the rule is tried against it
- **THEN** the verdict is `no_match` naming `ontvangstdatum`, and nothing is written: the stored value is kept rather than overwritten with null
- **AND** the trial reports the same verdict and promises no write
- `@e2e tests/e2e/ci/rules-engine-admin-ui.spec.ts` and AbsentOperandTest

#### Scenario: a rule that has not fired for ninety days is visible

- **GIVEN** a rule whose last run is older than the configured window
- **WHEN** the inventory for its schema is read
- **THEN** that entry is flagged as not having run inside the window
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: pruning keeps the summary and drops the detail

- **GIVEN** a rule with run log rows older than the configured retention period
- **WHEN** the daily retention pass runs
- **THEN** those rows are removed
- **AND** the inventory still reports the rule's last run and last error
- @e2e exclude {background job, covered by unit tests}

### Requirement: A run is bounded, simulated and replayable (REQ-REO-003)

A rule MAY declare `maxObjects` for one run. The system SHALL count the
objects a run would touch before the first write and SHALL refuse the run
as a whole above the ceiling, naming the rule and the count, leaving no
partial mutation. The system SHALL evaluate a rule against a named object
or a stored sample payload without committing, returning the verdict and
the writes it would have made, and SHALL NOT require the rule to be saved
first. The system SHALL apply a rule to existing objects as a background
job with a preview and a per-object outcome, under the same ceiling.

#### Scenario: a runaway rule writes nothing

- **GIVEN** a rule with `maxObjects: 100` and a selection matching 4,000 objects
- **WHEN** the rule runs
- **THEN** the run is refused, the refusal names the rule and 4,000
- **AND** no object was modified
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Rules\RuleCeilingServiceTest::testASelectionAboveTheCeilingIsRefusedNamingBothNumbers (the refusal throws before any write, and says nothing was written)

#### Scenario: a rule is tried before it is saved

- **GIVEN** an unsaved rule and a sample payload
- **WHEN** it is evaluated with `commit: false`
- **THEN** the response carries the verdict and the writes it would make
- **AND** no object and no schema were changed

#### Scenario: a replay reports per object

- **GIVEN** a saved rule and a selection of 30 existing objects
- **WHEN** the replay job runs
- **THEN** each object has an outcome of applied, skipped with a reason, or failed with an error
- @e2e exclude {background job, covered by the bulk-action-jobs e2e and unit tests}

### Requirement: An administrator builds a flow on a canvas, and it runs when a record changes

OpenRegister SHALL offer a flow page where an administrator places a trigger node and step nodes
on a canvas, connects them and saves the flow, without writing JSON. A saved and enabled flow
whose trigger names an object event SHALL run when a record of that register and schema
undergoes that event.

#### Scenario: A flow built on the canvas runs on a new record
- **GIVEN** an administrator on the flow page of a new flow
- **WHEN** they place an object trigger on `object.created` for schema `melding`, connect it to a send-email step, save and enable the flow
- **AND** a user creates a `melding` record
- **THEN** the flow's run list shows one run with that record as its subject

#### Scenario: A disabled flow does not run
- **GIVEN** the same flow, saved but disabled
- **WHEN** a user creates a `melding` record
- **THEN** no run is queued for the flow
- @e2e exclude trigger dispatch with no screen of its own (no run appears, so there is nothing to see); asserted by phpunit:Service\Flow\FlowLocatorTest::testADisabledFlowIsNotDispatchedByATrigger, with Service\Flow\FlowLocatorTest::testADispatchableFlowIsReturned as its positive control

### Requirement: The dispatcher establishes and unconditionally clears the run context around every step @e2e exclude engine-internal execution context; asserted by dispatcher unit tests including the leak-direction test

Before dispatching a step, the engine SHALL establish an ambient context naming the executing run, the node being dispatched, and the step's sequence number. After the step ends the engine SHALL clear that context, and SHALL do so whether the step completed, stopped, suspended, or threw.

A context left in place after a step attributes later, unrelated writes to a run that is no longer executing. This failure is silent — the resulting rows are well-formed and look correct — so the clear SHALL be structurally unconditional rather than placed on the success path.

Nested dispatch SHALL restore the enclosing context rather than clearing it: a sub-flow's steps are attributed to the sub-flow's run, and the parent run's remaining steps are attributed to the parent.

#### Scenario: The context names the step being dispatched
- **WHEN** the engine dispatches a node
- **THEN** the ambient context names that run, that node id, and that step's sequence
- @e2e exclude engine-internal execution context with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowEngineAttributionTest::testEachStepSeesItsOwnFrame

#### Scenario: A throwing step still clears the context
- **WHEN** a dispatched node throws
- **THEN** the context is cleared before control leaves the dispatcher
- **AND** a write performed afterwards outside any run is unattributed
- @e2e exclude engine-internal execution context with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowEngineAttributionTest::testAThrowingStepStillClearsItsFrame

#### Scenario: A suspended step clears the context
- **WHEN** a node suspends the run to await a signal or a time
- **THEN** the context is cleared
- **AND** the run's later resumption establishes a fresh context for the step it resumes into
- @e2e exclude engine-internal execution context with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowEngineAttributionTest::testASuspendedRunClearsItsFrame (a suspending step leaves no frame behind) and OCA\OpenRegister\Tests\Unit\Service\Flow\FlowEngineAttributionTest::testStepNumbersContinueFromTheBase (a later pass of the run opens a fresh frame per step, numbered on from where the run stopped)

#### Scenario: A sub-flow does not leak into its parent
- **WHEN** a node dispatches a sub-flow run and that sub-flow completes
- **THEN** writes during the sub-flow are attributed to the sub-flow's run and nodes
- **AND** the parent run's subsequent steps are attributed to the parent run
- @e2e exclude engine-internal execution context with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowRunContextTest::testNestedPopRestoresTheParentFrame

### Requirement: An object-read step can read one page per repeat pass

An `openregister.object-read` step with `paged: true` SHALL start its read at `iteration.index * limit`
when the item it runs for carries the repeat step's `iteration.index`. Without `paged`, or without an
iteration index, it MUST start at the first object. `paged` MUST be a boolean; any other value is
refused when the flow is validated.

#### Scenario: Pass n reads the n-th page

- **GIVEN** an object-read step with `paged: true` and `limit: 100` inside a repeat step
- **WHEN** the repeat runs pass 7
- **THEN** the step reads 100 objects starting at offset 700
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testAPagedReadStartsAtItsPass (phpunit)

#### Scenario: A read outside a repeat step is unchanged

- **GIVEN** an object-read step with `paged: true` whose item carries no iteration
- **WHEN** it runs
- **THEN** it reads from the first object
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testAnUnpagedReadIgnoresThePass (phpunit)

#### Scenario: A reconcile over 50,000 objects holds one page at a time

- **GIVEN** 50,000 stored objects and a paged object-read with `limit: 100` and `fanOut: true`
- **WHEN** a repeat step runs it pass by pass until a page comes back empty
- **THEN** each pass reads one page of at most 100 objects, and all 50,000 are read across 501 passes
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testFiftyThousandObjectsAreReadOnePageAtATime (phpunit)

### Requirement: A run's history names what each step touched

The objects a run touched SHALL be readable alongside the run's step history, so that a reader following a run can see, per node, both what the node did and what it did it to. The step history SHALL remain the record of execution; the attribution SHALL be joined to it by run, node and step rather than duplicated into it.

#### Scenario: A step's entry can be expanded to the objects it touched
- **WHEN** a reader views a run's step history
- **THEN** each step can be related to the objects attributed to that run and node
- **AND** a step that touched nothing is shown as such rather than omitted

#### Scenario: The step history remains authoritative for execution
- **WHEN** attribution for a step is absent because no write occurred
- **THEN** the step is still present in the history with its own status and timing
- @e2e exclude covered by tests/Unit/Service/Flow/FlowStepHistoryTest.php::testAStepThatWroteNothingIsStillRecordedWithItsStatusAndTiming (phpunit)

### Requirement: A flow step can add or remove a tag on an object

The flow engine SHALL offer a built-in step `openregister.tag-object` that adds
or removes a named Nextcloud system tag on the object of each item, or on an
object named by a template. It SHALL act as the run's identity and SHALL fail,
naming the object, when that identity may not update the object. Items SHALL
pass through unchanged.

#### Scenario: a large lead is labelled by a rule

- **GIVEN** a sales manager's flow triggered on lead created, filtered on `value` above 10000, with a tag step adding "Large deal" in colour `d94c3d`
- **WHEN** a lead with value 25000 and a lead with value 4000 are created
- **THEN** `GET /api/objects/{register}/{schema}/{id}/tags` lists "Large deal" for the first lead and nothing for the second
- **AND** the tag "Large deal" carries colour `d94c3d`
- @e2e tests/e2e/ci/flow-tag-object.spec.ts

#### Scenario: a run identity without update is refused

- **GIVEN** a flow running as a user who can read but not update leads
- **WHEN** its tag step reaches a lead
- **THEN** the step fails naming the lead's uuid and the lead's tags are unchanged
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Nodes\TagObjectNodeTest::testAnIdentityThatMayReadButNotUpdateIsRefusedNamingTheObject

### Requirement: The tag step changes nothing that is already so

Adding a tag an object already has, or removing a tag it does not have, SHALL
do nothing and SHALL NOT raise a tag assigned or unassigned event. A colour
given on the step SHALL be applied when the tag is created, and to an existing
tag only when that tag has no colour.

#### Scenario: a tag-triggered flow does not loop on its own step

- **GIVEN** a flow triggered on `tag.assigned` for "Large deal" whose step adds "Large deal"
- **WHEN** a user tags a lead "Large deal"
- **THEN** the flow runs once and its step assigns nothing
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Nodes\TagObjectNodeTest::testAddingATagTheObjectAlreadyHasAssignsNothing

#### Scenario: an administrator's colour is kept

- **GIVEN** a tag "Large deal" an administrator coloured `2d7b3f`
- **WHEN** a flow's step adds "Large deal" with colour `d94c3d`
- **THEN** the tag keeps colour `2d7b3f`
- @e2e exclude covered by tests/Unit/Files/Service/File/TaggingHandlerTest.php::testAnAdministratorsColourIsKept (phpunit)

### Requirement: An object trigger can start a flow on a state change

The `openregister.trigger-object` node SHALL accept `object.transitioned` as its
`event`, with an optional `transition` filter of `actions`, `from` and `to`
lists. A flow SHALL start for a transition only when every list present in the
filter contains the matching value from the transition. A filter SHALL be
refused on any other event.

#### Scenario: a maker's flow starts when an application is closed

- **GIVEN** a published flow whose object trigger names `event: object.transitioned`, schema `aanvraag` and `transition: { "to": ["closed"] }`
- **WHEN** a case handler moves an `aanvraag` record from `open` to `closed` through `POST /api/objects/{id}/transition`
- **THEN** exactly one run of that flow is queued with the record as its subject
- **AND** the run context holds `action`, `from` `open` and `to` `closed`
- @e2e tests/e2e/ci/flow-trigger-transition.spec.ts

#### Scenario: a transition outside the filter starts nothing

- **GIVEN** the same flow
- **WHEN** the case handler moves the record from `closed` back to `open`
- **THEN** no run of that flow is queued
- @e2e tests/e2e/ci/flow-trigger-transition.spec.ts

#### Scenario: a filter on the wrong event is refused

- **GIVEN** a maker saving an object trigger with `event: object.created` and a `transition` filter
- **WHEN** the flow is saved through `PUT /api/flows/{id}`
- **THEN** the node's config is refused with a message naming `transition` and `object.transitioned`
- @e2e exclude {API contract; covered by the TriggerObjectNode unit test in task 1.1}

### Requirement: An update trigger can watch named fields

The `openregister.trigger-object` node SHALL accept an optional
`changedFields` list with `event: object.updated`. A flow SHALL start for an
update only when at least one named top-level property has a different value
after the save than before it. The run context SHALL carry the changed
property names as `changedFields`.

#### Scenario: an AI field is filled only when the description changes

- **GIVEN** a published flow on `object.updated` for schema `melding` with `changedFields: ["omschrijving"]`, whose last step writes `categorie` back onto the record
- **WHEN** a user edits the `omschrijving` of a melding
- **THEN** one run is queued and its context lists `omschrijving` under `changedFields`
- **AND** the flow's own write of `categorie` queues no second run
- @e2e exclude {API contract; covered by the Newman collection tests/integration/openregister-flow-trigger-watched-fields.postman_collection.json}

#### Scenario: an update without the old version does not start a watching flow

- **GIVEN** the same flow
- **WHEN** an update event arrives without the previous version of the object
- **THEN** no run is queued, because nothing proves a watched field changed
- @e2e exclude {engine-internal; covered by the listener unit test in task 2.1}

### Requirement: A flow step type can require a named right

A node type SHALL be able to declare, per step configuration, a right from
Open Register's action matrix that an author needs to use it, and an
administrator SHALL be able to mark any node type as requiring a right or lift
a node's own declaration. The administrator's choice SHALL take precedence.
The built-in steps that send e-mail, notifications or Talk messages, and the
object-write step when it deletes, SHALL declare rights.

#### Scenario: an administrator restricts another app's step

- **GIVEN** an administrator on the action rights settings screen
- **WHEN** they mark node type `openconnector.source-call` as requiring `flow.node.source-call` and grant it to group `integration-builders`
- **THEN** `GET /api/flow/node-catalog` for a planner outside that group lists the source-call step with `locked: true` and `requiresRight: "flow.node.source-call"`
- @e2e exclude covered by tests/Unit/Service/Flow/FlowNodeRightsGuardTest.php::testThePaletteIsLockedForACallerWithoutTheRight and tests/Unit/Controller/FlowControllerNodeRightsTest.php::testTheNodeCatalogueLocksAStepTheCallerMayNotUse (phpunit)

### Requirement: A flow with a restricted step is saved only by someone who holds its right

Creating, importing, updating, drafting, publishing or adopting a flow SHALL be
refused with 403 when the new definition, or the stored definition of the flow
being changed, contains a step whose right the caller does not hold. The
refusal SHALL name the step type and the right. Administrators SHALL pass.
Running a stored flow SHALL NOT be affected.

#### Scenario: a planner cannot save an e-mail step without the right

- **GIVEN** a planner who holds `flow.create` but not `flow.node.send-email`
- **WHEN** they call `POST /api/flows` with a flow containing an `openregister.send-email` step
- **THEN** the response is 403 and its message names `openregister.send-email` and `flow.node.send-email`, and no flow is stored
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: editing a powerful flow is refused too

- **GIVEN** a stored flow with an e-mail step, built by an administrator
- **WHEN** the same planner calls `PUT /api/flows/{id}` changing only its name
- **THEN** the response is 403 naming `flow.node.send-email`, and the flow is unchanged
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: The action rights are administered and published

An administrator SHALL be able to read and change which groups hold each of
Open Register's action rights, including node rights, through
`/api/settings/action-rights` and a settings screen. A right a node declares
SHALL be added to the matrix, granted to administrators, when absent, without
changing any existing entry. `GET /api/permissions` SHALL list every action
right with its app, its description and the node types that require it.

#### Scenario: an upgrade keeps an administrator's choices

- **GIVEN** an instance where an administrator narrowed `flow.create` to group `flow-authors`
- **WHEN** Open Register is upgraded to the release with node rights
- **THEN** `GET /api/settings/action-rights` shows `flow.create` still granted to `flow-authors`, and `flow.node.send-email` granted to administrators
- @e2e exclude covered by tests/Unit/Repair/InitializeFlowNodeRightsTest.php::testADeclaredRightIsAddedWithoutTouchingTheAdministratorsChoice (phpunit)

#### Scenario: the catalogue shows a node right

- **GIVEN** any signed-in user
- **WHEN** they call `GET /api/permissions`
- **THEN** `actions` contains `flow.node.send-email` with app `openregister` and node type `openregister.send-email`
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: A calendar trigger starts a flow at a date held on a record

The engine SHALL offer the trigger node type `openregister.trigger-calendar`. Its config names a register, a schema, a `date` or `date-time` property of that schema, an `offset` as an ISO 8601 duration (negative for before the date), and optionally a `workingCalendar`. For every record of the schema with a value in that property, the trigger SHALL queue one run at the date plus the offset, with the record as the run's subject.

When a `workingCalendar` is named, the offset SHALL be counted in that calendar's working time, and a moment that lands outside working hours SHALL move to the next opening. A changed date SHALL move the moment, a cleared date or a deleted record SHALL remove it, and one date value SHALL start at most one run. Moments that passed before the trigger was enabled SHALL NOT fire.

The run SHALL execute as the `runAs` declared on the node, as a schedule trigger does. A calendar trigger without a resolvable `runAs` SHALL be refused on save.

#### Scenario: A reminder a month before the contract ends
- **GIVEN** a calendar trigger on schema `contracten` with date property `einddatum` and offset `-P30D`
- **AND** a contract whose `einddatum` is 31 March 2027
- **WHEN** the clock reaches 1 March 2027
- **THEN** one run is queued with that contract as its subject
- **AND** no second run is queued for the same `einddatum`
- @e2e exclude clock-driven background job, covered by clock-controlled unit tests

#### Scenario: A moved end date moves the reminder
- **GIVEN** the trigger above and a contract whose reminder is due on 1 March 2027
- **WHEN** a user changes `einddatum` to 30 June 2027 before 1 March
- **THEN** no run is queued on 1 March 2027
- **AND** one run is queued on 31 May 2027
- @e2e exclude clock-driven background job, covered by clock-controlled unit tests

#### Scenario: A cleared date or a deleted record cancels the run
- **GIVEN** two contracts with a reminder due next week
- **WHEN** a user clears `einddatum` on the first and deletes the second
- **THEN** neither contract gets a run
- @e2e exclude clock-driven background job, covered by clock-controlled unit tests

#### Scenario: An offset counted in working days skips the weekend and a holiday
- **GIVEN** a calendar trigger with offset `-P5D` and the working calendar `gemeente-standaard`, on which Monday 5 April 2027 is a holiday
- **AND** a record whose date is Friday 9 April 2027
- **WHEN** the moment is computed
- **THEN** it is Thursday 1 April 2027 at the calendar's opening time, five working days before the date
- @e2e exclude date arithmetic, covered by unit tests on the working-time calculator

#### Scenario: Enabling a trigger does not fire for dates already past
- **GIVEN** a schema with three records whose moment lies in the past and one whose moment lies next week
- **WHEN** an author enables a calendar trigger on it
- **THEN** no run is queued for the three past moments
- **AND** the flow reports that 3 moments before enabling were skipped
- **AND** the fourth record gets its run next week
- @e2e exclude clock-driven background job, covered by clock-controlled unit tests

#### Scenario: A calendar trigger on a property that is not a date is refused
- **GIVEN** a calendar trigger whose `dateProperty` names the text property `omschrijving`
- **WHEN** the flow is saved
- **THEN** the save is refused with a message naming `omschrijving` and the date types it accepts
- @e2e exclude engine-internal config validation, covered by the node's unit tests

### Requirement: An incoming-webhook trigger starts a flow from a signed call by another system

The engine SHALL offer the trigger node type `openregister.trigger-webhook`. Saving the node SHALL give it an address `POST /api/flows/hooks/{token}`, where the token is random and names nothing about the flow, and a signing secret that is shown once and stored encrypted.

A call SHALL be accepted only when the header `X-OpenRegister-Signature` holds the HMAC-SHA256 of the raw body under the trigger's secret. The check SHALL run before anything is read from the body or queued. An accepted call SHALL queue one run with the parsed JSON body as its input, executing as the `runAs` declared on the node, and SHALL answer `202 Accepted` with the run's id. The body is data: no part of it is evaluated as an expression or a node config.

A call with a bad or missing signature, an unknown token, or a disabled flow SHALL be answered with the same `404 Not Found` and SHALL leave no run. A body over 1 MB SHALL be answered with `413`. A call repeating an `X-Delivery-Id` seen in the last 24 hours SHALL return the first call's run id and queue nothing. The route SHALL carry Nextcloud's rate limiter.

#### Scenario: A signed call starts a run
- **GIVEN** a flow with an incoming-webhook trigger whose `runAs` is the account `betalingen`
- **WHEN** the payment provider posts `{"order": "A-1042", "status": "paid"}` to the trigger's address with a valid signature
- **THEN** the answer is `202 Accepted` with the id of a new run
- **AND** the run's input is that body and the run executes as `betalingen`
- @e2e exclude a server-to-server call with no screen, covered by API tests

#### Scenario: A call with a wrong signature leaves no trace in the flow
- **GIVEN** the same flow
- **WHEN** a caller posts a body with a signature made under another secret
- **THEN** the answer is `404 Not Found`, the same as for an address that does not exist
- **AND** no run is queued
- @e2e exclude a server-to-server call with no screen, covered by API tests

#### Scenario: A repeated delivery returns the first run
- **GIVEN** a call with `X-Delivery-Id: 7f3a` that started run `R1` ten minutes ago
- **WHEN** the provider retries the same call with the same delivery id
- **THEN** the answer is `202 Accepted` naming `R1`
- **AND** no second run is queued
- @e2e exclude a server-to-server call with no screen, covered by API tests

#### Scenario: A disabled flow refuses calls
- **GIVEN** a flow with an incoming-webhook trigger that an author has disabled
- **WHEN** a correctly signed call arrives
- **THEN** the answer is `404 Not Found` and no run is queued
- @e2e exclude a server-to-server call with no screen, covered by API tests

#### Scenario: The secret is shown once and can be rotated
- **GIVEN** an author saving a new incoming-webhook trigger
- **WHEN** the save completes
- **THEN** the editor shows the address and the secret once
- **AND** a later read of the flow returns the address but not the secret
- **AND** after the author rotates the secret, a call signed with the old one is refused

### Requirement: SUSPENDING is a STREAM-level act, and an EMPTY firing MUST NOT suspend @e2e exclude engine-internal suspend rule — covered by WaitNodeTest

`FlowSuspension` parks the STREAM that raised it and stores the run's marking;
it does not park the branches that did not raise it. The run parks when every
stream has parked. A transition MAY fire with no items — a routing node sent
every item down another branch, or that branch had no work this pass — and a
node that waits MUST return those items unchanged rather than suspend.

The empty-firing rule survives the change of scope, for a sharper reason. An
empty branch that parks no longer stops the branch that DID carry an item, but
it still parks a stream that will never be woken by anything, and a stream in
that state holds open every join downstream of it: the join waits for a token
that a parked-forever branch will never deliver, and the run cannot reach a
terminal state. Where branches are PRIORITIES rather than alternatives — a
preferred branch evaluated first, falling through when it is empty — an empty
branch reaching a wait is the normal case, not an error.

Nothing is deferred by returning early. With no items there is nothing to
delay, and a later pass that DOES carry items reaches the node and suspends the
stream then.

#### Scenario: An empty branch does not pause the run
- **GIVEN** a flow whose routing node sends its only item to a collect branch, leaving a dispatch branch that also contains a wait
- **WHEN** the wait on the empty dispatch branch fires with no items
- **THEN** the run MUST NOT suspend
- **AND** the collect branch MUST advance in the same pass
- @e2e exclude engine-internal suspension with no screen of its own; asserted by phpunit:Service\Flow\Nodes\WaitNodeTest::testAnEmptyFiringDoesNotSuspendTheRun (the node returns no items and does not suspend) and Service\Flow\FlowEngineStreamWalkTest::testAWaitOnAnEmptyBranchDoesNotPauseTheRun (a real wait node on the branch the routing left empty parks nothing, and the collect branch runs to its end in the same pass)

#### Scenario: A wait carrying work still suspends
- **GIVEN** the same wait node and configuration
- **WHEN** it fires with one or more items on its first pass
- **THEN** it MUST suspend its own stream with the resolved `resumeAt`
- **AND** a sibling stream with work MUST keep advancing
- @e2e exclude engine-internal suspension with no screen of its own; asserted by phpunit:Service\Flow\Nodes\WaitNodeTest::testAWaitCarryingItemsStillSuspends (the node suspends when it carries items) and Service\Flow\FlowEngineStreamWalkTest::testAWaitCarryingWorkParksItsStreamWithItsResumeAtAndTheSiblingAdvances (a real wait node on one branch parks only its stream, with the resumeAt it resolved, while the sibling branch runs to its end)

#### Scenario: A resumed wait passes its items through
- **GIVEN** a run woken by the worker because `resumeAt` has passed
- **WHEN** the wait node runs a second time with `resuming` set
- **THEN** it MUST return its items unchanged rather than suspend again
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\WaitNodeTest::testResumingPassesItemsThrough

#### Scenario: A one-branch flow is unchanged
- **GIVEN** a flow whose marking never holds more than one token
- **WHEN** any node suspends
- **THEN** the run MUST park exactly as it does today, with the same stored
  marking and the same `resumeAt`
- @e2e exclude engine-internal suspension with no screen of its own; asserted by phpunit:Service\Flow\FlowEngineStreamWalkTest::testAOneBranchFlowThatSuspendsParksAsTheLegacyWalk (the stream walk and the single-stream walk park the same run with the same marking and resumeAt)

### Requirement: The execution core is a Petri net (REQ-FE-002)

The engine SHALL execute flows via `symfony/workflow`. `FlowDefinitionBuilder`
SHALL **lower** a stored flow document into a `Definition`.

A flow document is authored as **actions and sequence**: a node is an action and
carries the step's `type` and `config`; an edge is sequence and carries only
which action runs next, plus an optional display `title`/`note`. The Petri net
is the engine's internal representation, not the authoring format.

The lowering SHALL be:

- each node `N` yields a transition `T_N` carrying `N`'s `type` and `config`;
- each node `N` yields an input place `in(N)`;
- each edge `A → B` adds `in(B)` to `T_A`'s target places;
- a node with no outgoing edges yields a terminal place `end(N)` as its target;
- a node with no incoming edges contributes `in(N)` to the initial places.

A Petri net is still required — not merely convenient — because it remains a
superset of both models the fleet has: a single-token marking is a state machine
(procest's `case.status`), and a multi-token marking expresses parallel splits
and synchronising joins.

#### Scenario: A node carries the step, and the engine dispatches it

- **GIVEN** a flow with node `{ id: 'fetch', type: 'openconnector.source-call', config: { … } }`
- **WHEN** the run reaches `fetch`
- **THEN** the dispatcher is called with that NODE's `type` and `config`
- **AND** the transition is named for the node
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAStepCarriesItsOwnNodeConfigToTheDispatcher; gap: transition naming covered separately by FlowDefinitionBuilderTest::testEachNodeBecomesOneTransitionCarryingItsOwnStep

#### Scenario: A node with several outgoing edges is a parallel split

- **GIVEN** a node `start` with edges to `a` and to `b`
- **WHEN** `start` fires
- **THEN** both `a` and `b` hold a token, and both branches run
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAParallelSplitRunsBothBranchesAndTheJoinWaitsForBoth

#### Scenario: Converging edges are a merge, not a join

- **GIVEN** node `done` with incoming edges from `idle`, `at-capacity` and `failed`
- **WHEN** exactly one of those three fires
- **THEN** `done` runs
- **AND** it does NOT wait for the other two
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testConvergingEdgesAreAMergeSoTheNodeFiresAfterOnePredecessor; gap: two predecessors, not three

#### Scenario: A declared join synchronises

- **GIVEN** node `{ id: 'done', join: true }` with incoming edges from `a` and `b`
- **WHEN** only `a` has fired
- **THEN** `done` is not enabled
- **AND** when `b` has also fired, `done` is enabled
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testADeclaredJoinWaitsForEveryIncomingEdge

### Requirement: A flow document is validated before it runs (REQ-FE-003)

The builder SHALL reject: a document with no nodes; a node with no id; a
duplicate node id (which would silently merge two nodes into one place, running
a flow the author did not draw); a node with no `type`; a node whose `type` is
unknown to the live node registry; an edge missing `from` or `to`; an edge whose
endpoint does not resolve to a declared node; and an `initial` naming an unknown
node.

Every rejection SHALL name the offending node or edge. The engine SHALL NOT
infer, repair or skip a malformed element: a skipped step produces a run that
reports success without doing the work.

#### Scenario: A dangling edge is rejected by name

- **GIVEN** a flow with an edge `{ id: 'ghost', from: 'a', to: 'nowhere' }`
  where no node `nowhere` is declared
- **WHEN** the definition is built
- **THEN** it fails with a message naming edge `ghost` and node `nowhere`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testAnEdgeToAnUnknownNodeIsRejectedByNameRatherThanFailingLater

#### Scenario: A node with no step type is refused

- **GIVEN** a flow with node `{ id: 'gap' }` and no `type`
- **WHEN** the definition is built
- **THEN** it fails naming `gap`
- **AND** the run does not start
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testANodeWithoutAStepTypeIsRefusedByName; gap: run-does-not-start not asserted

### Requirement: Initial places are explicit or inferred (REQ-FE-005)

The run SHALL start on the nodes named in `initial` when present. Otherwise the
engine SHALL infer the start as the flow's sources — the nodes no edge points
at. A flow whose edges form a complete cycle has no source and SHALL start on
the first declared node.

`initial` SHALL name NODES. It named places under the previous model; the two
coincided then and do not now.

#### Scenario: A cyclic flow still starts

- **GIVEN** a flow whose every node has an incoming edge
- **WHEN** the definition is built
- **THEN** the run starts on the first declared node
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testAFullyCyclicFlowStartsOnItsFirstNodeRatherThanRefusingToBuild

### Requirement: There is exactly one authoring model (REQ-FE-009)

The engine SHALL accept exactly one flow authoring shape: behaviour on nodes,
sequence on edges. A document carrying behaviour on an edge — any edge with a
non-empty `type` — SHALL be refused, naming the edge and directing the author to
the migration.

The engine SHALL NOT accept both shapes, and SHALL NOT infer which was intended.
A document with behaviour on both nodes and edges matches the refusal predicate
and is refused.

This is deliberate and its cost is accepted. A half-migrated document under dual
support would run, skip the step nobody claimed, and report COMPLETED — the
exact silent failure that the previous model's hard refusal existed to prevent,
reintroduced as a data-dependent bug instead of a loud one.

#### Scenario: A pre-inversion document is refused, not reinterpreted

- **GIVEN** a stored flow whose edges carry `type` and `config`
- **WHEN** it is built or run
- **THEN** it fails naming the first such edge
- **AND** the message identifies the document as pre-inversion and names the migration
- **AND** no run is created
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testAnEdgeCarryingAStepIsRefusedAsPreInversionRatherThanReinterpreted; gap: migration name and no-run-created not asserted

#### Scenario: A migrated document builds

- **GIVEN** the same flow after migration — types on nodes, edges carrying only `from`/`to`
- **WHEN** it is built
- **THEN** the definition builds
- **AND** the transitions carry the same step types, in the same order, as before migration
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowDefinitionBuilderTest::testTheSameFlowBuildsOnceTheStepMovesOntoTheNode; gap: same step types in the same order not compared

### Requirement: A failed step can retry itself before it counts as failed

A step MAY declare `retry` with `attempts` (at most 10), `delaySeconds` (at
most 3,600) and `backoff` (`fixed` or `exponential`). The engine SHALL run a
failed step again after the delay, up to `attempts` extra times, by suspending
the run until the wake time rather than holding a worker. Only the failure of
the last try SHALL reach the step's `onError` policy.

#### Scenario: a flaky service answers on the third try

- **GIVEN** a published flow whose HTTP step declares `retry: { attempts: 3, delaySeconds: 60, backoff: "fixed" }`
- **WHEN** the called service fails twice and answers the third time
- **THEN** the run completes normally
- **AND** the run trace for the step shows three attempts, two failed and one succeeded
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineRetryTest::testAStepThatFailsTwiceThenAnswersCompletesTheRun

#### Scenario: limits above the cap are refused

- **GIVEN** a maker saving a step with `retry: { attempts: 50 }`
- **WHEN** the flow is saved through `PUT /api/flows/{id}`
- **THEN** the save is refused naming `retry.attempts` and the cap of 10
- @e2e exclude {API contract; covered by the preflight unit test}

### Requirement: A failed step can send its items down an error branch

A step MAY declare `onError: "branch"`, which SHALL route the items that
failed, each carrying `json.error` with the message, the step and the attempt,
to the edge leaving the node's `error` output, while the items that succeeded
continue on the normal edge. Publishing a flow with `branch` and no `error`
edge SHALL be refused, naming the node.

#### Scenario: a functional administrator is told about a failed record

- **GIVEN** a published flow for integriq where a mapping step has `onError: "branch"` and its `error` edge leads to a notification node
- **WHEN** the flow runs on three items and the mapping fails for one
- **THEN** two items continue on the normal edge and one reaches the notification node with `json.error.message` set
- **AND** the run ends `completed`, and the trace marks the step `branched` with one item
- @e2e exclude covered by tests/Unit/Service/Flow/FlowEngineErrorBranchTest.php::testOneFailedItemTakesTheErrorEdgeAndTwoWalkOn (phpunit)

#### Scenario: a branch to nowhere is refused

- **GIVEN** a flow with a step set to `onError: "branch"` and no edge from its `error` output
- **WHEN** a maker publishes it through `POST /api/flows/{id}/publish`
- **THEN** the publish is refused with a message naming the step and the missing `error` edge
- @e2e exclude {API contract; covered by FlowEngineErrorBranchTest in task 1.3}

### Requirement: A condition is named once and used inside other rules (REQ-RCT-001)

A condition MAY be saved under a name with a description, expressed in the
shared expression vocabulary, and referenced by that name from any rule,
transition guard or field rule. Changing the named condition SHALL change
every rule that references it. Schema save SHALL refuse a reference to a
name that does not exist and a cycle among named conditions, naming the
name. References SHALL be resolvable within an administered depth, and a
reference that cannot be resolved at evaluation time SHALL be a refusal
recorded in the run log, never a pass. The rule inventory SHALL report which
rules use each named condition.

#### Scenario: one correction reaches twenty rules

- **GIVEN** a named condition `spoedeisend` referenced by twenty rules
- **WHEN** the named condition is corrected
- **THEN** all twenty evaluate with the corrected expression
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:NamedConditionTest::testOneCorrectionReachesEveryRuleThatNamesIt

#### Scenario: a cycle is refused at save

- **GIVEN** two named conditions that reference each other
- **WHEN** the schema is saved
- **THEN** the save fails naming both conditions
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Db\SchemaMapper\NamedConditionCheckTest::testACycleIsRefusedNamingBothConditions

#### Scenario: an unresolvable reference refuses rather than passes

- **GIVEN** a rule whose named condition cannot be resolved at evaluation time
- **WHEN** the rule is evaluated
- **THEN** the verdict is a refusal
- **AND** the run log names the condition that could not be resolved
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:NamedConditionTest::testAnUnresolvableReferenceRefusesRatherThanPasses

#### Scenario: the inventory says who uses it

- **GIVEN** a named condition used by three rules
- **WHEN** the inventory for the schema is read
- **THEN** the three rules are listed against that condition
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Rules\RuleInventoryNamedConditionsTest::testTheInventorySaysWhoUsesIt

### Requirement: A condition may read the value before the write and the value after it (REQ-RCT-002)

A condition MAY address a property's value before the write as well as its
value after, so that entering a state is distinguishable from being in it. A
rule whose condition requires a prior value SHALL declare that it does, and
attaching such a rule to a trigger that has no prior value SHALL be refused
at schema save naming the rule. The run log SHALL record which of the two
operands decided the verdict.

#### Scenario: entering a status fires once

- **GIVEN** a rule whose condition is that `status` moved from anything to `afgehandeld`
- **WHEN** the object is saved into `afgehandeld` and then saved twice more while in it
- **THEN** the rule fires on the first save only
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:NamedConditionTest::testEnteringAStatusIsDistinguishableFromBeingInIt

#### Scenario: being in a status fires every time

- **GIVEN** a rule whose condition reads only the value after the write
- **WHEN** the same three saves happen
- **THEN** the rule fires on all three
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:NamedConditionTest::testEnteringAStatusIsDistinguishableFromBeingInIt; gap: two saves, not three

#### Scenario: a rule that needs a before value cannot be attached to a create

- **GIVEN** a rule declaring that it requires a prior value, attached to a create trigger
- **WHEN** the schema is saved
- **THEN** the save fails naming the rule
- @e2e exclude covered by tests/Unit/Service/Rules/NamedConditionTest.php::testARuleNeedingABeforeValueCannotBeAttachedToACreate (phpunit)

### Requirement: A condition compares a date to now, in calendar or business units (REQ-RCT-003)

A condition MAY compare a date property to the present moment with an
offset expressed in hours, working hours, calendar days or business days.
Business units SHALL resolve against the working calendar that the record
type, unit and instance resolution already selects, and an unresolvable
calendar SHALL be refused at schema save rather than downgraded at
evaluation. The comparison SHALL be compiled into an indexed query over the
objects rather than evaluated per object.

#### Scenario: escalate after three working hours

- **GIVEN** a rule whose condition is that `createdAt` is more than 3 working hours ago, against a calendar working 09:00 to 17:00
- **WHEN** an object created on Friday at 16:30 is evaluated on Monday at 09:30
- **THEN** the condition holds
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:RelativeTimeConditionTest::testEscalateAfterThreeWorkingHours

#### Scenario: the weekend does not count

- **GIVEN** the same rule and object
- **WHEN** it is evaluated on Saturday at 09:30
- **THEN** the condition does not hold
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: a missing calendar is refused at save

- **GIVEN** a rule in business units whose calendar cannot be resolved
- **WHEN** the schema is saved
- **THEN** the save fails naming the calendar
- @e2e exclude engine behaviour with no screen of its own (a schema-save refusal); asserted by phpunit:Service\Rules\RelativeTimeConditionTest::testABusinessUnitWithNoCalendarIsRefusedAtSave

#### Scenario: the sweep is a query, not a loop

- **GIVEN** a relative-time rule over a schema holding a hundred thousand objects
- **WHEN** the rule is evaluated over the schema
- **THEN** the due objects are selected by an indexed comparison
- @e2e exclude {performance property: whether the sweep uses an indexed comparison is not observable in a page; asserted by a performance unit test}

### Requirement: An organisation's work in one app can be halted without halting anyone else

Open Register SHALL keep per-organisation halts, each naming the organisation, the app, a node-type prefix (default `<app>.`), a reason, the actor who engaged it and when. Engaging and releasing SHALL require a signed-in actor and SHALL be recorded on the audit trail. While a halt is engaged, a flow step whose node type starts with its prefix SHALL be refused for runs of that organisation, and SHALL run for every other organisation; a step whose run's organisation cannot be established SHALL be refused while a halt matches its node type. Open Register SHALL offer a read that answers, for an organisation, an app and optionally a node type, the halt that applies or none, so an app can stop work that does not run as a flow step.

#### Scenario: one organisation's agent work stops, another's continues

- **GIVEN** an administrator engaged a halt for organisation A and app `hermiq` with reason "Incident 42"
- **WHEN** a flow step of type `hermiq.agent-tick` is about to run for a run of organisation A, and one for a run of organisation B
- **THEN** the step of organisation A is refused with a reason naming "Incident 42"
- **AND** the step of organisation B runs
- **AND** a step of type `openregister.http` of organisation A runs
- @e2e exclude {flow oversight, no page; covered by OrganisationHaltTest}

#### Scenario: an app asks before work outside a flow

- **GIVEN** the same halt
- **WHEN** hermiq asks whether organisation A's `hermiq` work is halted
- **THEN** it gets the halt with its reason, actor and time
- **AND** after the halt is released it gets none, and the audit trail holds an engaged and a released row naming the actor
- @e2e exclude {service read, no page; covered by OrganisationHaltTest}

#### Scenario: a halt that could not be recorded properly is refused

- **GIVEN** no signed-in actor, or no reason, or no app, or an organisation that does not exist, or the same halt already engaged
- **WHEN** a halt is engaged
- **THEN** it is refused with a reason and nothing is stored
- @e2e exclude {no screen: halts are engaged through the API only, no page offers it; asserted by OrganisationHaltTest and OrganisationHaltControllerTest}

### Requirement: A person draws parallel paths and waits in the flow editor, and the flow runs as drawn

The flow editor SHALL let a person draw two or more edges out of one node to start parallel paths, mark the node where they meet as waiting for all of them (`join: true`), and place an await-signal node where the process waits for something outside it. The saved flow SHALL run exactly as drawn. A process imported from BPMN SHALL open on the same canvas as nodes and edges, and SHALL be edited and saved like a drawn flow.

#### Scenario: Two checks run side by side and the decision waits for both
- **GIVEN** a flow in the editor with a start node and a node `Beslissen`
- **WHEN** an author draws edges from the start node to `Budget toetsen` and to `Vergunning toetsen`, draws both into `Beslissen`, and turns on "Wait for all paths" on `Beslissen`
- **AND** saves the flow
- **THEN** the stored flow has two edges out of the start node and `join: true` on `Beslissen`
- **AND** a run reaches `Beslissen` once, after both checks have finished

#### Scenario: A process waits for an answer from outside
- **GIVEN** the flow above with an await-signal node `Wachten op advies` placed before `Beslissen`
- **WHEN** a run reaches `Wachten op advies`
- **THEN** the run page shows the run waiting at that node
- **AND** when the signal arrives the run continues to `Beslissen`

#### Scenario: A process modelled in another tool is edited here
- **GIVEN** a BPMN file with a parallel gateway that splits into two tasks and joins them again
- **WHEN** an administrator imports it and opens the flow
- **THEN** the canvas shows the two paths and the joined node with "Wait for all paths" on
- **AND** after the administrator moves a node and saves, the flow runs as before

### Requirement: The form pane and the JSON pane are two views of one config

The editor SHALL keep the raw-JSON pane available for every node, including
nodes with a complete form, and the two panes SHALL round-trip losslessly:

- a value written through the form SHALL appear in the JSON pane exactly as
  the node will read it;
- a key present in the config but not covered by a form field SHALL survive a
  form edit unchanged — a partial form edits what it names and touches nothing
  else;
- a value written through the JSON pane SHALL populate the corresponding form
  field on switching back.

This is what makes a partial form safe to ship and the JSON pane an honest
fallback rather than a divergent second editor. A form that drops unknown keys
on save would make "improve one node's form" a data-destroying change for
every flow already using that node's other keys.

The JSON pane SHALL validate that its content is a JSON object before it is
applied, and refuse otherwise, naming the parse error — a malformed config
saved raw would surface later as a preflight failure attributed to the node,
not to the edit that caused it.

#### Scenario: A key outside the form survives a form edit

- **GIVEN** a node whose config carries `{"page": 3}` while its form declares
  no `page` field
- **WHEN** the operator changes a form field and saves
- **THEN** the stored config MUST still carry `"page": 3` unchanged

#### Scenario: The two panes agree

- **GIVEN** an operator who sets a field through the form
- **WHEN** they switch to the JSON pane
- **THEN** it MUST show the value the form wrote
- **AND** editing it there and switching back MUST show the new value in the
  form field

#### Scenario: Malformed JSON is refused at the pane, not at preflight

- **GIVEN** the JSON pane containing text that does not parse as an object
- **WHEN** the operator applies it
- **THEN** the pane MUST refuse, naming the parse error
- **AND** the node's stored config MUST be unchanged

### Requirement: Running a flow is decided per flow, in one place (REQ-FRH-001)

Every path that runs a flow SHALL consult one resolver before the run is
queued or executed. The resolver SHALL permit an administrator, the flow's
owner, and a principal the flow is shared with to run (an invitation, directly
or through a group), and SHALL refuse everyone else. Holding the `flow.update`
right SHALL NOT admit a caller to run somebody else's flow. A flow with no
owner SHALL be refused to every caller, agreeing with the engine's own refusal
to dispatch one. The resolver SHALL fail closed when there is no session and
when it cannot reach what it needs to decide.

#### Scenario: a colleague cannot run a flow that is not theirs

- **GIVEN** a signed-in user in the same organisation as a flow, who does not own it and is not invited to run it
- **WHEN** they call any endpoint that runs it
- **THEN** the run is refused and no run row is created
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowRunAuthorizationTest::testAColleagueWhoNeitherOwnsItNorMayEditIsRefused (the resolver refuses before any run is queued)

#### Scenario: the owner may run their own flow

- **GIVEN** the flow's owner, holding only the seeded `flow.run` right
- **WHEN** they run it
- **THEN** it runs
- @e2e exclude covered by tests/Unit/Service/Flow/FlowRunAuthorizationTest.php::testTheOwnerMayRunTheirOwnFlow (phpunit)

#### Scenario: the editing right alone does not run somebody else's flow

- **GIVEN** a colleague who holds `flow.update` but does not own the flow and is not invited
- **WHEN** they run it
- **THEN** the run is refused
- @e2e exclude {covered by FlowRunAuthorizationTest; the HTTP refusal is the same path as the uninvited colleague}

#### Scenario: an unowned flow is refused to everyone

- **GIVEN** an imported flow that nobody has adopted
- **WHEN** an administrator runs it
- **THEN** the run is refused, naming the missing owner
- @e2e exclude covered by tests/Unit/Service/Flow/FlowRunAuthorizationTest.php::testAnUnownedFlowIsRefusedToEveryone (phpunit)

### Requirement: A declaration says which store it governs (REQ-FRH-002)

An authorization block declared on a schema whose store a subsystem does not
read SHALL state, where it is declared, what it governs and what it does not.

#### Scenario: a reader is not told something untrue by a file

- **GIVEN** `flow_register.json`, whose `flow` schema declares `scope: private`
- **WHEN** a reader looks for what protects a flow RUN
- **THEN** the declaration says that the run path reads the native table and names the resolver that governs it
- @e2e exclude {no screen: content of the shipped flow_register.json; asserted by a unit test reading the shipped file}

### Requirement: A flow's owner may invite a principal to run it

An owner or an administrator SHALL be able to invite a user or a group to run one flow, and to take that invitation back. An invitation SHALL be a `run` entry in the flow's share list, written through `PUT /api/flows/{id}/shares`; withdrawing it SHALL be a `PUT` without that entry. An invited principal SHALL be admitted by the same decision that admits the owner, and the engine's dispatch check SHALL agree with it: an invitation SHALL NOT change whether the flow can be dispatched at all.

#### Scenario: An invited colleague runs a private flow
- **GIVEN** a flow owned by one colleague and a second colleague without `flow.update`
- **WHEN** the owner invites the second colleague and the second colleague runs the flow
- **THEN** the run SHALL start
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowInvitationTest::testTheRunDecisionAndTheDispatchCheckAgree (data set 'invited user': the run decision admits the invitee)

#### Scenario: An invitation to a group admits its members
- **GIVEN** a flow owned by one colleague and a group the second colleague is in
- **WHEN** the owner invites the group and the second colleague runs the flow
- **THEN** the run SHALL start
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowInvitationTest::testTheRunDecisionAndTheDispatchCheckAgree (data set 'invited group')

#### Scenario: A withdrawn invitation refuses again
- **GIVEN** the second colleague's invitation is taken back
- **WHEN** the second colleague runs the flow
- **THEN** the run SHALL be refused and no run row SHALL be created
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowInvitationTest::testWithdrawingAnInvitationRefusesTheNextRun (the run decision is refused, so nothing is queued)
- **AND** a caller who can still see the flow (a `read` share) SHALL be told it is not shared with them to run; one who cannot see it SHALL get the same answer as for a flow that does not exist

#### Scenario: Only the owner or an administrator invites
- **GIVEN** a flow and a colleague who does not own it
- **WHEN** that colleague tries to invite somebody to run it
- **THEN** the invitation SHALL be refused and the share list SHALL be unchanged
- @e2e exclude a share-list rule with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testARecipientCannotEditDeleteOrReshare (a non-owner's share update is refused and the list stays as it was)

### Requirement: A manual trigger declares where the person goes next

A node of type `openregister.trigger-manual` MAY declare `next` as `stay`,
`next` or `list`, defaulting to `stay`; an end node MAY override it for the
run. The run result SHALL carry the effective `next`. The engine SHALL NOT
navigate.

#### Scenario: the hint reaches the caller

- **GIVEN** a manual trigger with `next: "next"`
- **WHEN** the flow runs to an end node without an override
- **THEN** the run result carries `next: "next"`
- @e2e exclude {no screen: the next hint is returned to the API caller of a manual trigger; asserted by engine unit tests}

### Requirement: OpenRegister owns the fleet's flow engine (REQ-FE-001)

OpenRegister SHALL provide the only flow-execution engine in the fleet. Leaf
apps (openconnector, procest, openbuild, and any future consumer) SHALL consume
it rather than implement their own (ADR-022, ADR-065). A leaf app that adds a
flow/workflow execution engine is an ADR-022 violation.

The engine SHALL be usable without a Nextcloud container: side effects are
performed by a caller-supplied `FlowStepDispatcher`, so the engine can be
unit-tested in isolation and a consuming app can contribute step types without
an engine change.

#### Scenario: A consuming app supplies its own step behaviour

- **GIVEN** a consumer implementing `FlowStepDispatcher`
- **WHEN** `FlowEngine::run()` reaches a step
- **THEN** the engine calls `dispatch()` with that step's own edge
  configuration (including `type` and `configRef`) plus the step's input items,
  and threads the returned items on to the next step
- **AND** the engine itself makes no assumption about what the step does
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAStepCarriesItsOwnNodeConfigToTheDispatcher; gap: item threading in testItemsAreThreadedFromEachStepIntoTheNext

### Requirement: The run lifecycle governs failures (REQ-FE-006)

The engine SHALL provide a run lifecycle, an append-only trace, and a per-step
error policy — none of which `symfony/workflow` supplies — ported from
openconnector's `FlowRunnerService`:

- A run SHALL end in exactly one of `completed`, `stopped`, `dead_letter`, or
  `failed`.
- Each step SHALL be recorded in an append-only run log with its transition
  name, status, and any error.
- Each step SHALL honour an `onError` policy of `stop`, `continue`, or
  `dead_letter`.
- `stop` SHALL be the default, and an **unrecognised** policy SHALL stop —
  a typo must fail safe rather than silently mean `continue`.
- A run that a failed step ends under `stop` SHALL end `failed`, with the
  step's error on the run; `stopped` is reserved for a deliberate end (a Stop
  node or an oversight check), so a broken step never reads as a clean stop.
- Where `onError: continue`, the marking SHALL still advance past the failed
  step, otherwise the engine would retry that transition forever.

#### Scenario: An unknown error policy stops the run

- **GIVEN** a step with `onError: 'carry-on-regardless'`
- **WHEN** that step throws
- **THEN** the run stops at that step and ends `failed`, as under `stop`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAnUnknownErrorPolicyFailsSafeByEndingTheRun

#### Scenario: continue advances past a failed step

- **GIVEN** a two-step flow whose first step throws with `onError: continue`
- **WHEN** the flow runs
- **THEN** both steps are dispatched and the run ends `completed`
- **AND** the run log records the first step as `failed` with its error
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testOnErrorContinueCarriesOnPastAFailedStep; gap: run log entry failed-with-error not asserted

### Requirement: The data channel between steps is an item list (REQ-FE-008)

The engine SHALL thread a LIST of items between steps, not a single object.
A step SHALL receive its input items and SHALL return its output items, so a
step that acts per record acts once per item, a step that filters returns
fewer items than it received, and a step that fans out returns more.

- An item SHALL carry `json` (the record), `binary` (attachments keyed by
  name), and `pairedItem` (which input item produced it).
- A run SHALL seed exactly one item from the subject when no seed is supplied,
  so a flow that never fans out behaves exactly like the single-object model.
- The engine SHALL normalise a dispatcher's return value, accepting a full item
  list, a single item, or a bare record. Rejecting the looser shapes would push
  identical boilerplate into every consuming app's dispatcher.
- An empty returned list SHALL be meaningful — it ends that branch's data — and
  SHALL NOT be treated as "no change".
- Run-level metadata SHALL travel in `context`, which is NOT the data channel.
  Records placed in `context` stop being per-record the moment a step fans out.
- Each run-log entry SHALL record the item count in and out for that step.

`pairedItem` is what makes a run explainable: given an item at the end of a
flow it is the chain back to the input that caused it. A fan-out with no
provenance leaves no way to answer "where did this come from", which is the
first question asked of any failed run.

#### Scenario: A step's output items become the next step's input

- **GIVEN** a two-step flow
- **WHEN** the first step returns items it has tagged
- **THEN** the second step receives exactly those items, not the run's seed
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testItemsAreThreadedFromEachStepIntoTheNext

#### Scenario: A fan-out hands every item to the next step

- **GIVEN** a two-step flow whose first step returns three items
- **WHEN** the flow runs
- **THEN** the second step receives all three
- **AND** each output item's `pairedItem` still names the input item it came from
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAStepThatFansOutIsFollowedByOneCallPerItem

#### Scenario: A step returning no items ends that branch's data

- **GIVEN** a two-step flow whose first step returns an empty list
- **WHEN** the flow runs
- **THEN** the second step receives an empty item list
- **AND** the run's final items are empty
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testAStepReturningNothingEndsThatBranchesData

#### Scenario: A run with no seed starts from one item built from the subject

- **GIVEN** a run started without explicit items
- **WHEN** the first step is dispatched
- **THEN** it receives exactly one well-formed item
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:FlowEngineTest::testARunSeedsExactlyOneItemFromTheSubject

### Requirement: A run cannot loop forever (REQ-FE-007)

The engine SHALL abort a run that fires more than 1000 transitions and SHALL
report it as `failed` with an explanatory error. Because a Petri net can
express cycles, a user-drawn loop can otherwise run indefinitely; a silent
truncation would report success for a flow that never finished.

#### Scenario: An unbounded loop is aborted and reported

- **GIVEN** a flow `a -> b -> a`
- **WHEN** it runs
- **THEN** the run ends `failed` with an error mentioning an unbounded loop

@e2e exclude engine execution is backend-only — covered by PHPUnit, not browser UI; the authoring surface is covered by CnGraphCanvas and its consumers

### Requirement: Any step can be gated per item by a condition

A step SHALL accept, beside its `onError` and outside its `config`, a
`condition` (a flow expression, checked per item) and a `conditionMode` that
the author MUST choose: `skip` (an item the condition does not hold for passes
through unchanged, and the node's own action does not run for it) or `drop`
(such an item is removed, as an inline filter). The engine SHALL apply it for
every node type, so no node needs a bespoke gate. The node SHALL receive only
the items the condition holds for, and SHALL NOT be called when the step
received items and none of them matched. Output provenance (`pairedItem`)
SHALL name the step's own input index.

Because a gate in a step's settings changes the item count without a box of
its own on the canvas, the step's own run-log entry SHALL always report the
accounting in both modes, also when nothing was gated out: a `condition`
report (`mode`, `in`, `matched`, `out`, and `unactioned` or `dropped`) and a
line such as "8 in, 8 out, 3 unactioned" or "8 in, 5 out, 3 dropped".

A step whose condition cannot be applied (a mode without a condition, a
condition without a mode or with another mode, a fixed value, an invalid
expression) SHALL be refused by the preflight when the flow is saved, and
SHALL fail the step rather than run the node on every item when it reaches a
run anyway. Source: integriq#1969.

#### Scenario: Skip mode runs the node on the matching items only

- **GIVEN** a step with `condition` "status is new" and `conditionMode: skip`
- **WHEN** it receives 4 items of which 2 are new
- **THEN** the node runs on the 2 new items, the 2 others pass through
  unchanged, the step returns 4 items
- **AND** the step's log entry reads "4 in, 4 out, 2 unactioned"
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:RegistryStepDispatcherStepConditionTest::testSkipRunsTheNodeOnMatchesAndPassesTheRestThroughUnchanged

#### Scenario: Drop mode removes the other items inline

- **GIVEN** the same step with `conditionMode: drop`
- **WHEN** it receives the same 4 items
- **THEN** the step returns the node's output for the 2 new items only
- **AND** the step's log entry reads "4 in, 2 out, 2 dropped"
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:RegistryStepDispatcherStepConditionTest::testDropRemovesTheItemsTheConditionDoesNotHoldFor

#### Scenario: A condition without a mode is refused at save

- **GIVEN** a flow whose step has a `condition` and no `conditionMode`
- **WHEN** the flow is saved
- **THEN** the preflight refuses it with reason `step-condition-invalid`

@e2e exclude engine behaviour with no screen of its own; asserted by phpunit:RegistryStepDispatcherStepConditionTest and FlowNodePreflightStepConditionTest::testAConditionWithoutAModeIsRefused

### Requirement: A code step runs authored JavaScript outside Nextcloud

The engine SHALL offer a node `openregister.code` that runs authored
JavaScript on the step's items in the `flow-code-runner` ExApp and never in
the Nextcloud process. The node SHALL enforce its `timeoutMs` and `memoryMb`
limits, capped by the instance ceiling, and SHALL give the code network access
only to the hosts listed in `egress`.

#### Scenario: a developer reshapes items with a code step

- **GIVEN** an administrator with `flow.code` and an instance with `flow-code-runner` installed
- **WHEN** the administrator publishes a flow with an `openregister.code` step in `perItem` mode whose source upper-cases `json.naam`, and runs it on two items
- **THEN** the step returns two items with `naam` upper-cased
- **AND** the run trace for the step records the source, its hash, the items in and the items out
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/CodeNodeTest.php::testItSendsTheJsonOfEachItemWithTheLimitsAndPairsTheAnswers and tests/Unit/Service/Flow/Nodes/CodeNodeRunnerAndRightTest.php::testTheStepReportRecordsTheSourceItsHashAndTheRunnersLogs (phpunit)

#### Scenario: code that runs too long is stopped

- **GIVEN** the same flow with `timeoutMs: 1000` and a source that loops forever
- **WHEN** the flow runs
- **THEN** the step fails with a timeout after about one second and the edge's `onError` policy decides what happens next
- @e2e exclude covered by exapps/flow-code-runner/test/run.test.js 'stops code that runs too long' and 'stops an awaited promise that never settles at the timeout' (node --test; the runner ends the isolate at timeoutMs and answers the step as failed)

#### Scenario: code cannot reach an undeclared host

- **GIVEN** a code step with an empty `egress` list whose source calls `fetch("https://example.org")`
- **WHEN** the flow runs
- **THEN** the step fails with a message that network access is not declared, and no request leaves the runner
- @e2e exclude covered by exapps/flow-code-runner/test/run.test.js 'refuses a fetch to a host the step does not declare' (node --test) and exapps/flow-code-runner/test/egress.test.js 'refuses a host outside the egress, comparing in lower case' (node --test)

### Requirement: Without the runner the code step is hidden and refused

The node catalogue SHALL NOT offer `openregister.code` when the runner does
not answer its health check. Publishing or running a flow that contains the
node without the runner SHALL be refused with a message naming
`flow-code-runner`. Adding or changing a code step SHALL require the
`flow.code` right.

#### Scenario: an instance without the runner

- **GIVEN** an instance without `flow-code-runner`
- **WHEN** a maker opens the node catalogue through `GET /api/flow/node-catalog`
- **THEN** `openregister.code` is not listed
- **AND** publishing an imported flow that contains it is refused naming `flow-code-runner`
- @e2e exclude {API contract; covered by the preflight unit test in task 2.3}

#### Scenario: a maker without the right cannot add code

- **GIVEN** a maker with `flow.edit` but without `flow.code`
- **WHEN** the maker saves a flow that adds an `openregister.code` step through `PUT /api/flows/{id}`
- **THEN** the save is refused with 403 naming `flow.code`
- @e2e exclude {API contract; covered by FlowControllerTest in task 2.4}

### Requirement: A maker tries a code step on sample items

OpenRegister SHALL offer `POST /api/flow-code/test`, which runs authored code
once in the runner on sample items the caller posts, outside any flow, and
answers with the items the code returned and the runner's log lines. It SHALL
apply the code node's own validation and the instance ceilings, SHALL give the
code no egress, and SHALL NOT store a run or write anything. It SHALL require
the `flow.code` right, answer 503 naming `flow-code-runner` when the runner is
absent, and answer 422 with the runner's log lines when the code fails. A leaf
app composing a code step (buildiq's script step) tests a script through this
route before it is saved into a flow.

#### Scenario: a maker tries a script before saving it

- **GIVEN** a maker holding `flow.code` and a running `flow-code-runner`
- **WHEN** the maker posts code that upper-cases `postcode` with the sample item `{"postcode": "1234ab"}`
- **THEN** the answer is 200 with the item `{"postcode": "1234AB"}` and the runner's log lines
- **AND** no flow run is stored
- @e2e exclude {API contract; covered by FlowCodeTestControllerTest in task 2.5; the live proof is task 3.1}

#### Scenario: a caller without the right or without the runner

- **GIVEN** a caller without `flow.code`, or an instance without `flow-code-runner`
- **WHEN** they post code to `POST /api/flow-code/test`
- **THEN** the answer is 403 naming `flow.code`, or 503 naming `flow-code-runner`, and nothing runs
- @e2e exclude {API contract; covered by FlowCodeTestControllerTest in task 2.5}

### Requirement: A flow is found in an organisation without a session

OpenRegister SHALL offer background callers (occ, cron, a scheduled flow) a lookup of one flow by uuid within an organisation the caller names, that needs no session. It SHALL answer the flow only when the flow belongs to that organisation, and SHALL answer "No such flow" for a missing flow and for a flow of another organisation alike.

#### Scenario: a scheduled caller finds its flow
- **GIVEN** a flow of organisation `org-a` and no session
- **WHEN** the flow is looked up in `org-a`
- **THEN** the flow SHALL be answered
- @e2e exclude {service lookup for background callers, no screen; covered by FlowOrganisationLookupTest}

#### Scenario: another organisation's flow
- **GIVEN** the same flow
- **WHEN** it is looked up in `org-b`
- **THEN** the answer SHALL be "No such flow"
- @e2e exclude {service lookup for background callers, no screen; covered by FlowOrganisationLookupTest}

#### Scenario: a missing flow
- **WHEN** a uuid that names no flow is looked up
- **THEN** the answer SHALL be "No such flow"
- @e2e exclude {service lookup for background callers, no screen; covered by FlowOrganisationLookupTest}
