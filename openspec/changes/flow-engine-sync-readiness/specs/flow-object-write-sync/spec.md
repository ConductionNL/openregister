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
- two date-times with a time of day compare as instants in UTC, at the precision of the stored value
  (a stored value in whole seconds ignores the fractional seconds a payload sends);
- for a property the schema types `array` or `object`, a JSON string compares as the list or object it
  encodes (a string that does not decode to one stays a string);
- two numbers compare by value within 1e-6;
- two lists of strings or integers compare as sets;
- maps compare key by key; any other list compares in order.

#### Scenario: what the store does to an object is no change

- **GIVEN** a stored object the store wrote back with empty fields dropped, tags reordered and a date-time in UTC
- **WHEN** the same payload is written again with `compare: semantic`
- **THEN** the item's outcome is `unchanged` and nothing is written
- @e2e exclude PHPUnit ObjectWriteCompareTest::testTheStoresOwnShapeIsNoChange

#### Scenario: a date-time in local time with milliseconds matches the stored one in whole UTC seconds

- **GIVEN** a stored date-time `2026-08-17T08:36:44+00:00`
- **WHEN** the payload writes `2026-08-17T10:36:44.245+02:00` with `compare: semantic`
- **THEN** the field is unchanged; a payload one second later is a change
- @e2e exclude PHPUnit ObjectWriteCompareTest::testADateTimeComparesAtTheStoredPrecision

#### Scenario: a JSON string equals the list it encodes for an array property

- **GIVEN** a schema property typed `array` whose stored value is a list
- **WHEN** the payload writes that list as a JSON string with `compare: semantic`
- **THEN** the field is unchanged; on a property typed `string` the same text is a change
- @e2e exclude PHPUnit ObjectWriteCompareTest::testAJsonStringEqualsTheStructureItEncodesForAStructuredProperty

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
  the rest of the payload is then written as a normal update. The whole update, the off-edge move and
  the write after it, SHALL run inside the same historic-import scope as a create, so a consuming app that
  asks `isKeepingStates()` on the update sees the import and does not stamp the edge as a decision made now.

When the import scope or the off-edge move is not available the step SHALL fail rather than write without it.
`keep`, `compare` and `lifecycle` SHALL be refused on a delete and in bulk mode.

#### Scenario: a mirrored state moves back

- **GIVEN** a stored object in `open` and a payload with `status: closed`, with `lifecycle: import`
- **WHEN** the step runs
- **THEN** the object is moved to `closed` off the transitions, with the flow run as the recorded reason
- @e2e exclude PHPUnit ObjectWriteNodeSyncTest::testLifecycleImportCreatesInTheImportScopeAndMovesAChangedStateOffTheEdges and testLifecycleImportWithoutTheImportScopeFailsLoudly

#### Scenario: an imported update runs in the historic-import scope

- **GIVEN** a stored object in `draft`, a payload with `status: approved`, `lifecycle: import`, and an app listener that reads `isKeepingStates()`
- **WHEN** the step updates the object
- **THEN** the listener sees the scope open during the off-edge move and the write, and closed again afterwards; an update without `lifecycle: import` runs outside it
- @e2e exclude PHPUnit ObjectWriteNodeSyncTest::testALifecycleImportUpdateRunsInTheImportScopeSoAnAppListenerSeesIt and testAnUpdateWithoutLifecycleImportRunsOutsideTheImportScope

### Requirement: The semantic compare reads only schema-declared fields (REQ-FESR-014)

`compare: semantic` SHALL compare only the payload fields the target schema declares. A key the schema
does not hold, and the identity a write matched on (`uuid`, `id`, `@self`), SHALL never count as a change.
A schema that declares no properties is open: every payload field is compared. An absent stored field
SHALL equal a null or empty payload value, and an empty payload value for a field with a schema `default`
SHALL compare as that default, because the store fills it in; otherwise every replace write to a schema
with defaults is "updated" on every run and never converges.

#### Scenario: a payload carrying its matched uuid converges

- **GIVEN** a stored object equal to the payload on every declared field, and a payload that also carries the `uuid` it matched on and an undeclared key
- **WHEN** the step runs with `compare: semantic`
- **THEN** the item's outcome is `unchanged`
- @e2e exclude PHPUnit ObjectWriteCompareTest::testOnlySchemaDeclaredFieldsAndNoIdentityKeyCount, testAbsentEqualsNullAndAnUpdateNamesItsChangedFields and testAnEmptyValueComparesAsTheSchemaDefault

### Requirement: Keep freezes a named field, readOnly or not (REQ-FESR-015)

A `keep.fields` entry SHALL be written back at its stored value on update, also when the target schema marks
it `readOnly`. Left out of a `replace: true` write, a generated identifier would read as cleared and the store
would refuse the write ("identifier is a generated identifier and cannot be changed"). Naming a field in
`keep.fields` is the author's statement that the stored value stands. `keep: {unmapped: true}` SHALL still
leave every readOnly field out (REQ-FESR-018): those are values the store derives, and re-sending a stale
derived value is refused.

#### Scenario: a frozen identifier survives a replace write

