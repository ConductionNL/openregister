# Delta: flow-engine

## ADDED Requirements

### Requirement: An object-read step can read one page per repeat pass

An `openregister.object-read` step with `paged: true` SHALL start its read at `iteration.index * limit`
when the item it runs for carries the repeat step's `iteration.index`. Without `paged`, or without an
iteration index, it MUST start at the first object. `paged` MUST be a boolean; any other value is
refused when the flow is validated.

#### Scenario: Pass n reads the n-th page

- **GIVEN** an object-read step with `paged: true` and `limit: 100` inside a repeat step
- **WHEN** the repeat runs pass 7
- **THEN** the step reads 100 objects starting at offset 700
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testAPagedReadStartsAtItsPass (phpunit)

#### Scenario: A read outside a repeat step is unchanged

- **GIVEN** an object-read step with `paged: true` whose item carries no iteration
- **WHEN** it runs
- **THEN** it reads from the first object
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testAnUnpagedReadIgnoresThePass (phpunit)

#### Scenario: A reconcile over 50,000 objects holds one page at a time

- **GIVEN** 50,000 stored objects and a paged object-read with `limit: 100` and `fanOut: true`
- **WHEN** a repeat step runs it pass by pass until a page comes back empty
- **THEN** each pass reads one page of at most 100 objects, and all 50,000 are read across 501 passes
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/ObjectReadNodeTest.php::testFiftyThousandObjectsAreReadOnePageAtATime (phpunit)
