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

### Requirement: A deleted flow keeps no trigger subscription

The trigger-index repair SHALL remove every trigger row whose flow no longer exists, before it derives the rows of the remaining flows, and SHALL leave the rows of every existing flow untouched. A failing sweep SHALL be reported and SHALL NOT stop the derivation.

#### Scenario: Rows of a deleted flow are swept on repair
- **GIVEN** trigger rows for a flow uuid that has no flow row
- **WHEN** `occ maintenance:repair` runs
- **THEN** those rows are removed and the output reports how many
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Repair\BackfillFlowTriggerIndexReportTest::testOrphanedTriggerRowsAreSweptBeforeTheFlowsAreRead

#### Scenario: Live flows keep their rows
- **GIVEN** trigger rows of flows that exist
- **WHEN** the sweep runs
- **THEN** only rows whose `flow_uuid` is not in the flows table are deleted
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\FlowTriggerMapperTest::testTheSweepDeletesOnlyRowsWhoseFlowIsGone

### Requirement: Only an app's configuration import publishes the flows it ships

A user-driven flow import (an upload, a paste or a package import, in the UI or the API) SHALL land every flow as a draft and SHALL NOT publish it. OpenRegister's own configuration import (`ConfigurationFlowTransfer`, which installs the flows an app ships in its register configuration, including a forced re-import) is the one exception: it SHALL keep publishing an imported flow through the validated publish path, so an app's automations are live after install. A flow the publish guard refuses SHALL stay a draft there too.

#### Scenario: An uploaded flow stays a draft
- **GIVEN** an administrator uploads a flow package
- **WHEN** the import completes
- **THEN** every imported flow is a disabled draft

#### Scenario: An app's shipped flow is live after install
- **GIVEN** an app whose register configuration ships a valid flow
- **WHEN** the configuration import installs it
- **THEN** the flow is published

#### Scenario: A shipped flow the guard refuses stays a draft
- **GIVEN** a shipped flow with a dead-end node
- **WHEN** the configuration import installs it
- **THEN** the flow stays a draft and the refusal is logged

### Requirement: A failed flow in an import leaves nothing behind

A flow import SHALL be applied per flow: each flow is reported with its own action, a flow that fails does not stop the others, and a flow that fails SHALL leave nothing written. When a changed graph on a published flow opens a new draft version and the save of that graph is refused, the new draft SHALL be rolled back with it.

#### Scenario: A refused save rolls its new draft back
- **GIVEN** an import that changes the graph of a published flow, and a save the flow service refuses
- **WHEN** the import runs
- **THEN** that flow is reported `failed` with the reason, no draft version is left on it, and the other flows of the package are still imported
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowPortabilityTest::testARefusedSaveFailsOnlyThatFlowAndTheRestStillImport (and ::testARefusedSaveRollsItsNewDraftBack for the rolled-back draft)
