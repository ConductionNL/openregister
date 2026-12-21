# flow-object-write-sync Specification

## ADDED Requirements

### Requirement: Object-write keeps fields the target owns on update (REQ-FESR-010)

object-write SHALL accept `keep: {fields: [], propertiesByName: {path, names: []}, tagPrefixes: []}`. It
SHALL apply only on update, against the matched stored object:

- a kept top-level field takes the stored value, and stays absent when the stored object has none;
- in the list at `propertiesByName.path` (default `properties`), the mapped entries whose `name` is kept are
  replaced by the stored entries with that name;
- in `tags`, the mapped tags with a kept prefix are replaced by the stored tags with that prefix.

On a create the mapped fields SHALL be written as they are. A malformed rule SHALL be refused at save time.

#### Scenario: a frozen identifier survives a re-read

- **GIVEN** a stored case with `identifier: ZAAK-2026-0001` and a step with `keep.fields: [identifier]`
- **WHEN** the source record maps `identifier: AQ-12`
- **THEN** the update writes `identifier: ZAAK-2026-0001`
- @e2e exclude PHPUnit ObjectWriteKeepTest::testAFrozenIdentifierIsNeverOverwrittenOnUpdate and ObjectWriteNodeSyncTest::testSemanticCompareLeavesAnUnchangedObjectUnwrittenAndKeepHoldsTheFrozenIdentifier

#### Scenario: a published state stays published

- **GIVEN** a stored case tagged `publicatie:gepubliceerd` with a stored `publicatieStatus` property
- **WHEN** the mapping produces `publicatie:nog-niet` and `publicatieStatus: nog-niet`
- **THEN** the stored tag and property entry are written, and a second read changes nothing
- @e2e exclude PHPUnit ObjectWriteKeepTest::testAnUpdateKeepsThePublishedStateAndTheSecondReadChangesNothing

### Requirement: Object-write detects an unchanged object semantically (REQ-FESR-011)

object-write SHALL accept `compare: none | semantic` (default `none`). Under `semantic` a matched object
SHALL NOT be written when every field of the payload (after `keep`) equals the stored value, where:

- null, `''` and `[]` equal an absent value;
- two date-times with a time of day compare as instants;
- two numbers compare by value within 1e-6;
- two lists of strings or integers compare as sets;
- maps compare key by key; any other list compares in order.

#### Scenario: what the store does to an object is no change

- **GIVEN** a stored object the store wrote back with empty fields dropped, tags reordered and a date-time in UTC
- **WHEN** the same payload is written again with `compare: semantic`
- **THEN** the item's outcome is `unchanged` and nothing is written
- @e2e exclude PHPUnit ObjectWriteCompareTest::testTheStoresOwnShapeIsNoChange

### Requirement: Object-write reports an outcome per item and per step (REQ-FESR-012)

Every per-item write SHALL decide an outcome: `created`, `updated`, `unchanged`, `deleted`, `skipped` or
`failed`; an update where a keep rule held a stored value is also counted as `kept`. The step report SHALL
carry `outcomes` with a count per outcome. With `itemOutcomes: true` every output item SHALL carry
`_write: {outcome, uuid, error}` (and `kept: true` when a keep rule held a value). Without it the output items
are unchanged.

#### Scenario: outcomes of an upsert page

- **GIVEN** a page of one new, one changed and one unchanged record, with `compare: semantic` and `itemOutcomes: true`
- **WHEN** the step runs
- **THEN** the items carry `created`, `updated` and `unchanged`, and the report's `outcomes` counts one of each
- @e2e exclude PHPUnit ObjectWriteNodeSyncTest::testSemanticCompareLeavesAnUnchangedObjectUnwrittenAndKeepHoldsTheFrozenIdentifier and testAFailedItemCarriesItsOutcomeUnderContinue

### Requirement: Object-write can import a lifecycle state (REQ-FESR-013)

object-write SHALL accept `lifecycle: validate | import` (default `validate`). Under `import`:

- a create SHALL run inside OpenRegister's historic-import scope, so the object keeps the state it carries;
- an update whose payload changes the schema's lifecycle field SHALL first move the object to that state
  through the off-edge move, recorded with app `openregister` and the reason `Imported by flow <flow>, run <run>`;
  the rest of the payload is then written as a normal update.

When the import scope or the off-edge move is not available the step SHALL fail rather than write without it.
`keep`, `compare` and `lifecycle` SHALL be refused on a delete and in bulk mode.

#### Scenario: a mirrored state moves back

- **GIVEN** a stored object in `open` and a payload with `status: closed`, with `lifecycle: import`
- **WHEN** the step runs
- **THEN** the object is moved to `closed` off the transitions, with the flow run as the recorded reason
- @e2e exclude PHPUnit ObjectWriteNodeSyncTest::testLifecycleImportCreatesInTheImportScopeAndMovesAChangedStateOffTheEdges and testLifecycleImportWithoutTheImportScopeFailsLoudly
