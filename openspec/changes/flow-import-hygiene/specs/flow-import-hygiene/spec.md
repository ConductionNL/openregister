# flow-import-hygiene

## ADDED Requirements

### Requirement: A repair never publishes a disabled flow

The flow-version back-fill SHALL publish version 1 only for an enabled flow that has no version row. A disabled flow without a version row SHALL keep its lifecycle state.

#### Scenario: An imported draft survives a repair
- **GIVEN** a flow imported as a disabled draft, with no version row
- **WHEN** `occ maintenance:repair` runs
- **THEN** the flow is still a draft and no version row is inserted
- @e2e exclude {an occ repair step, no screen of its own; asserted by phpunit:Repair\BackfillFlowVersionsBehaviourTest::testADisabledDraftFlowIsNeverPublished}

#### Scenario: A live pre-versioning flow is still published
- **GIVEN** an enabled flow with no version row
- **WHEN** the repair runs
- **THEN** it gets a published version 1 and its in-flight runs are pinned to it
- @e2e exclude {an occ repair step, no screen of its own; asserted by phpunit:Repair\BackfillFlowVersionsBehaviourTest::testPublishesVersionOneWithTheFlowsOwnershipAndPinsItsRuns}

### Requirement: ignoreWritesFrom accepts a slug

An object trigger's `ignoreWritesFrom` entry SHALL name a flow by uuid or by slug. A slug SHALL be resolved in the organisation and app of the flow that holds the trigger.

#### Scenario: A sibling flow listed by slug does not start the trigger
- **GIVEN** a flow whose object trigger lists `issue-sync` in `ignoreWritesFrom`
- **AND** the flow `issue-sync` in the same organisation writes an object
- **WHEN** the trigger fires for that write
- **THEN** the flow does not start
- @e2e exclude {trigger matching at write time, no screen of its own; asserted by phpunit:Service\Flow\FlowTriggerFilterTest::testIgnoreWritesFromResolvesASlugFromTheHolderFlow}

#### Scenario: A uuid matches without a lookup
- **GIVEN** a trigger that lists a flow's uuid in `ignoreWritesFrom`, in any letter case
- **WHEN** that flow writes an object
- **THEN** the flow does not start, without reading any flow
- @e2e exclude {trigger matching at write time, no screen of its own; asserted by phpunit:Service\Flow\FlowTriggerFilterTest::testIgnoreWritesFromMatchesTheWriterByUuid (the filter has no locator, so no flow is read)}

### Requirement: A disabled flow may carry a webhook trigger without runAs

A webhook trigger on a disabled flow SHALL be accepted with an empty `runAs`; every other check of the trigger SHALL still run. Enabling the flow SHALL validate the trigger in full.

#### Scenario: A package's webhook flow imports as a disabled draft
- **GIVEN** a flow package whose webhook trigger has no `runAs`
- **WHEN** it is imported
- **THEN** the flow is stored disabled, as a draft

#### Scenario: Enabling needs the acting identity
- **GIVEN** that imported flow
- **WHEN** an administrator enables it without naming `runAs`
- **THEN** the save is refused with the message that the trigger must carry a `runAs`
