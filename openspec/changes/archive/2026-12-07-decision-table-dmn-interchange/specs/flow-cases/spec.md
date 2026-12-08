## MODIFIED Requirements

### Requirement: CMMN notation is not adopted, and BPMN remains a format

The system SHALL NOT parse CMMN XML and SHALL NOT depend on any CMMN notation
artifact. The case layer's definition format SHALL be the system's own, and the
CMMN standard SHALL be present as vocabulary and semantics only.

The one exception is export for interchange (Ruben, 7 Dec 2026, or-flow-engine
4.4): a case plan MAY be serialised as CMMN 1.1 XML by
`GET /api/cases/{objectUuid}/cmmn` (decision-table-dmn-interchange,
REQ-DMNX-003). That serialiser SHALL live outside the case layer's own files,
SHALL read the plan exactly as the plan read does, and SHALL NOT be read back:
no endpoint SHALL accept a CMMN document, and CMMN SHALL NOT become an execution
semantic.

BPMN SHALL remain an interchange FORMAT and SHALL NOT become an execution
semantic. No construct imported from BPMN SHALL execute differently from the
same construct authored natively, and nothing in the case layer SHALL be
reachable only via a BPMN document.

#### Scenario: No CMMN document is accepted, and the only CMMN produced is the export

- **GIVEN** a request to import a case plan as CMMN XML, or to export one
- **WHEN** it is made against any endpoint in this capability
- **THEN** no import endpoint MUST exist, and the only CMMN endpoint MUST be `GET /api/cases/{objectUuid}/cmmn`
- @e2e exclude covered by the route inventory test (`CaseControllerTest::testCmmnIsExportOnly`)
