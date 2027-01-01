---
status: done
---

# decision-table-dmn-interchange Specification

## Purpose
Decision tables stored in the `decision-tables` register leave OpenRegister as
DMN 1.3 XML and come back from it, and a case plan leaves as CMMN 1.1 XML (out
only). A table exported here and imported here is reproduced exactly; a file
from a DMN modeller is imported as far as the shared evaluator can run it, and
everything else is refused by name, never dropped.

## Requirements

### Requirement: A stored decision table exports to DMN 1.3 XML (REQ-DMNX-001)

`GET /api/decision-tables/{id}/dmn` SHALL return the table as a DMN 1.3 XML
document with one `decision` holding one `decisionTable`, validating against
the OMG DMN 1.3 XSD. The caller SHALL need read access to the table and
nothing more. The table's own JSON SHALL ride in `extensionElements` under an
`openregister` namespace, so a file exported here and imported here
reproduces the table exactly.

#### Scenario: A UNIQUE table exports and validates
- **GIVEN** a stored table with hit policy UNIQUE, two inputs and one output
- **WHEN** a user with read access requests its DMN export
- **THEN** the response MUST be DMN 1.3 XML with `hitPolicy="UNIQUE"`, two `input` and one `output` elements, one `rule` per stored rule
- **AND** it MUST validate against the DMN 1.3 XSD
- @e2e exclude covered by tests/Unit/Service/Dmn/Interchange/DmnExportSchemaTest.php::testAUniqueTableWithTwoInputsAndOneOutputExportsAndValidates (phpunit)

### Requirement: DMN import takes the subset the evaluator runs and refuses the rest by name (REQ-DMNX-002)

`POST /api/decision-tables/import/dmn` SHALL map a DMN 1.3 decision table
(hit policy, unary-test inputs, literal outputs, typed columns) to a stored
table that passes the same validator as a save. Any other construct SHALL be
refused with the element and the reason named, never dropped. The parser
SHALL NOT fetch over the network or resolve external entities.

#### Scenario: A round trip reproduces the table
- **GIVEN** a table exported by REQ-DMNX-001
- **WHEN** it is imported into an empty `decision-tables` register
- **THEN** the stored table MUST equal the original in key, name, hit policy, inputs, outputs and rules
- @e2e exclude covered by tests/Unit/Service/Dmn/Interchange/DmnImportTest.php::testAnExportImportsBackExactly (phpunit)

#### Scenario: An aggregation is refused by name
- **GIVEN** a DMN file whose decision table declares `hitPolicy="COLLECT" aggregation="SUM"`
- **WHEN** it is imported
- **THEN** the import MUST be refused naming `aggregation` on that decision table, and nothing MUST be stored
- @e2e exclude covered by tests/Unit/Service/Dmn/Interchange/DmnImportTest.php::testAnAggregationIsRefusedByName (phpunit)

### Requirement: A case type's plan exports to CMMN 1.1 XML (REQ-DMNX-003)

`GET /api/cases/{objectUuid}/cmmn` SHALL return the case plan on an object
(the plan an app's case type created there: its stages, human and process
tasks and milestones) as CMMN 1.1 XML validating against the OMG CMMN 1.1 XSD.
OpenRegister has no case-type entity of its own; a plan is anchored to an
object, so the export is keyed by that object, read exactly as
`GET /api/cases/{objectUuid}` reads it (404 out of reach, 403 not readable).
A discretionary item SHALL be a `discretionaryItem` in its stage's planning
table, a required item SHALL carry a `requiredRule`, a repeatable one a
`repetitionRule`. Entry and exit criteria, which are in the system's own
vocabulary, SHALL ride in `extensionElements`, never dropped. CMMN is
interchange only; CMMN import is out of scope.

#### Scenario: A plan with one stage exports
- **GIVEN** an object whose case plan has one stage holding two tasks and a milestone
- **WHEN** its CMMN export is requested by a user who may read the plan
- **THEN** the document MUST hold one `casePlanModel` with one `stage`, two task plan items and one milestone
- **AND** it MUST validate against the CMMN 1.1 XSD
- @e2e exclude covered by tests/Unit/Service/Case/Interchange/CmmnExportTest.php::testOneStageWithTwoTaskPlanItemsAndAMilestone and ::testTheExportValidatesAgainstTheCmmnSchema (phpunit)
