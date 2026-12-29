## MODIFIED Requirements

### Requirement: The instance reports every control against a declared floor, and refuses a change that weakens one (REQ-IHC-006)

The instance SHALL publish a hardening report naming every security control
it knows: password and session policy, rate limits, brute-force state, public
read origins and the largest upload. Each control SHALL carry the value in
force, its enforcer, its declared floor and whether they agree; an unreadable
value SHALL be unknown and fail its floor. The report's figures SHALL be the
render of the report template `hardening-report` on the report engine, so its
exports and schedules are the engine's. A change below a floor SHALL be
refused, no floor SHALL be weaker than the shipped baseline, and every change
and refusal SHALL be audited.

#### Scenario: The route reads the engine
- **GIVEN** the hardening report in openregister
- **WHEN** an administrator reads `GET /api/hardening/report`, or asks the engine for the `hardening-report` template as csv, xlsx, ods, html or pdf
- **THEN** the controls, the failing list and `meetsAllFloors` come from the engine render of `hardening-report`, and the response keeps its fields
- @e2e exclude {platform-setting route over unit-tested services; asserted by phpunit:Controller\HardeningControllerTest::testTheReportIsAnsweredFromTheTemplate, Search\Service\Reporting\ReportHardeningParityTest::testTheRouteAnswerFromTheEngineEqualsTheOldReport and Search\Service\Reporting\ReportTemplateGeneratorTest::testAHardeningControlsTemplateIsReadByTheControlsNotTheObjectQuery}
