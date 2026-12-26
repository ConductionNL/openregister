# Delta: flow-engine

## ADDED Requirements

### Requirement: A run keeps a record its items share once, in its column and in memory
When two or more items on a run's places carry an equal large field value, as the items of an
`openregister.explode` step with `keepRecord` do, the engine SHALL store that value once in the run's
`placeItems` column, with each item's field referring to it, and SHALL hold it once in memory when the
run is read back. Every step SHALL read the same item values as when each item carried its own copy,
and a change to one item's field SHALL NOT change another item.

#### Scenario: A split of a large record does not multiply its memory between steps
- GIVEN a flow whose explode step splits a 700 KB record into 57 items with the default `keepRecord`
- WHEN the flow runs in a process with `memory_limit` 512M
- THEN peak memory across the step boundary stays within a small factor of one copy of the record, not 57 copies
- @e2e exclude {engine memory with no screen of its own; PHPUnit FlowRunSharedValuesTest measures the 57-part case}

#### Scenario: Existing flows behave the same
- GIVEN a shipped flow that uses explode with `keepRecord`
- WHEN it runs before and after the change
- THEN every later step reads the same item values
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit FlowRunSharedValuesTest and the flow unit suite}

#### Scenario: Packing never makes a stored run larger
- GIVEN a run whose items each hold an equal array whose JSON is shorter than `FlowRunSharedValues::MIN_STRING_BYTES`
- WHEN the run is written
- THEN the stored `placeItems` column holds that array in each item with no marker, and the column is not larger than without packing
- @e2e exclude {engine storage with no screen of its own; PHPUnit FlowRunSharedValuesTest::testASmallRepeatedArrayIsNotPacked}

#### Scenario: The step row of a firing carries no items
- GIVEN an explode step with `keepRecord` that fires
- WHEN the firing commit writes its step row
- THEN the row holds counts, a check id and the names of the produced keys only, so there is nothing in it to pack
- @e2e exclude {engine storage with no screen of its own; PHPUnit FlowRunSharedValuesTest::testTheStepRowOfAFiringCarriesNoItems}

### Requirement: Preflight points a step that keeps the whole record at `keep`
A flow node MAY implement `IFlowNodeConfigAdvice` to advise on a config it accepts. Preflight SHALL
report each advice line as a warning with reason `node-config-advice`, naming the step, and SHALL
NOT block a save on it. An explode step with the default `keepRecord` and no `keep` SHALL get advice
that names the `keep` option.

#### Scenario: Validation points to `keep` for a split that keeps the whole record
- GIVEN an explode step with the default `keepRecord`
- WHEN the flow is saved or validated
- THEN the validator reports a `node-config-advice` warning on that step naming the `keep` option, and the save is not blocked
- @e2e exclude {preflight report; PHPUnit ExplodeNodeConfigAdviceTest::testPreflightWarnsAndDoesNotBlock}
