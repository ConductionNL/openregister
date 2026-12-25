# flow-scheduled-trigger Specification

## Purpose
The schedule trigger finds its flows through the same resolver registry as every other trigger, so a flow contributed by an app's own store is scheduled like any other.

## Requirements

### Requirement: The scheduler finds scheduled flows in every app's store (REQ-SCH-003)

OpenRegister SHALL discover scheduled flows by asking the flow resolver
registry, not by reading one hard-coded store. Any app whose flow resolver also
implements `IScheduledFlowSource` SHALL contribute its scheduled flows, and a
flow that app owns SHALL fire on its cron exactly as one in OpenRegister's own
store does. A resolver that does not implement the interface SHALL be skipped,
and a source that throws SHALL be logged and skipped without stopping the rest of
the instance's schedule.

(Regression guard: the scheduler enumerated only the `flow_register`/
`flow_schema` pair. Flows contributed by an app — hermiq's `agentflow` objects,
including `hydra-sequencer`, `hydra-dispatch` and `hydra-lock-reaper` — were
invisible to it and could never fire. Event triggers had gone through the
resolvers since day one, so the same flow store worked for events and was dead
for schedules; the instance recorded zero runs with trigger `schedule` across
52,478 runs.)

#### Scenario: A scheduled flow owned by another app fires

- **GIVEN** an app whose flow resolver is also a scheduled-flow source
- **AND** that app owns an enabled flow with trigger `schedule` and a valid cron
- **WHEN** the schedule worker ticks and the flow is due
- **THEN** a run is queued for it with trigger `schedule`
- **AND** the scheduler hands down no acting identity: the schedule trigger
  node's `runAs` names who the run acts as, never the flow's owner (ADR-099)
