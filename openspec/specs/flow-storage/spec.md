# flow-storage Specification

## Purpose
How flow definitions are held and owned: adopting a flow (taking ownership of one an app or another owner shipped) is a deliberate act bound to the caller, never a side effect of reading or running it.

## Requirements

### Requirement: Adopting a flow is a deliberate, caller-bound act

The system SHALL provide an explicit adoption action
(`POST /api/flows/{id}/adopt`) that sets a flow's `owner` to the CALLING
user's uid. The new owner SHALL NEVER be taken from the request body or any
other caller-chosen value. The action SHALL require the `flow.update` right
and SHALL be organisation-scoped the way every per-flow action is: a flow of
another organisation answers the same not-found a missing flow does.

A flow whose `owner` is already another user SHALL be refused with a
machine-readable reason rather than taken over — adoption re-points whose
identity existing subscriptions run as, which must never happen silently.
Adopting a flow one already owns SHALL succeed without a write.

Adoption SHALL NOT change `enabled`. A shipped flow becomes dispatchable only
when it has been both adopted and enabled, as two separate acts.

Every successful adoption SHALL be audited with the flow, the adopter and the
previous owner.

#### Scenario: The caller becomes the owner

- **GIVEN** an imported flow with `owner=null`
- **WHEN** an authorized user posts to its adopt action, whatever the body
  carries
- **THEN** the stored flow's `owner` MUST be that user's uid, and the
  adoption MUST be audited
  and `FlowAdoptionTest` (service)
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\FlowControllerTest::testAdoptSetsTheCallerAsOwner, Service\Flow\FlowAdoptionTest::testAdoptSetsTheCallerAsOwner and Service\Flow\FlowAdoptionTest::testTheAdoptionIsAudited

#### Scenario: Adoption is not a takeover

- **GIVEN** a flow owned by another user
- **WHEN** a caller posts to its adopt action
- **THEN** the request MUST be refused with reason `already-owned` and the
  owner MUST be unchanged
- @e2e exclude covered by tests/Unit/Service/Flow/FlowAdoptionTest.php::testAdoptionIsNotATakeover (phpunit)

#### Scenario: An adopted and enabled flow dispatches

- **GIVEN** an imported flow that has been adopted and then enabled
- **WHEN** its trigger fires
- **THEN** the flow MUST be dispatchable — the ownerless refusal no longer
  applies
- @e2e exclude engine-internal dispatch check — covered by `FlowAdoptionTest`
  through `FlowLocator`

#### Scenario: An anonymous or unauthorized caller is refused

- **WHEN** a caller with no session, or without the `flow.update` right,
  posts to a flow's adopt action
- **THEN** the request MUST be refused (401 / 403) and no owner written
- @e2e exclude an HTTP contract (401/403) with no screen of its own; asserted by phpunit:Controller\FlowControllerTest::testAdoptRequiresASession (no session: 401, adopt never called) and phpunit:Controller\FlowControllerTest::testAdoptIsRefusedWithoutTheRight (right not held: 403, adopt never called)

### Requirement: Every non-exit node continues somewhere (REQ-FS-010)

A node is an **exit node** iff its step type is registered terminal (declared by
implementing `IFlowTerminalNode`, as `openregister.stop` does) or it carries
`exit: true`.

Every node that is not an exit node SHALL have at least one outgoing edge. A
non-exit node with no outgoing edge is a **dead end**.

A flow SHALL always either exit deliberately or report an error. Walking into a
dead end and stopping — which today ends the run with no failure recorded — is
neither, and is indistinguishable from completing successfully.

Terminality SHALL be resolved through the node registry rather than a hardcoded
list of type ids, so an app contributing its own terminal step is terminal
without an OpenRegister change.

#### Scenario: A dead end is a warning when saving

