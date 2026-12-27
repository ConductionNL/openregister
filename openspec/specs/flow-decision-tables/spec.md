# flow-decision-tables Specification

## Purpose
One step type that evaluates a decision table inside a flow: rules in the
graph, evaluated by the engine's shared evaluator, with the outputs written
onto the items so downstream nodes can route on them. Rule steps are the
engine's; human decisions stay with the user-task machinery and its
consumers.

## Requirements

### Requirement: A decision-table step evaluates its table against every item

The system SHALL provide a step node type `openregister.decision-table`. For each item, the node SHALL build the table's inputs from the item's record via `inputMapping` (same-name default), evaluate the table through the shared decision-table evaluator without re-implementing any of its behaviour, and write every output via `outputMapping` (same-name default). An item lacking a declared input SHALL fail with the evaluator's typed error. A firing with no items SHALL return no items.


#### Scenario: A dossiq table decides an item

- **GIVEN** a decision-table step carrying dossiq's LHS enforcement table
  (three string inputs, one output, UNIQUE)
- **WHEN** an item carrying `severity`, `behaviour` and `actorType` passes
  through
- **THEN** the item's record MUST carry the matched rule's `intervention`
- @e2e exclude engine-internal node behaviour, proven by the
  DecisionTableNode unit suite's dossiq fixture

#### Scenario: Mapped paths read and write nested fields

- **GIVEN** `inputMapping` pointing an input at `case.severity` and
  `outputMapping` pointing an output at `advies.maatregel`
- **WHEN** an item with a nested `case` record passes through
- **THEN** the input MUST be read from the nested path and the output MUST
  be written at the nested path, containers created as needed
- @e2e exclude engine-internal mapping semantics, covered by unit tests

#### Scenario: A missing input fails loudly

- **GIVEN** a table declaring input `severity` and an item without it
- **WHEN** the step fires
- **THEN** the step MUST fail with the evaluator's typed error
- **AND** the step MUST NOT evaluate the table as if the input were a
  wildcard
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testMissingInputFailsLoudlyEvenWithDefaults

### Requirement: The step is deterministic and never suspends

The node SHALL be a pure function of (item record, step configuration): no
I/O, no clock reads and no stored state in the evaluation path. Evaluating
the same item against the same configuration twice SHALL produce identical
outputs.

The node SHALL NOT suspend the run, create a task, or wait for anything.
Automated rule evaluation is a rule step; a decision needing a person is a
user task and belongs to that node type and its consumers.

#### Scenario: The same item decides the same way twice

- **GIVEN** any valid decision-table step and any item its table accepts
- **WHEN** the step fires twice over an identical item
- **THEN** both firings MUST produce identical records
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/DecisionTableNodeTest.php::testTheSameItemDecidesTheSameWayTwice (phpunit)

### Requirement: The table travels inline and is pinned with the flow

The step SHALL carry its decision table inline in the `table` configuration
key. The table is thereby part of the flow definition: versioning, pinning
and `x-openregister-flows` import apply to it exactly as they apply to any
other authored step configuration, with no additional machinery.

The system SHALL NOT resolve the table from live data at run time. Changing
a decision rule is changing the flow, and the flow's version history SHALL
record it as such.

#### Scenario: A pinned run keeps the rules it was published with

- **GIVEN** a published flow whose decision-table step carries version A of
  a table
- **WHEN** the draft's table is edited to version B without republishing
- **THEN** runs of the published flow MUST keep evaluating version A
- @e2e exclude follows from definition pinning, which flow-engine already
  specifies and tests; the table adds no new pinning surface

### Requirement: A table the evaluator cannot execute is refused at save

The node's configuration validation SHALL refuse at save or import, naming the offending part, a table the shared evaluator cannot execute: a missing table, an unknown hit policy, no input, output or rule, duplicate names, a rule with the wrong number of entries, or a cell the evaluator's own grammar cannot run (checked by the evaluator, not a parallel parser). It SHALL also refuse a mapping entry naming an undeclared input or output, a templated path and a non-string path.


#### Scenario: A malformed rule cell cannot be saved

- **GIVEN** a table whose rule cell reads `[5..` on a number column
- **WHEN** the flow is saved or imported
- **THEN** the save MUST be refused with a message naming the rule and the
  column
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testMalformedCellIsRefusedAtSave

#### Scenario: An unimplemented hit policy is refused by name

- **GIVEN** a table declaring hit policy `OUTPUT ORDER`
- **WHEN** the flow is saved or imported
- **THEN** the save MUST be refused with a message naming `OUTPUT ORDER`
  as not implemented
- @e2e exclude covered by tests/Unit/Service/Dmn/DecisionTableValidatorTest.php::testUnimplementedHitPolicyIsRefusedByName (phpunit)

