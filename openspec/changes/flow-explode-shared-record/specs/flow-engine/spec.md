# Delta: flow-engine

## ADDED Requirements

### Requirement: An explode step stores its kept source record once per source item
When an `openregister.explode` step keeps the source record (`keepRecord` not `false`), the engine
SHALL store that record once per source item for the run and SHALL NOT store a full copy on every
item it produced. Before a later step runs, the engine SHALL lay the stored record under each item
that refers to it, with the item's own fields winning, so every later step reads the same values
as when each item carried its own copy.

#### Scenario: A split of a large record does not multiply its memory between steps
- GIVEN a flow whose explode step splits a 700 KB record into 57 items with the default `keepRecord`
- WHEN the flow runs in a process with `memory_limit` 512M
- THEN peak memory across the step boundary stays within a small factor of one copy of the record, not 57 copies
- @e2e exclude {engine memory with no screen of its own; PHPUnit memory measurement around the firing commit}

#### Scenario: Existing flows behave the same
- GIVEN a shipped flow that uses explode with `keepRecord`
- WHEN it runs before and after the change
- THEN every later step reads the same item values
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit}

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
