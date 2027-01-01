## ADDED Requirements

### Requirement: A template keeps its run-time parameters through an import

The `report-templates` schema MUST declare `parameters` so that a template shipped as a seed object keeps the parameters its filters name with `{"$param": "<name>"}`, and a render can bind them.

#### Scenario: A shipped template keeps its parameters
- **GIVEN** a template seed object with `parameters: [{name: administrationId, type: string, required: true}]` and a filter `{"$param": "administrationId"}`
- **WHEN** the register is imported and the object is read back
- **THEN** `parameters` is still on the object
- **AND** `POST /api/reports/generate` with `parameters: {administrationId: ...}` binds it
- @e2e exclude an HTTP contract with no screen of its own; asserted end to end by newman:tests/integration/openregister-report-template-parameters.postman_collection.json (import, read back, render bound and refused) and by phpunit:Search\Service\Reporting\ReportTemplatesRegisterTest::testTheSchemaDeclaresRunTimeParameters