#### Scenario: A mapping over an undeclared name is refused

- **GIVEN** an `outputMapping` entry for an output the table does not
  declare
- **WHEN** the flow is saved
- **THEN** the save MUST be refused: configuration the step ignores looks
  like behaviour and is not
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testMappingOverUndeclaredNameIsRefused

### Requirement: Hit policies are the shared evaluator's five, unchanged

The step SHALL support exactly the hit policies the shared evaluator
implements — UNIQUE, FIRST, PRIORITY, ANY and COLLECT — with the shared
evaluator's semantics, including UNIQUE refusing multiple matches, ANY
refusing disagreeing matches, PRIORITY taking the highest priority with
declaration order breaking ties, and COLLECT returning one list per output.

#### Scenario: COLLECT writes lists

- **GIVEN** a COLLECT table where two rules match an item
- **WHEN** the step fires
- **THEN** each mapped output field MUST hold a two-entry list in rule
  declaration order
- @e2e exclude policy semantics live in the shared evaluator; the node's
  pass-through is unit-tested per policy

#### Scenario: UNIQUE with two matches fails the step

- **GIVEN** a UNIQUE table where two rules match an item
- **WHEN** the step fires
- **THEN** the step MUST fail with the evaluator's `hit_policy_violation`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testUniqueViolationFailsTheStep

### Requirement: No-match takes the author's explicit default or fails loudly

When no rule matches under a single-winner policy, the step SHALL fail with
the evaluator's `no_rule_matched` error unless the configuration carries
`defaultOutputs`, in which case the step SHALL write those values instead
and mark the evaluation record as defaulted.

`defaultOutputs`, when present, SHALL be refused at save unless it provides
a value for every declared output. It SHALL also be refused on a COLLECT table.

#### Scenario: No match without defaults fails the step

- **GIVEN** a FIRST table none of whose rules match an item, and no
  `defaultOutputs`
- **WHEN** the step fires
- **THEN** the step MUST fail with `no_rule_matched`
- @e2e exclude no screen of its own; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testNoMatchWithoutDefaultsFailsLoudly

#### Scenario: No match with a complete default row decides the default

- **GIVEN** the same table with `defaultOutputs` covering every output
- **WHEN** the step fires
- **THEN** the item MUST carry the default values
- **AND** the evaluation record under `resultKey`, when configured, MUST
  say `defaulted: true` with no matched rule ids
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeTest::testNoMatchWithDefaultsDecidesTheDefault

### Requirement: The node describes its own form and writes an optional evaluation record

The node SHALL implement the config-form contract, describing at least the table, both mappings, `defaultOutputs` and
`resultKey`. All palette and form strings SHALL be translated, in sentence
case, without em-dashes.

When `resultKey` is configured, the node SHALL write the evaluation record
`{hitPolicy, matchedRuleIds, defaulted, tableName, tableKey}` at that
dotted path on each item. Without `resultKey` the node SHALL write only the mapped outputs.

#### Scenario: The palette serves the form

- **GIVEN** the node catalog endpoint
- **WHEN** the palette is fetched
- **THEN** `openregister.decision-table` MUST be present with a non-empty
  `configForm`
- @e2e exclude catalog plumbing is flow-node-config-forms' tested surface;
  the node's form content is unit-tested

### Requirement: A stored decision table is picked from the register

The decision-table node's form MUST offer the stored table as a select whose options are the tables in the
decision-tables register.

#### Scenario: Picking a table
- GIVEN the table "Welstandsgebieden Zuiddrecht" in the decision-tables register
- WHEN an author edits a decision table step
- THEN "Stored decision table" offers it in a list, and picking it stores its id

### Requirement: Named decision tables are stored in OpenRegister (REQ-SDT-01)

OpenRegister MUST ship a core register `decision-tables` with a schema `decision-table` carrying `key`, `name`, `hitPolicy`, `inputs`, `outputs` and `rules`, imported by a repair step, so any app can author a table once and any flow can use it.

#### Scenario: The register exists after an upgrade
- **GIVEN** an instance upgraded to this version
- **WHEN** the repair steps have run
- **THEN** the register `decision-tables` with schema `decision-table` MUST exist
- @e2e exclude a repair step run at upgrade has no screen; covered by ImportDecisionTableRegisterTest::testTheShippedDescriptorIsImported and RegisterImportStepsGoldenTest

### Requirement: A stored table the evaluator cannot run is refused at save (REQ-SDT-02)