- **GIVEN** a schema with a readOnly, generated `identifier`, a stored object holding `BUDGET-79`, and a step with `replace: true` and `keep: {fields: [identifier]}`
- **WHEN** the step updates the object with a payload that carries another `identifier`
- **THEN** the write carries `identifier: BUDGET-79`, and the store accepts it as unchanged
- @e2e exclude PHPUnit ObjectWriteKeepTest::testANamedReadOnlyIdentifierIsWrittenBackAsStored

#### Scenario: unmapped never re-sends a derived field

- **GIVEN** a schema with a readOnly `isFinalStatus`, a stored object holding it, and `keep: {unmapped: true}` with a payload that does not carry it
- **WHEN** the step updates the object
- **THEN** the write carries no `isFinalStatus`, and the stored value stays
- @e2e exclude PHPUnit ObjectWriteKeepTest::testUnmappedLeavesAReadOnlyDerivedFieldOut

### Requirement: A would-update names the fields it changes (REQ-FESR-016)

An item whose outcome is `updated` SHALL carry, in its `_write` record, `changed`: the names of the declared
fields the payload changes, at most 20. A dry run can then be checked without diffing objects by hand.

#### Scenario: a dry run shows what an update changes

- **GIVEN** a stored object whose `title` differs from the payload, with `itemOutcomes: true`
- **WHEN** the step runs
- **THEN** the item's `_write` is `{outcome: updated, changed: [title], ...}`
- @e2e exclude PHPUnit ObjectWriteCompareTest::testAbsentEqualsNullAndAnUpdateNamesItsChangedFields

### Requirement: A refused write is a failed item, not a failed run (REQ-FESR-017)

A sync step (`itemOutcomes: true`) that sets no `onError` of its own SHALL treat a write the store refuses
as a failed item: the item carries `_write.outcome: failed` and the reason, it counts as `failed`, and the
next item is written. An explicit `onError: stop` keeps the step fail-fast. A step without `itemOutcomes`
keeps the engine's default: it continues only under `onError: continue`.

#### Scenario: one refused case does not stop a backfill

- **GIVEN** a sync step with `itemOutcomes: true` and no `onError`, and items of which one is refused by the app's rules
- **WHEN** the step runs
- **THEN** that item is a failed item with its reason, and every other item is written
- @e2e exclude PHPUnit ObjectWriteSyncContinueTest::testASyncStepContinuesUnlessItIsExplicitlyFailFast and testAPlainWriteContinuesOnlyUnderContinue

### Requirement: Keep can hold every field the mapping does not own (REQ-FESR-018)

`keep: {unmapped: true}` SHALL write back, on update, every stored field the mapped payload does not carry,
as stored, when the schema declares it and does not mark it readOnly; never the identity keys. With
`replace: true` the write then clears only the fields the mapping owns, so a package needs no long keep
list that goes stale when the app adds a property. A non-boolean `unmapped` SHALL be refused.

#### Scenario: a replace write leaves the app's own fields alone

- **GIVEN** a stored object with `title`, `notes` and `owner`, a payload with only `title`, and `keep: {unmapped: true}`
- **WHEN** the step updates the object
- **THEN** the write carries the new `title` and the stored `notes` and `owner`
- @e2e exclude PHPUnit ObjectWriteKeepTest::testUnmappedKeepsEveryFieldTheMappingDoesNotOwn


### Requirement: Object-write passes transient transition inputs to the app's lifecycle actions (REQ-FESR-019)

object-write SHALL accept `inputs`, a mapping shaped like `fields` whose values are templated against the
item. On an update (with `lifecycle: validate` or `import`), the resolved inputs SHALL reach the lifecycle
actions of the transition that update makes, as keys of the payload those actions read (the way a
transition's declared `inputs` reach them), and SHALL NOT be stored, compared or counted as a change. An
input the item does not resolve is omitted. A key the stored object already carries is not overridden. An
app's own rules stay in force: an action that requires an input still refuses a move that lacks it. When
this OpenRegister cannot carry transient inputs, a step that has some SHALL fail rather than write without
them. `inputs` SHALL be an object, and SHALL be refused on a delete and in bulk mode. A create runs no
transition actions, so a create carries no inputs.

#### Scenario: an imported closing move carries the result the app asks for

- **GIVEN** a stored case in `open`, a lifecycle whose `open -> closed` transition runs an action that refuses
  to close without a `resultType` input, and a step with `lifecycle: import` and `inputs: {resultType: "{{result}}"}`
- **WHEN** the step writes an item with `status: closed` and `result: granted`
- **THEN** the action reads `resultType: granted`, the case closes, and `resultType` is not stored
- @e2e exclude PHPUnit LifecycleTransientInputsTest::testAHeldInputReachesTheActionAndIsNotSaved and ObjectWriteNodeSyncTest::testInputsReachTheOffEdgeMoveOfALifecycleImport

#### Scenario: an input the action does not consume is never stored

- **GIVEN** a held input `note` and a transition whose actions leave it in the payload
- **WHEN** the update is saved
- **THEN** the saved object has no `note`
- @e2e exclude PHPUnit LifecycleTransientInputsTest::testAnUnconsumedInputIsNeverSaved