- @e2e exclude {the schedule worker is a background job; CI cannot tick it from a browser and the run page shows nothing that tells a scheduled run's store apart. PHPUnit FlowScheduleServiceTest::testAFlowContributedByAnotherAppFires and ::testAScheduledRunIsNotAttributedToTheFlowsOwner}

#### Scenario: A resolver that owns no scheduled flows is not asked

- **GIVEN** a contributed resolver that does not implement the source interface
- **WHEN** the scheduler enumerates
- **THEN** it is skipped and contributes nothing
- @e2e exclude {scheduler enumeration with no screen; every app's flows now live in OpenRegister's one flow table, read by FlowLocator::scheduledFlows(), so there is no per-app source left to skip. PHPUnit FlowLocatorTest::testScheduledFlowsCarryTheirCronAndOwner}

#### Scenario: One broken source does not stop the schedule

- **GIVEN** two sources, the first of which throws
- **WHEN** the scheduler enumerates
- **THEN** the failure is logged and the second source's flows are still returned
- @e2e exclude {scheduler enumeration with no screen; PHPUnit FlowLocatorTest::testAStoreFailureYieldsNoFlowsRatherThanThrowing, FlowLocatorScheduleEdgeTest::testAStoreThatCannotListYieldsNoCandidates and FlowScheduleServiceTest::testAnUnattributedFlowDoesNotStopTheFlowsAfterIt}

### Requirement: The run/do-not-run decision stays in the scheduler (REQ-SCH-004)

A scheduled-flow source SHALL report candidates — including disabled ones, with
their `enabled` flag — and SHALL NOT decide which of them may run. OpenRegister
SHALL re-check `enabled`, re-check that the trigger is `schedule`, and re-parse
the cron before firing, so an app that filtered wrongly cannot cause a disabled
flow to run.

The same flow id reported by more than one source SHALL yield exactly one
candidate, first source winning — matching `resolveFlow()`'s precedence, and
preventing a duplicated id from firing the same flow twice in one tick, which the
no-overlap guard (openregister#2218) cannot catch because both fires precede
either run.

#### Scenario: A disabled flow reported by a source is not fired

- **GIVEN** a source that reports a flow with `enabled` false
- **WHEN** the schedule worker ticks
- **THEN** no run is queued for it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowScheduleServiceTest::testADisabledScheduleDoesNotFire

#### Scenario: A flow claimed by two sources fires once

- **GIVEN** two sources reporting the same flow id
- **WHEN** the scheduler enumerates
- **THEN** exactly one candidate is produced, from the first source
- @e2e exclude {scheduler enumeration with no screen; the flow table holds one row per flow uuid, so a flow is listed once. PHPUnit FlowLocatorTest::testScheduledFlowsCarryTheirCronAndOwner}

#### Scenario: The no-overlap guarantee is unchanged

- **GIVEN** a due flow, from any source, whose previous run is still active
- **WHEN** the schedule worker ticks
- **THEN** no run is queued and its last-fire marker is not advanced
- @e2e exclude scheduler with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\Flow\FlowScheduleServiceTest::testADueFlowIsSkippedWhileItsPreviousRunIsStillGoing and Service\Flow\FlowScheduleServiceTest::testSkippingDoesNotRecordAFireSoTheFlowStaysDue

and OpenRegisterFlowResolverTest, plus a live verification on the dev instance
(an `agentflow`-stored flow with a one-minute cron fired via `occ`, producing the
first `trigger='schedule'` run the instance has ever held, while a disabled
sibling produced none)

### Requirement: A scheduled flow's next run is readable without firing it (REQ-SCH-005)

The scheduler SHALL expose the next run of every enabled scheduled flow, keyed
by flow uuid, computed by the same rule that decides whether the flow is due:
the first cron occurrence after the flow's last fire, or after its last save
when it never fired, read in the trigger's timezone when it declares one. A
flow the scheduler has not seen yet SHALL read as the first occurrence after
the moment asked about. Reading SHALL NOT record a baseline or a fire and SHALL
NOT queue a run. A flow whose cron cannot be read SHALL be left out, and no
readable flow store SHALL yield an empty answer rather than an error.

#### Scenario: The next run follows the last fire

- **GIVEN** an enabled flow on `*/5 * * * *` that last fired at 09:58
- **WHEN** a caller reads the next runs at 10:00:30
- **THEN** the flow's next run is 10:00
- **AND** no run is queued and no last-fire marker changes
- @e2e exclude {server-side read on the scheduler service with no browser surface; PHPUnit FlowScheduleServiceTest::testTheNextRunIsReadWithoutFiringOrRecording}

#### Scenario: A flow never seen reads from now and stays unrecorded

- **GIVEN** an enabled hourly flow with neither a last fire nor a save time
- **WHEN** a caller reads the next runs at 10:00:30
- **THEN** the flow's next run is 11:00
- **AND** no baseline is recorded for it
- @e2e exclude {server-side read with no browser surface; PHPUnit FlowScheduleServiceTest::testTheNextRunIsReadWithoutFiringOrRecording (the unseen flow reads 11:00 and the store is unchanged)}

#### Scenario: A trigger timezone is honoured

- **GIVEN** an enabled flow on `0 7 * * *` whose trigger declares Europe/Amsterdam
- **WHEN** a caller reads the next runs on a summer day at 10:00 UTC
- **THEN** the flow's next run is 05:00 UTC the following day

@e2e exclude {server-side read on the scheduler service with no browser
surface. Verified by FlowScheduleServiceTest.}

### Requirement: A flow can run on a schedule (REQ-SCH-001)

OpenRegister SHALL run a flow whose `trigger` is `schedule` on the cadence of its
`cron` expression, driven by a background worker. A due flow SHALL have a run
queued with trigger `schedule`; the fire time SHALL be remembered so the flow is
not re-fired until its next occurrence. A flow that has never fired SHALL be
measured from when it was last saved, so it SHALL NOT fire before its first
occurrence after that save. A disabled flow, a non-schedule trigger,
and an invalid or missing cron SHALL NOT fire.

#### Scenario: A due scheduled flow fires

- **GIVEN** an enabled flow with trigger `schedule` and a valid cron
- **WHEN** the schedule worker ticks and the flow is due
- **THEN** a run is queued for it with trigger `schedule`
- @e2e exclude scheduler with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\Flow\FlowScheduleServiceTest::testADueScheduledFlowFiresAndRecordsTheFire

#### Scenario: A new scheduled flow waits for its first occurrence

- **GIVEN** an enabled flow with trigger `schedule` that has never fired, saved
  on 2 November with cron `0 6 2 12 *`
- **WHEN** the schedule worker ticks on 2 November
- **THEN** no run is queued for it
- **AND** a run is queued on the first tick after 06:00 on 2 December
- **AND** an occurrence that falls between the save and the first tick still fires
- @e2e exclude scheduler with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\Flow\FlowScheduleServiceTest::testANewFlowPlannedForALaterDateWaitsForThatDate and Service\Flow\FlowScheduleServiceTest::testANewFlowFiresOnItsDate and Service\Flow\FlowScheduleServiceTest::testAnOccurrenceBetweenTheSaveAndTheFirstTickFires

#### Scenario: A non-schedule flow is not fired by the worker

- **GIVEN** a flow with a cron but a non-schedule trigger
- **WHEN** the schedule worker ticks
- **THEN** no run is queued for it
- @e2e exclude scheduler with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\Flow\FlowScheduleServiceTest::testANonScheduleTriggerDoesNotFire

### Requirement: Trigger resolution scopes to the flow store correctly (REQ-SCH-002)

The flow resolver SHALL scope its object query with the register/schema filter
`ObjectService::findAll` expects, so that flows wired to an event are actually
found. (Regression guard: the wrong option key returned zero flows and silently
disabled every trigger.)

#### Scenario: Flows wired to an event are found

- **GIVEN** an enabled flow in the store wired to an event
- **WHEN** flows for that event are listed
- **THEN** the flow is returned
- @e2e exclude event-to-flow resolution is an internal lookup with no screen; covered by FlowLocatorTriggerCutoverTest::testAConvertedFlowFiresFromTheIndex (phpunit)

scheduled flow, tick the worker via occ, assert a schedule run) and
FlowScheduleServiceTest; the resolver fix is live-verified (scheduled + event
flows now match)