Saving a `decision-table` object MUST be refused with error code `decision-table-invalid` when `DecisionTableValidator` reports a problem or another table already carries the same `key`. When that check cannot run, or whether the object is a decision table cannot be read, the save MUST be refused, never waved through. Objects of other schemas MUST NOT be affected. A bulk save MUST apply the same rules to each row and MUST NOT store two rows with the same `key`.

#### Scenario: A rule with too few input entries
- **GIVEN** a table whose rule has fewer input entries than the table has inputs
- **WHEN** it is saved
- **THEN** the save MUST be refused naming the problem
- @e2e exclude OpenRegister has no decision-table editor screen (src/ holds none; tables are saved over the objects API or DMN import), so the refusal is an API contract: covered by DecisionTableValidationListenerTest::testATableTheEngineCannotRunIsRefused

#### Scenario: A duplicate key
- **GIVEN** a stored table with key `parcel-carrier`
- **WHEN** a second table with key `parcel-carrier` is saved
- **THEN** the save MUST be refused naming the first table
- @e2e exclude no decision-table editor screen exists (tables are saved over the objects API); covered by DecisionTableValidationListenerTest::testASecondTableUnderTheSameKeyIsRefused

#### Scenario: A duplicate key in a bulk save
- **GIVEN** a stored table with key `parcel-carrier`
- **WHEN** a bulk save carries a second table with key `parcel-carrier`
- **THEN** that row MUST be reported invalid at its position and not written
- @e2e exclude a bulk save is an API call with no screen; covered by DecisionTableBulkGuardTest::testAKeyAnotherStoredTableCarriesRefusesTheRow and ::testSaveObjectsRefusesAClashingTableBeforeWriting

#### Scenario: A key that cannot be checked
- **GIVEN** a search for tables with the key that fails
- **WHEN** a table is saved
- **THEN** the save MUST be refused with `decision-table-invalid`, saying the key could not be checked
- @e2e exclude a failing key search cannot be provoked from a browser; covered by DecisionTableValidationListenerTest::testAKeyThatCannotBeCheckedRefusesTheSave

### Requirement: A table is resolved by key or id (REQ-SDT-03)

`DecisionTableStore::find()` MUST return the table whose `key` equals the reference, else the one whose uuid equals it. An unknown reference, a key carried by more than one table, or a stored table the evaluator cannot run MUST raise an error, never an empty or arbitrary table. `evaluate()` MUST run the resolved table through `DecisionTableEvaluator`.

#### Scenario: Unknown reference
- **WHEN** `find('nope')` is called and no table carries `nope`
- **THEN** it MUST raise an error naming `nope`
- @e2e exclude a PHP service call with no screen; covered by DecisionTableStoreTest::testAnUnknownReferenceIsRefusedNotAnsweredEmpty (the flow-side refusal is browser-tested by flow-decision-table-stored)

### Requirement: The flow step uses a stored table by reference (REQ-SDT-04)

The `openregister.decision-table` step MUST accept `tableRef` as an alternative to `table`. A configuration with both, or neither, MUST be refused at save. A `tableRef` that names no executable table MUST be refused when the flow is saved as an object, MUST be refused at publish (a draft through the flow API stays saveable), and MUST fail the step at run. The evaluation record MUST carry the stored table's key.

#### Scenario: A draft with an unknown table reference cannot be published
- **GIVEN** a draft flow with a step configured with `tableRef: nope`, and no stored table `nope`
- **WHEN** the draft is published
- **THEN** the publish MUST be refused with reason `blocking-findings`, naming the step
- **AND** the draft MUST stay saved as it was
- @e2e exclude a publish refusal with no screen of its own; asserted by phpunit:Service\Flow\FlowVersionPublishGoldenTest::testADraftWithAnUnknownTableReferenceIsRefusedAndStaysAsItWas (refused with blocking-findings naming step decide, no transaction and no version write, the draft head and the published version unchanged), phpunit:Service\Flow\FlowLifecycleGuardTest::testPublishingAGraphWithABlockingFindingIsRefused and phpunit:Service\Flow\Nodes\DecisionTableNodeStoredTableTest::testAnUnknownReferenceIsRefusedAtSave (the node rejects `tableRef: nope`, which the preflight reports as blocking)

#### Scenario: A flow decides with a stored table
- **GIVEN** a stored table with key `parcel-carrier`
- **AND** a step configured with `tableRef: parcel-carrier`
- **WHEN** the step runs on an item
- **THEN** the item MUST carry the table's outcome, as with an inline table
- @e2e exclude engine-internal step execution with no screen of its own; asserted by phpunit:Service\Flow\Nodes\DecisionTableNodeStoredTableTest::testAStepDecidesWithAStoredTable (a step with `tableRef: parcel-carrier` and a 7 kg parcel gives the item carrier `freight`, matched rule `heavy` and the table key)