- **GIVEN** a flow with node `review` that has no outgoing edge and is not an exit node
- **WHEN** the flow is saved
- **THEN** the flow IS stored
- **AND** the response carries a warning naming `review`
- @e2e exclude the save's answer body with no screen of its own; asserted by phpunit:Controller\FlowControllerDeadEndSaveTest::testADeadEndIsStoredAndTheAnswerWarnsNamingTheNode (201, stored, warning names review) with the control testAnExitNodeSavesWithoutADeadEndWarning

#### Scenario: A dead end refuses to run

- **GIVEN** that same stored flow
- **WHEN** a run is requested
- **THEN** no run is created
- **AND** the flow's `status` is `error`
- **AND** `status_message` names `review`

#### Scenario: A stop node is a legitimate ending

- **GIVEN** a flow whose last node has type `openregister.stop`
- **WHEN** the flow is saved and run
- **THEN** no warning is raised and the run proceeds

#### Scenario: An explicitly declared exit is a legitimate ending

- **GIVEN** a flow whose last node carries `exit: true`
- **WHEN** the flow is saved and run
- **THEN** no warning is raised and the run proceeds

#### Scenario: A scheduled flow is refused on the same terms

- **GIVEN** a dead-ended flow whose trigger is a cron schedule
- **WHEN** the schedule fires
- **THEN** no run is created, and the flow's `status` is `error`
- **AND** the refusal is not limited to the manual-run endpoint
- @e2e exclude {no screen: the cron tick is the FlowScheduleService background job firing due flows, and the refusal is FlowRunVersionPin's server-side queue check, no page in src/ fires a schedule or shows its skip; asserted by FlowScheduleRefusalsGoldenTest::testADeadEndFlowIsSkippedAndReported and FlowDeadEndVerdictTest::testDeadEndsMarkTheFlowInError}

### Requirement: A flow carries its own status (REQ-FS-011)

A flow SHALL carry `status` (`ok` or `error`) and `status_message` describing
whether the flow can execute at all. This is distinct from any run's outcome.

`status` SHALL be set to `error` when a run is refused, and cleared when a run
is accepted. It SHALL NOT reuse the run lifecycle vocabulary
(`running | completed | stopped | dead_letter | suspended | failed`).

#### Scenario: A refused flow is distinguishable from a never-run flow

- **GIVEN** a flow refused for a dead end, which therefore has no runs at all
- **WHEN** it is listed
- **THEN** its `status` is `error` with a message
- **AND** a client reading only run history cannot mistake it for healthy
- @e2e exclude flow status with no screen of its own; asserted by phpunit:Service\Flow\FlowDeadEndVerdictTest::testDeadEndsMarkTheFlowInError (status error with the refusal's message, stored) and testNoDeadEndsClearAStaleError

### Requirement: A flow carries its last run (REQ-FS-012)

A flow SHALL carry `lastRunUuid`, `lastRunStatus`, `lastRunMessage` and
`lastRunAt`, written when a run reaches a terminal state, so a list or an editor
can show the last outcome without querying the runs table.

These fields SHALL be nullable with no backfill: a flow that has never run
correctly has no last run.

#### Scenario: A finished run is recorded on the flow

- **WHEN** a run of a flow reaches a terminal state
- **THEN** the flow's `lastRunUuid`, `lastRunStatus`, `lastRunMessage` and
  `lastRunAt` describe that run

#### Scenario: A queued run is not yet the last run

- **WHEN** a run is created but has not reached a terminal state
- **THEN** the flow's last-run fields still describe the previous run, if any
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowRunServiceLastRunTest::testANonTerminalRunDoesNotOverwriteTheLastRun

#### Scenario: A flow that has never run reports no last run

- **GIVEN** a newly created flow
- **WHEN** it is read
- **THEN** its last-run fields are null

### Requirement: Stored flows migrate to the action-node shape (REQ-FS-013)

> **Historical: performed by hand, no migration code (amended 11 Dec 2026).**
> REQ-FS-013, REQ-FS-014 and REQ-FS-015 record how the stored flows were moved
> from behaviour-on-edges to behaviour-on-nodes. The archived change
> `2026-12-07-or-flow-migrate-definitions` decided (4 Aug 2026) to do this by
> hand: 14 flows on one instance, each converted with the rules below, validated
> against `POST /api/flow/validate` and diffed against its original. OpenRegister
> ships no migration command or repair step, so these scenarios describe that
> procedure and are not asserted by any test. The engine still refuses a
> pre-inversion flow (an edge with a non-empty `type`), so an unconverted flow
> fails loudly rather than running. If another instance turns up with
> pre-inversion flows, revisit the decision and write the migration as code
> against these rules.

Every stored flow SHALL be converted from behaviour-on-edges to
behaviour-on-nodes by the graph dual: each old edge becomes a node carrying its
`type` and `config`, and two nodes are connected wherever their old edges met at
a place. The old place's id and name SHALL be preserved as the connecting edge's
title.

The conversion SHALL preserve the step sequence, splits, merges and initial
positions of the original document.

#### Scenario: A split survives the migration

- **GIVEN** an old edge `{ id: 'work-gate', from: 'listed', to: ['work', 'idle'] }`
- **WHEN** the flow is migrated
- **THEN** node `work-gate` carries that edge's type and config
- **AND** it has one outgoing edge per step that left `work` and `idle`
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: A merge survives the migration

- **GIVEN** three old edges all ending at place `done`
- **WHEN** the flow is migrated
- **THEN** the three corresponding nodes each have an edge to the same successor
- **AND** that successor runs when any one of them completes
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: A place's label becomes the line's label

- **GIVEN** an old place `{ id: 'staged', name: 'Stage finished' }`
- **WHEN** the flow is migrated
- **THEN** the edge that replaces it carries `Stage finished` as its title
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

### Requirement: A non-terminal sink is marked as an explicit exit (REQ-FS-014)

After conversion, a node with no outgoing edge whose step type is not registered
terminal SHALL be marked `exit: true`.

This asserts only what the source document already meant — the place had no
outgoing edge, so the flow ended there — and prevents the migration from
producing flows that the connectivity rule would refuse.

#### Scenario: A non-terminal ending is made explicit

- **GIVEN** an old flow ending with an `openregister.set-fields` step into a
  place with no outgoing edges
- **WHEN** the flow is migrated
- **THEN** that node carries `exit: true`
- **AND** the migrated flow is not refused as a dead end
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: A stop step needs no mark

- **GIVEN** an old flow ending with an `openregister.stop` step
- **WHEN** the flow is migrated
- **THEN** that node is not marked `exit: true`, being registered terminal already
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

### Requirement: The migration sees every flow and is idempotent (REQ-FS-015)

The migration SHALL read flows WITHOUT organisation or owner scoping, SHALL skip
flows already in the new shape, and SHALL report how many flows it inspected,
migrated and skipped.

A flow is pre-inversion iff any of its edges carries a non-empty `type` — the
same predicate the engine refuses on, so the two cannot disagree about what
needs migrating.

#### Scenario: A flow in another organisation is migrated

- **GIVEN** a flow whose organisation differs from every other flow's
- **WHEN** the migration runs
- **THEN** it is migrated
- **AND** the reported count includes it
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: Running twice changes nothing

- **WHEN** the migration runs a second time
- **THEN** no flow is modified, and the report says every flow was already migrated
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: In-flight runs stop the migration

- **GIVEN** a run in `running` or `suspended` state
- **WHEN** the migration runs
- **THEN** it refuses and names those runs
- **AND** no flow is modified
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}

#### Scenario: Seeing nothing is distinguishable from having nothing to do

- **WHEN** the migration cannot read any flows
- **THEN** its report distinguishes that from having found only migrated flows
- @e2e exclude {historical: the hand migration of or-flow-migrate-definitions, no code ships it; see the note under REQ-FS-013}
