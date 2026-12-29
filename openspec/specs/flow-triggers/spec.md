# flow-triggers Specification

## Purpose
How events start flows: resolvers contributed by the apps that store flows, a queued run per wired flow, and a worker that executes it.

## Requirements

### Requirement: Flows and subjects are resolved through contributed resolvers (REQ-FT-001)

The engine SHALL NOT hard-code where flows are stored. An app that owns flows
SHALL contribute an `IFlowResolver` through `RegisterFlowResolversEvent`. The
registry SHALL ask each resolver in turn and take the first non-null answer.

A resolver that throws SHALL NOT stop the others from being asked.

#### Scenario: A flow resolves from its owning resolver

- **GIVEN** two resolvers, each owning a different flow
- **WHEN** a flow id is resolved
- **THEN** the owning resolver's document is returned, and an unknown id is null
- @e2e exclude {which store answers a flow id is engine wiring with no screen; PHPUnit FlowLocatorTest::testResolveFlowReturnsTheDocument and ::testAMissingFlowResolvesToNull}

#### Scenario: A throwing resolver does not block the rest

- **GIVEN** a resolver that throws and one that answers
- **WHEN** flows are listed for an event
- **THEN** the answering resolver's flows are still returned
- @e2e exclude {a store that throws while listing an event's flows needs an injected failure no browser can cause; PHPUnit FlowLocatorTest::testAStoreFailureYieldsNoFlowsRatherThanThrowing}

### Requirement: The worker executes a queued run (REQ-FT-002)

`FlowRunWorker` SHALL resolve a run's flow and subject and execute it. A flow no
resolver owns SHALL fail the run with a clear reason, not loop; a named subject
that no longer exists SHALL fail it likewise; a run with no subject SHALL still
receive a marking carrier so it can execute.

#### Scenario: A run whose flow no resolver owns fails with a reason

- **GIVEN** a queued run whose flow id no resolver claims
- **WHEN** the worker picks it up
- **THEN** the run is failed with a reason that names the missing flow
- **AND** it is not picked up again
- @e2e exclude {the background worker has no screen of its own; asserted by phpunit:Service\Flow\FlowRunAdvancerResolutionGoldenTest::testAMissingFlowFailsTheRun (on both worker entries the run is stored as failed with the reason 'No app provides flow "f1"', and nothing is walked; FlowRunMapper claims only queued runs, so it is not picked up again) and phpunit:Service\Flow\FlowRunPassResolverTest::testAFlowNoAppProvidesFailsTheRun}

#### Scenario: A run with no subject still executes

- **GIVEN** a queued run without a subject
- **WHEN** the worker picks it up
- **THEN** the flow runs on a marking carrier
- @e2e exclude {the background worker has no screen of its own; asserted by phpunit:Service\Flow\FlowRunAdvancerResolutionGoldenTest::testASubjectlessRunWalksOverABareHolder (on both worker entries a run without a subject is walked over an empty holder, and no object is resolved) and phpunit:Service\Flow\FlowRunPassResolverTest::testARunWithoutASubjectGetsAnEmptySubject}

### Requirement: An event queues a run for every wired flow (REQ-FT-003)

`FlowTriggerService::fire()` SHALL ask every resolver which flows are wired to
the event on the given register/schema, and queue one run each. It SHALL NOT
execute them — a trigger fires inside the dispatch of the action that caused it.

It SHALL NOT throw into the caller: a failure to queue must not break the user
action that fired the event.

Flow ids SHALL be de-duplicated across resolvers.

#### Scenario: Firing queues one run per wired flow

- **GIVEN** two flows wired to `object.created` on a register/schema
- **WHEN** the event fires
- **THEN** two runs are queued, none executed inline
- @e2e exclude {runs queued and not executed inline is a background-queue property a browser cannot observe before the worker takes them; PHPUnit FlowTriggerServiceTest::testFiringQueuesARunForEveryWiredFlow}

#### Scenario: A queue failure is swallowed

- **GIVEN** queueing throws
- **WHEN** the event fires
- **THEN** no exception escapes and zero runs are reported
- @e2e exclude {needs the job queue to throw, an injected failure no browser can cause; PHPUnit FlowTriggerServiceTest::testAQueueFailureIsSwallowed}

### Requirement: Object lifecycle is a native trigger (REQ-FT-004)

Object create, update and delete SHALL fire `object.created`, `object.updated`
and `object.deleted` triggers carrying the object's uuid, register and schema,
attributed to the acting user.

#### Scenario: Creating an object queues the flows wired to it

- **GIVEN** a flow wired to `object.created` on a register and schema
- **WHEN** a user creates an object in that schema
- **THEN** one run is queued carrying the object's uuid, register and schema
- **AND** the run is attributed to that user
- @e2e exclude {the run is queued by a listener and has no screen of its own; asserted by phpunit:Service\Flow\FlowTriggerIdSlugMatchTest::testCreatingAnObjectQueuesOneRunCarryingItAndItsCreator (one created object queues one run for the wired flow, with trigger object.created, the object's uuid, register and schema as its subject, and the signed-in user who created it)}

queue-to-execute check

### Requirement: Other apps contribute triggers to the event catalog

OpenRegister SHALL dispatch `RegisterFlowTriggersEvent` once per request when the
flow event catalog is first read. A listener SHALL add a trigger with
`addTrigger(id, label, group)`. `getCatalog()`, and so
`GET /api/flow/event-catalog`, SHALL list the contributed triggers after
OpenRegister's own, and `knownTriggerIds()` SHALL include their ids.

A contribution with an empty id, label or group, or with an id or legacy alias
the catalog already holds, SHALL be refused and logged; when two contributions
offer the same id the first SHALL win. A listener that throws SHALL be logged and
SHALL NOT remove the triggers added before it.

#### Scenario: A vault trigger shows in the palette

- **GIVEN** an app that adds `keepiq.share.granted` labelled "A share is granted" in group `Vault`
- **WHEN** the event catalog is read
- **THEN** the entry is listed after OpenRegister's own triggers
- **AND** `keepiq.share.granted` is a known trigger id
- @e2e exclude {needs another app (keepiq) contributing a trigger through its listener, which OpenRegister's own e2e stack does not install; PHPUnit EventCatalogContributedTriggersTest::testAContributedTriggerIsListedAfterTheOwnEntriesAndKnown; the palette drawing the catalogue is flow-palette-node-forms.spec.ts}

#### Scenario: A contribution cannot shadow a built-in trigger

- **GIVEN** an app that adds `object.created` and `created`
- **WHEN** the event catalog is read
- **THEN** both are refused and logged, and `object.created` keeps its own label
- @e2e exclude {needs a contributing app's listener that adds a built-in id; PHPUnit EventCatalogContributedTriggersTest::testABuiltInIdAnAliasAnEmptyFieldAndARepeatAreRefused}

#### Scenario: A failing contributor does not empty the catalog

- **GIVEN** one listener that adds a trigger and a second that throws
- **WHEN** the event catalog is read
- **THEN** the first listener's trigger is listed and the failure is logged
- @e2e exclude {needs a contributing listener that throws, an injected failure no browser can cause; PHPUnit EventCatalogContributedTriggersTest::testAThrowingListenerKeepsWhatCameBeforeItAndIsLogged}
